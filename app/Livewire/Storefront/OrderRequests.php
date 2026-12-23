<?php

namespace App\Livewire\Storefront;

use App\Domain\Media\UploadRules;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\ReturnedUnits;
use App\Domain\Returns\CustomerRequests;
use App\Domain\Returns\Models\CustomerRequest;
use App\Domain\Returns\ReturnException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * On the tracking page, under an order the visitor proved is theirs (TrackOrder): cancel it, or ask to return or
 * exchange items. The order id is set by the server only (Locked).
 */
class OrderRequests extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $orderId;

    /** '' (closed) | cancel | return | exchange */
    public string $form = '';

    public string $reason = '';

    public string $details = '';

    /** @var array<int|string, int|string> order item id => units to send back */
    public array $units = [];

    /** @var array<int, mixed> */
    public array $photos = [];

    public ?string $message = null;

    private function order(): Order
    {
        return Order::query()->with('items')->findOrFail($this->orderId);
    }

    public function open(string $form): void
    {
        $this->close();
        $this->message = null;
        $this->form = in_array($form, ['cancel', 'return', 'exchange'], true) ? $form : '';
        if ($this->form !== '' && $this->form !== 'cancel') {
            $left = array_filter(ReturnedUnits::left($this->order()));
            // One item only: that is the one they mean.
            $this->units = count($left) === 1 ? $left : array_map(fn () => 0, $left);
        }
    }

    public function close(): void
    {
        $this->reset('form', 'reason', 'details', 'units', 'photos');
        $this->resetErrorBag();
    }

    public function send(CustomerRequests $requests): void
    {
        $this->validate([
            'form' => ['required', 'in:cancel,return,exchange'],
            'reason' => ['required', 'string', 'max:60'],
            'details' => ['nullable', 'string', 'max:1000'],
            'units' => ['array', 'max:100'],
            'units.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'photos' => UploadRules::photos(CustomerRequests::MAX_PHOTOS)[0],
            'photos.*' => UploadRules::photos(CustomerRequests::MAX_PHOTOS)[1],
        ], ['reason.required' => __('Choose a reason.')] + UploadRules::messages('photos.*'), ['details' => __('details'), 'photos' => __('photos')]);

        try {
            if ($this->form === 'cancel') {
                $cancelled = $requests->cancel($this->order(), $this->reason, $this->details, request()->ip());
                $message = $cancelled ? __('Your order is cancelled.') : __('We got your request. The shop will reply here.');
            } else {
                $requests->askReturn($this->order(), $this->form, $this->units, $this->reason, $this->details, array_values($this->photos), request()->ip());
                $message = __('We got your request. The shop will reply here.');
            }
        } catch (ReturnException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }
        $this->close();
        $this->message = $message;
        $this->dispatch('order-changed');
    }

    public function withdraw(int $requestId, CustomerRequests $requests): void
    {
        $requests->withdraw(CustomerRequest::query()->where('order_id', $this->orderId)->findOrFail($requestId));
        $this->message = null;
    }

    public function render(CustomerRequests $requests): View
    {
        $order = $this->order();
        $until = $requests->returnableUntil($order);

        return view('livewire.storefront.order-requests', [
            'order' => $order,
            'cancelMode' => $requests->cancelMode($order),
            'until' => $until,
            'left' => $this->form !== '' && $until ? ReturnedUnits::left($order) : [],
            'reasons' => CustomerRequests::reasons($this->form),
            'requests' => CustomerRequest::query()->where('order_id', $order->id)->with('items.orderItem')->latest('id')->limit(10)->get(),
        ]);
    }
}
