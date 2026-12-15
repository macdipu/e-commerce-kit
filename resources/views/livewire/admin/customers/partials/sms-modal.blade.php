{{-- "Send SMS" dialog for components using SendsCustomerSms. --}}
@if ($smsType !== null)
    <div class="modal-bg" wire:key="sms-modal" x-data x-on:keydown.escape.window="$wire.closeSms()" role="dialog" aria-modal="true" aria-labelledby="sms-title">
        <form wire:submit="sendSms" class="modal">
            <div class="card-h"><span id="sms-title">Send SMS</span>
                <button type="button" wire:click="closeSms" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
            </div>
            <div class="card-b flex flex-col gap-4">
                <p class="k">To <b class="v">{{ $this->smsRecipient() }}</b></p>
                <div class="field">
                    <label for="sms-text">Message</label>
                    <textarea id="sms-text" rows="5" wire:model="smsText" maxlength="{{ \App\Domain\Messaging\StaffSms::MAX_LENGTH }}" class="input" @error('smsText') aria-invalid="true" @enderror x-init="$el.focus()"></textarea>
                    <p class="help"><span x-text="($wire.smsText || '').length">{{ mb_strlen($smsText) }}</span> / {{ \App\Domain\Messaging\StaffSms::MAX_LENGTH }} characters. Bangla text uses more SMS credit (70 letters per SMS). A number gets at most {{ \App\Domain\Messaging\StaffSms::PER_PHONE_DAY }} messages from the shop per day.</p>
                    @error('smsText')<p class="err">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t px-5 py-4" style="border-color:var(--line)">
                <button type="button" wire:click="closeSms" class="btn btn-ghost">Cancel</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="sendSms"><x-icon name="chat" class="i" /> Send SMS</button>
            </div>
        </form>
    </div>
@endif
