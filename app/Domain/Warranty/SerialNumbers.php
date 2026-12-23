<?php

namespace App\Domain\Warranty;

use App\Domain\Access\AuditLogger;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Warranty\Models\SerialNumber;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The only place that writes serial numbers: which unit went to which customer. */
class SerialNumbers
{
    /** In these the goods are with the shop again, so the number may be sold once more. */
    private const GONE = [OrderStatus::Cancelled, OrderStatus::Returned];

    public function __construct(private AuditLogger $audit) {}

    /** "sn 12-ab" and "SN12-AB" are the same number. */
    public static function clean(string $serial): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', strip_tags($serial)));
    }

    /**
     * The numbers of the units the customer has, instead of what was saved before. Returned units keep theirs.
     *
     * @param  list<string>  $serials
     *
     * @throws WarrantyException
     */
    public function save(OrderItem $item, array $serials, User $by): void
    {
        $serials = array_values(array_filter(array_map(self::clean(...), $serials), fn (string $s) => $s !== ''));
        if (count($serials) !== count(array_unique($serials))) {
            throw new WarrantyException('The same number is in the list twice.');
        }
        foreach ($serials as $serial) {
            if (mb_strlen($serial) > 80) {
                throw new WarrantyException('A serial number can have at most 80 characters.');
            }
        }

        DB::transaction(function () use ($item, $serials, $by) {
            // Everyone who writes numbers of this product waits here, so one number cannot be saved for two orders at once.
            DB::table('products')->where('id', $item->product_id)->lockForUpdate()->value('id');
            /** @var OrderItem $locked */
            $locked = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $returned = SerialNumber::query()->where('order_item_id', $locked->id)->whereNotNull('returned_at')->pluck('serial')->all();
            if (count($serials) + count($returned) > $locked->quantity) {
                throw new WarrantyException('Only '.$locked->quantity.' of “'.$locked->name.'” '.($locked->quantity === 1 ? 'was' : 'were').' sold in this order.');
            }
            if (array_intersect($serials, $returned) !== []) {
                throw new WarrantyException('This number came back already.');
            }
            $taken = SerialNumber::query()->whereIn('serial', $serials)->where('product_id', $locked->product_id)->whereNull('returned_at')
                ->where('order_item_id', '!=', $locked->id)
                ->whereHas('orderItem.order', fn ($q) => $q->whereNotIn('status', self::GONE))->with('orderItem.order:id,order_number')->first();
            if ($taken) {
                throw new WarrantyException($taken->serial.' was already sold in order '.$taken->orderItem?->order?->order_number.'.');
            }

            $old = SerialNumber::query()->where('order_item_id', $locked->id)->whereNull('returned_at')->pluck('serial')->all();
            SerialNumber::query()->where('order_item_id', $locked->id)->whereNull('returned_at')->whereNotIn('serial', $serials)->delete();
            foreach (array_diff($serials, $old) as $serial) {
                (new SerialNumber)->forceFill(['order_item_id' => $locked->id, 'product_id' => $locked->product_id, 'serial' => $serial, 'user_id' => $by->id])->save();
            }
            sort($old);
            $new = $serials;
            sort($new);
            if ($old !== $new) {
                $this->audit->log('order.serials_saved', $locked, ['serials' => $old], ['serials' => $new, 'order_id' => $locked->order_id]);
            }
        }, attempts: 3);
    }

    /** This unit came back (or did not, after a mistake). */
    public function setReturned(Order $order, int $serialId, bool $returned): void
    {
        $serial = SerialNumber::query()->whereHas('orderItem', fn ($q) => $q->where('order_id', $order->id))->findOrFail($serialId);
        if (! $returned && SerialNumber::query()->where('serial', $serial->serial)->where('product_id', $serial->product_id)->whereKeyNot($serial->id)->whereNull('returned_at')->exists()) {
            throw new WarrantyException($serial->serial.' was sold again since then.');
        }
        $serial->forceFill(['returned_at' => $returned ? now() : null])->save();
        $this->audit->log('order.serial_returned', $serial, [], ['serial' => $serial->serial, 'returned' => $returned, 'order_id' => $order->id]);
    }
}
