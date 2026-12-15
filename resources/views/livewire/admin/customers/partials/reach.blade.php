{{-- SMS, call and WhatsApp side by side. Call and WhatsApp put the number in the link,
     so they only show for staff who may see phone numbers; SMS is sent by the server. --}}
<div style="display:flex;align-items:center;gap:6px;justify-content:flex-end;white-space:nowrap">
    <button type="button" wire:click="{{ $sms }}" class="btn btn-outline btn-sm" style="height:30px;padding:0 10px;gap:5px" title="Send an SMS" aria-label="Send an SMS to {{ $name ?: 'the customer' }}">
        <x-icon name="chat" class="i-sm" /> SMS
    </button>
    @if ($canSeePhone)
        <x-admin.contact-buttons :phone="$phone" :name="$name" />
    @endif
</div>
