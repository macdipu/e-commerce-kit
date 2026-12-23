<?php

namespace App\Domain\Messaging\Mail;

use App\Domain\Handover\Handover;
use App\Domain\Messaging\OrderEmails;
use App\Domain\Orders\Models\Order;
use App\Domain\Returns\Models\CustomerRequest;
use App\Domain\Shipping\Models\Shipment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * One e-mail about an order, in the shop's language. It holds nothing the buyer typed (name, address, answers):
 * the address is not verified, so the shop must not carry a stranger's words to somebody else.
 */
class OrderMail extends Mailable
{
    public function __construct(public Order $order, public string $event, public ?CustomerRequest $request = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title().' - '.$this->order->order_number);
    }

    public function content(): Content
    {
        /** @var Shipment|null $shipment */
        $shipment = $this->event === 'order_shipped' ? $this->order->shipments->sortByDesc('id')->first() : null;

        return new Content(view: 'emails.order', text: 'emails.order-text', with: [
            'shop' => (string) settings('business.name', config('app.name')),
            'phone' => (string) settings('business.phone', ''),
            'title' => $this->title(),
            'lines' => $this->ownLines(),
            'reply' => $this->request?->reply,
            'courier' => $shipment ? ucfirst($shipment->courier) : null,
            'tracking' => $shipment ? ($shipment->tracking_code ?: $shipment->consignment_id) : null,
            'link' => route('orders.track', ['order' => $this->order->order_number, 'key' => $this->order->tracking_key]),
        ]);
    }

    private function title(): string
    {
        return match ($this->event) {
            'order_placed' => __('We received your order'),
            'order_ready' => __('Your order is ready to collect'),
            'order_shipped' => __('Your order is on the way'),
            'order_delivered' => __('Your order was delivered'),
            'order_cancelled' => __('Your order was cancelled'),
            'review_request' => __('How was your order?'),
            default => __('The shop answered your request'),
        };
    }

    /** @return list<string> the owner's sentence takes the place of our first one; facts such as the address stay */
    private function ownLines(): array
    {
        $own = OrderEmails::ownText($this->event);

        return $own === null || $this->event === 'request_answered' ? $this->lines() : [$own, ...array_slice($this->lines(), 1)];
    }

    /** @return list<string> */
    private function lines(): array
    {
        return match ($this->event) {
            'order_placed' => [__('Thank you for your order. You can follow it with the button below.')],
            'order_ready' => array_values(array_filter([__('Please collect it from our shop.'), Handover::pickupAddress(), Handover::pickupNote()])),
            'order_shipped' => [__('We gave your parcel to the courier.')],
            'order_delivered' => [__('Thank you for shopping with us!')],
            'review_request' => [__('Your review helps other customers. Choose a product below to write one.')],
            'order_cancelled' => [__('If you did not expect this, please call us.')],
            default => [$this->request ? $this->request->customerTitle().': '.$this->request->customerStatus() : ''],
        };
    }
}
