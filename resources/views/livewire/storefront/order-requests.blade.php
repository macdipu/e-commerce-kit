<div>
    @if ($message)<p class="mb-5 rounded-xl bg-brand-50 px-4 py-3 text-sm font-medium text-brand-700" role="status">{{ $message }}</p>@endif

    @if ($requests->isNotEmpty())
        <div class="mb-5 rounded-2xl border border-stone-200 p-4 sm:p-6">
            <h2 class="font-semibold text-stone-900">{{ __('Your requests') }}</h2>
            <ul class="mt-3 divide-y divide-stone-100 text-sm">
                @foreach ($requests as $r)
                    <li class="space-y-1 py-3" wire:key="request-{{ $r->id }}">
                        <div class="flex flex-wrap justify-between gap-x-3">
                            <p class="font-medium text-stone-900">{{ $r->customerTitle() }}</p>
                            <time class="text-stone-500">{{ $r->created_at->translatedFormat('j M, g:i a') }}</time>
                        </div>
                        @if ($r->items->isNotEmpty())<p class="text-stone-600">{{ $r->items->map(fn ($i) => $i->quantity.' × '.$i->orderItem?->name)->implode(', ') }}</p>@endif
                        <p class="text-brand-700">{{ $r->customerStatus() }}</p>
                        @if ($r->reply)<p class="whitespace-pre-line rounded-lg bg-stone-50 px-3 py-2 text-stone-800"><span class="font-semibold">{{ __('Shop') }}:</span> {{ $r->reply }}</p>@endif
                        @if ($r->status === 'waiting')<button type="button" wire:click="withdraw({{ $r->id }})" wire:confirm="{{ __('Take this request back?') }}" class="text-stone-500 underline">{{ __('Take back') }}</button>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($form === '' && ($cancelMode || $until))
        <div class="flex flex-wrap items-center gap-3">
            @if ($cancelMode)<button type="button" wire:click="open('cancel')" class="hs-btn-secondary">{{ $cancelMode === 'now' ? __('Cancel this order') : __('Ask to cancel') }}</button>@endif
            @if ($until)
                <button type="button" wire:click="open('return')" class="hs-btn-secondary">{{ __('Return items') }}</button>
                <button type="button" wire:click="open('exchange')" class="hs-btn-secondary">{{ __('Exchange items') }}</button>
                <p class="w-full text-sm text-stone-500">{{ __('You can ask for a return or exchange until :date.', ['date' => $until->translatedFormat('j M Y')]) }}</p>
            @endif
        </div>
    @elseif ($form !== '')
        <form wire:submit="send" class="space-y-4 rounded-2xl border border-stone-200 p-4 sm:p-6">
            <h2 class="font-semibold text-stone-900">{{ match ($form) { 'cancel' => $cancelMode === 'ask' ? __('Ask to cancel') : __('Cancel this order'), 'exchange' => __('Exchange items'), default => __('Return items') } }}</h2>
            @if ($form !== 'cancel')
                <fieldset>
                    <legend class="hs-label">{{ __('How many do you want to send back?') }}</legend>
                    <ul class="divide-y divide-stone-100">
                        @foreach ($order->items as $item)
                            @if (($left[$item->id] ?? 0) > 0)
                                <li class="flex items-center justify-between gap-3 py-2 text-sm" wire:key="unit-{{ $item->id }}">
                                    <label for="rq-{{ $item->id }}" class="text-stone-700">{{ $item->name }}@if ($item->variant_title) ({{ $item->variant_title }})@endif</label>
                                    <select id="rq-{{ $item->id }}" wire:model="units.{{ $item->id }}" class="hs-input w-20 shrink-0">@for ($n = 0; $n <= min(100, $left[$item->id]); $n++)<option value="{{ $n }}">{{ $n }}</option>@endfor</select>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                </fieldset>
            @endif
            <div>
                <label for="rq-reason" class="hs-label">{{ __('Why?') }}</label>
                <select id="rq-reason" wire:model="reason" class="hs-input"><option value="">{{ __('Choose…') }}</option>@foreach ($reasons as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach</select>
                @error('reason')<p class="hs-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="rq-details" class="hs-label">{{ $form === 'exchange' ? __('What would you like instead?') : __('Anything to add? (optional)') }}</label>
                <textarea id="rq-details" wire:model="details" rows="3" maxlength="1000" class="hs-input"></textarea>
                @error('details')<p class="hs-error">{{ $message }}</p>@enderror
            </div>
            @if ($form !== 'cancel')
                <div>
                    <label for="rq-photos" class="hs-label">{{ __('Photos of the item (optional, up to :count)', ['count' => \App\Domain\Returns\CustomerRequests::MAX_PHOTOS]) }}</label>
                    <input id="rq-photos" type="file" wire:model="photos" multiple accept="image/jpeg,image/png,image/webp" class="block w-full text-sm text-stone-600">
                    <p wire:loading wire:target="photos" class="mt-1 text-sm text-stone-500">{{ __('Uploading…') }}</p>
                    @error('photos')<p class="hs-error">{{ $message }}</p>@enderror
                    @error('photos.*')<p class="hs-error">{{ $message }}</p>@enderror
                </div>
            @endif
            @error('form')<p class="hs-error" role="alert">{{ $message }}</p>@enderror
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="hs-btn-primary" wire:loading.attr="disabled" wire:target="send,photos">{{ $form === 'cancel' && $cancelMode === 'now' ? __('Yes, cancel my order') : __('Send request') }}</button>
                <button type="button" wire:click="close" class="hs-btn-ghost">{{ __('Go back') }}</button>
            </div>
        </form>
    @endif
</div>
