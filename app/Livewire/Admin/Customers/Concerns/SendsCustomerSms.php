<?php

namespace App\Livewire\Admin\Customers\Concerns;

use App\Domain\Access\Permission as P;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\StaffSms;
use App\Domain\Messaging\StaffSmsException;
use App\Domain\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/**
 * "Send SMS" dialog shared by the customer pages. The browser only names the
 * record (customer or incomplete checkout); the number is read on the server
 * and the permission is checked again on every send.
 */
trait SendsCustomerSms
{
    /** customer | checkout | cart */
    #[Locked]
    public ?string $smsType = null;

    #[Locked]
    public ?int $smsId = null;

    public string $smsText = '';

    public function openSms(string $type, int $id): void
    {
        $target = $this->smsTarget($type, $id);
        $this->resetErrorBag('smsText');
        $this->smsType = $type;
        $this->smsId = $id;
        $this->smsText = $this->smsDraft($type, $target['name']);
    }

    public function closeSms(): void
    {
        $this->smsType = null;
        $this->smsId = null;
        $this->smsText = '';
        $this->resetErrorBag('smsText');
    }

    public function sendSms(StaffSms $sms): void
    {
        if ($this->smsType === null || $this->smsId === null) {
            return;
        }
        $target = $this->smsTarget($this->smsType, $this->smsId);
        $this->validate(['smsText' => ['required', 'string', 'max:'.StaffSms::MAX_LENGTH]], [
            'smsText.required' => 'Write the message first.',
            'smsText.max' => 'Keep the message under '.StaffSms::MAX_LENGTH.' characters.',
        ]);

        try {
            $sms->send(auth()->user(), $target['phone'], $this->smsText, $target['subject'], $this->smsType);
        } catch (StaffSmsException $e) {
            $this->addError('smsText', $e->getMessage());

            return;
        }

        // Messaging an incomplete checkout counts as following it up.
        if ($target['subject'] instanceof CheckoutSession && in_array($target['subject']->status, ['started', 'abandoned'], true)) {
            $target['subject']->forceFill(['status' => 'contacted', 'contacted_by' => auth()->id(), 'contacted_at' => now()])->save();
        }

        $this->closeSms();
        $this->dispatch('hs-toast', message: 'SMS sent.');
    }

    /** Who the open dialog is for (name and phone as this user may see it). */
    public function smsRecipient(): ?string
    {
        if ($this->smsType === null || $this->smsId === null) {
            return null;
        }
        $target = $this->smsTarget($this->smsType, $this->smsId);
        $phone = auth()->user()->can(P::ViewCustomerPhone->value) ? $target['phone'] : Phone::mask($target['phone']);

        return trim(($target['name'] ?: 'Customer').' · '.$phone);
    }

    /** @return array{phone: string, name: string, subject: Model} */
    private function smsTarget(string $type, int $id): array
    {
        if ($type === 'checkout') {
            $this->authorize(P::ManageIncompleteCheckouts->value);
            $session = CheckoutSession::query()->findOrFail($id);

            return ['phone' => $session->phone, 'name' => (string) $session->name, 'subject' => $session];
        }

        abort_unless(in_array($type, ['customer', 'cart'], true), 404);
        $this->authorize(P::ManageCustomers->value);
        $customer = Customer::query()->findOrFail($id);
        abort_if($customer->phone === null, 422, 'This customer has no mobile number.');

        return ['phone' => $customer->phone, 'name' => (string) $customer->name, 'subject' => $customer];
    }

    /** A friendly starting text the staff member can change. */
    private function smsDraft(string $type, string $name): string
    {
        $shop = (string) settings('business.name', config('app.name'));
        $bn = settings('sms.language', 'bn') === 'bn';
        $name = trim($name);

        return match ($type) {
            'checkout', 'cart' => $bn
                ? trim('প্রিয় '.($name ?: 'গ্রাহক').', আপনার কার্টের পণ্যগুলো এখনো অপেক্ষায় আছে। অর্ডার শেষ করতে সাহায্য লাগলে আমাদের কল করুন। - '.$shop)
                : trim('Hi '.($name ?: 'there').', the items in your cart are still waiting. Need help finishing your order? Call us. - '.$shop),
            default => '',
        };
    }
}
