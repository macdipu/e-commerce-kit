<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Permission as P;
use App\Domain\Orders\Models\Order;
use App\Domain\Printing\PrintableOrder;
use App\Domain\Printing\PrintDesigns;
use App\Domain\Printing\PrintKit;
use App\Domain\Printing\PrintSettings;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Printing: invoices, stickers (parcel labels), the picking list and the
 * delivery sheet. Uses the browser's "Print → Save as PDF" instead of a PDF
 * library, to save server memory. Every sheet is drawn at its real paper size.
 *
 * GET  ?ids=1,2,3 (up to 100) &type=invoice|sticker|label|picking|sheet|gift &design=invoice-5
 *      Without a design, each order uses its courier's design from Settings →
 *      Printing, else the shop default. "label" is the old name for sticker.
 * POST printed: marks the orders as printed after the print window closes.
 */
class InvoiceController extends Controller
{
    private const TYPES = ['invoice', 'sticker', 'picking', 'sheet', 'gift'];

    public function __invoke(Request $request): View
    {
        Gate::authorize(P::ManageOrders->value);

        $type = $request->query('type') === 'label' ? 'sticker' : (string) $request->query('type', 'invoice');
        $type = in_array($type, self::TYPES, true) ? $type : 'invoice';

        $orders = $this->orders($request, $type);
        $showPhone = $request->user()->can(P::ViewCustomerPhone->value);
        $prefix = PrintSettings::skuPrefix();
        $printable = $orders->map(fn (Order $o) => PrintableOrder::fromOrder($o, $showPhone, $prefix !== '' ? $prefix : null, in_array($type, ['invoice', 'gift'], true)));

        $chosen = (string) $request->query('design', '');
        $chosen = in_array($type, ['invoice', 'sticker'], true) && PrintDesigns::exists($chosen, $type) ? $chosen : null;

        return view('print.document', [
            'type' => $type,
            'ids' => $orders->pluck('id')->implode(','),
            'chosen' => $chosen,
            'sheets' => in_array($type, ['invoice', 'sticker'], true) ? $this->sheets($printable, $type, $chosen) : [],
            'orders' => $printable,
            'single' => $orders->count() === 1 ? $orders->first() : null,
            'shop' => PrintSettings::shop(),
            'k' => new PrintKit,
            'thumb' => false,
        ]);
    }

    /** One design drawn with a made-up order, for the thumbnails in Settings → Printing. */
    public function preview(Request $request): View
    {
        abort_unless($request->user()->can(P::ManageSettings->value) || $request->user()->can(P::ManageOrders->value), 403);

        $design = PrintDesigns::find((string) $request->query('design'));
        abort_if($design === null, 404);

        return view('print.document', [
            'type' => $design['kind'],
            'ids' => '',
            'chosen' => $design['key'],
            'sheets' => array_slice($this->sheets(collect([PrintableOrder::sample()]), $design['kind'], $design['key']), 0, 1),
            'orders' => collect(),
            'single' => null,
            'shop' => PrintSettings::shop(),
            'k' => new PrintKit,
            'thumb' => true,
        ]);
    }

    /** Called by the print page once the print window closes. */
    public function printed(Request $request): JsonResponse
    {
        Gate::authorize(P::ManageOrders->value);

        $ids = $this->ids((string) $request->input('ids'));
        $count = $ids === [] ? 0 : Order::query()->seenBy(auth()->user())->whereIn('id', $ids)->update([
            'printed_at' => now(),
            'print_count' => DB::raw('print_count + 1'),
        ]);

        return response()->json(['marked' => $count]);
    }

    /** @return list<int> */
    private function ids(string $raw): array
    {
        return array_slice(array_unique(array_filter(array_map('intval', explode(',', $raw)), fn ($id) => $id > 0)), 0, 100);
    }

    /** @return Collection<int, Order> */
    private function orders(Request $request, string $type): Collection
    {
        $ids = $this->ids((string) $request->query('ids'));
        abort_if($ids === [], 404);

        $with = ['items', 'shipments' => fn ($q) => $q->where('is_active', true)->latest('id')];
        if ($type === 'invoice' || $type === 'sticker') {
            $with = ['items.product.primaryImage', 'items.variant.image', 'shipments' => fn ($q) => $q->where('is_active', true)->latest('id')];
        }

        if ($type === 'invoice' || $type === 'gift') {
            $with[] = 'items.serials';
        }

        $orders = Order::query()->seenBy(auth()->user())->with($with)->whereIn('id', $ids)->orderBy('placed_at')->get();
        abort_if($orders->isEmpty(), 404);

        return $orders;
    }

    /**
     * Pages to print: each order in its design, split onto more sheets when it
     * has more product rows than the design holds (totals on the last sheet).
     *
     * @param  Collection<int, PrintableOrder>  $orders
     * @return list<array{design: array<string, mixed>, order: PrintableOrder, items: list<array<string, mixed>>, page: int, pages: int, last: bool, from: int}>
     */
    private function sheets(Collection $orders, string $kind, ?string $chosen): array
    {
        $kit = new PrintKit;
        $sheets = [];
        foreach ($orders as $order) {
            $design = PrintDesigns::find($chosen ?? PrintSettings::designFor($kind, $order->courierKey));
            if ($design === null) {
                continue;
            }

            $items = $design['perUnit'] ? $kit->perUnit($order->items) : $order->items;
            $chunks = $design['rows'] ? array_chunk($items, $design['rows']) : [$items];
            $chunks = $chunks === [] ? [[]] : $chunks;
            $from = 0;
            foreach ($chunks as $n => $chunk) {
                $sheets[] = [
                    'design' => $design,
                    'order' => $order,
                    'items' => $chunk,
                    'page' => $n + 1,
                    'pages' => count($chunks),
                    'last' => $n === count($chunks) - 1,
                    'from' => $from,
                ];
                $from += count($chunk);
            }
        }

        return $sheets;
    }
}
