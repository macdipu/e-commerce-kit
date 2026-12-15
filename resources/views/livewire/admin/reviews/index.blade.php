@php
    use App\Domain\Support\Phone;
    $initials = fn (?string $name) => collect(preg_split('/\s+/u', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    $chips = ['pending' => ['c-pending', 'Pending'], 'approved' => ['c-delivered', 'Approved'], 'rejected' => ['c-cancelled', 'Rejected']];
    $sr = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Reviews</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><button type="button" wire:click="openAdd" class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> Add review</button></div></div>

    <div class="tabs" role="tablist" aria-label="Review status" style="margin-bottom:0">
        @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $key => $label)
            <button type="button" role="tab" wire:click="$set('status', '{{ $key }}')" @class(['tab', 'on' => $status === $key]) aria-selected="{{ $status === $key ? 'true' : 'false' }}">{{ $label }} ({{ number_format($counts[$key] ?? 0) }})</button>
        @endforeach
        <button type="button" role="tab" wire:click="$set('status', 'all')" @class(['tab', 'on' => $status === 'all']) aria-selected="{{ $status === 'all' ? 'true' : 'false' }}">All</button>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center"><div class="search" style="flex:1 1 260px;max-width:420px"><input class="input" type="search" placeholder="Search reviews" aria-label="Search reviews" wire:model.live.debounce.400ms="search"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg></div></div>

    @forelse ($reviews as $review)
        @php [$chipClass, $chipLabel] = $chips[$review->status] ?? ['c-draft', ucfirst($review->status)]; @endphp
        <article class="card" style="padding:18px 20px;display:flex;flex-direction:column;gap:10px" wire:key="rev-{{ $review->id }}">
            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                <span style="display:flex;align-items:center;gap:10px">@if ($review->avatarUrl())<img src="{{ $review->avatarUrl() }}" alt="" class="ava" style="object-fit:cover" width="36" height="36">@else<span class="ava">{{ $initials($review->name) }}</span>@endif<span style="display:flex;flex-direction:column;line-height:1.3"><span class="v">{{ $review->name }}</span><span class="k">@if ($review->product)<a href="{{ $review->product->url() }}" target="_blank" rel="noopener">{{ $review->product->name }}</a>@else Deleted product @endif · {{ $review->created_at->diffForHumans() }}@if ($review->phone) · {{ $canSeePhone ? $review->phone : Phone::mask($review->phone) }}@endif</span></span></span>
                <span class="stars" aria-label="{{ $review->rating }} of 5 stars">{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</span>
                <span style="margin-left:auto;display:flex;gap:8px;flex-wrap:wrap">
                    @if ($review->source)<span class="chip c-draft no-dot" title="Added by {{ $review->adder?->name ?? 'staff' }}">From {{ $review->source->label() }}</span>@endif
                    @if ($review->is_verified)<span class="chip c-info no-dot">Verified purchase</span>@endif
                    @if ($review->is_demo)<span class="chip c-draft no-dot">Sample</span>@endif
                    <span class="chip {{ $chipClass }}">{{ $chipLabel }}</span>
                </span>
            </div>
            <p style="line-height:1.55;white-space:pre-line">{{ $review->body }}</p>

            @if ($review->images)
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    @foreach ($review->imageUrls() as $img)
                        <a href="{{ $img['large'] }}" target="_blank" rel="noopener" class="thumb" style="width:64px;height:64px"><img src="{{ $img['thumb'] }}" alt="Review photo" loading="lazy"></a>
                    @endforeach
                </div>
            @endif

            @if ($review->screenshotUrls() || $review->source_link)
                <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                    @if ($shot = $review->screenshotUrls())<a href="{{ $shot['large'] }}" target="_blank" rel="noopener" class="thumb" style="width:96px;height:64px"><img src="{{ $shot['thumb'] }}" alt="Screenshot of the original review" loading="lazy"></a>@endif
                    <span class="k">@if ($review->source_link)<a href="{{ $review->source_link }}" target="_blank" rel="noopener nofollow">Open the original on {{ $review->source?->label() ?? 'the web' }}</a> · @endif Added by {{ $review->adder?->name ?? 'staff' }}</span>
                </div>
            @endif

            @if ($replyingTo === $review->id)
                <form wire:submit="saveReply" style="display:flex;flex-direction:column;gap:8px">
                    <label for="reply-{{ $review->id }}" style="{{ $sr }}">Reply</label>
                    <textarea id="reply-{{ $review->id }}" wire:model="reply" rows="3" maxlength="1000" class="input" placeholder="Public reply from the shop (leave empty to remove)"></textarea>
                    @error('reply')<p class="err">{{ $message }}</p>@enderror
                    <div style="display:flex;gap:8px">
                        <button type="submit" class="btn btn-primary btn-sm">Save reply</button>
                        <button type="button" wire:click="$set('replyingTo', null)" class="btn btn-ghost btn-sm">Cancel</button>
                    </div>
                </form>
            @elseif ($review->reply)
                <div style="padding:12px 14px;border-left:3px solid var(--brand);background:var(--surface-2);border-radius:0 8px 8px 0">
                    <p class="k">Shop reply</p>
                    <p style="white-space:pre-line">{{ $review->reply }}</p>
                </div>
            @endif

            <div style="display:flex;gap:8px;flex-wrap:wrap">
                @if ($review->status !== 'approved')
                    <button type="button" wire:click="approve({{ $review->id }})" class="btn btn-primary btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg> Approve</button>
                @endif
                @if ($review->status !== 'rejected')
                    <button type="button" wire:click="reject({{ $review->id }})" class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg> Reject</button>
                @endif
                @if ($replyingTo !== $review->id)
                    <button type="button" wire:click="startReply({{ $review->id }})" class="btn btn-ghost btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"></path></svg> {{ $review->reply ? 'Edit reply' : 'Reply' }}</button>
                @endif
                @if ($review->order && $canOpenOrders)
                    <a href="{{ route('admin.orders.show', $review->order) }}" wire:navigate class="btn btn-ghost btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="21" r="1"></circle><circle cx="19" cy="21" r="1"></circle><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"></path></svg> Open order</a>
                @endif
                <button type="button" wire:click="delete({{ $review->id }})" wire:confirm="Delete this review and its photos?" class="btn btn-ghost btn-sm" style="margin-left:auto;color:var(--bad-ink)"><x-icon name="trash" class="i i-sm" /> Delete</button>
            </div>
        </article>
    @empty
        <div class="card empty">
            <x-icon name="star" class="i-lg" />
            <p class="v">No reviews here</p>
            <p class="help">{{ $status === 'pending' ? 'New reviews waiting for approval show up here.' : 'Try another tab or search.' }}</p>
        </div>
    @endforelse

    <x-admin.list-pager :paginator="$reviews" noun="reviews" one="review" />

    {{-- Extra below the design: review settings --}}
    <details class="card">
        <summary class="card-h" style="border-bottom:0;cursor:pointer"><x-icon name="cog" class="i" /> Review settings</summary>
        <form wire:submit="saveSettings" style="padding:20px;display:flex;flex-direction:column;gap:16px;border-top:1px solid var(--line)">
            @foreach (['reviewsEnabled' => 'Customers can write reviews', 'requirePurchase' => 'Only customers who received the product', 'autoApproveVerified' => 'Publish verified-purchase reviews without checking'] as $prop => $label)
                <label style="display:flex;align-items:center;justify-content:space-between;gap:16px;cursor:pointer">
                    <span class="v">{{ $label }}</span>
                    <span class="swl"><input type="checkbox" wire:model="{{ $prop }}"><span class="sw"></span></span>
                </label>
            @endforeach
            <div><button type="submit" class="btn btn-primary btn-sm">Save settings</button></div>
        </form>
    </details>

    @if ($formOpen)
        <div class="modal-bg" wire:key="review-modal" x-data x-on:keydown.escape.window="$wire.cancelAdd()" role="dialog" aria-modal="true" aria-labelledby="review-add-title">
            <form wire:submit="addReview" class="modal modal-lg">
                <div class="card-h"><span id="review-add-title">Add a customer's review</span>
                    <button type="button" wire:click="cancelAdd" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
                </div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <p class="help" style="margin:0">For a real review a customer gave you on Facebook, WhatsApp, by phone or in person. The product page shows where it came from (for example "via Facebook").</p>

                    <label class="field">
                        <span>Product</span>
                        <select class="input" wire:model="productId" x-init="$el.focus()" @error('productId') aria-invalid="true" @enderror>
                            <option value="">Choose a product</option>
                            @foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                        </select>
                        @error('productId')<span class="err">{{ $message }}</span>@enderror
                    </label>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
                        <label class="field">
                            <span>Customer name</span>
                            <input class="input" type="text" wire:model="name" maxlength="80" placeholder="As on their profile" @error('name') aria-invalid="true" @enderror>
                            @error('name')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Where they gave it</span>
                            <select class="input" wire:model="source" @error('source') aria-invalid="true" @enderror>
                                @foreach ($sources as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                            </select>
                            @error('source')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    </div>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
                        <label class="field">
                            <span>Rating</span>
                            <select class="input" wire:model="rating">
                                @for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}">{{ str_repeat('★', $i) }} {{ $i }} {{ $i === 1 ? 'star' : 'stars' }}</option>@endfor
                            </select>
                            @error('rating')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Date they gave it</span>
                            <input class="input" type="date" wire:model="givenOn" max="{{ now()->toDateString() }}" @error('givenOn') aria-invalid="true" @enderror>
                            @error('givenOn')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    </div>

                    <label class="field">
                        <span>What they wrote</span>
                        <textarea class="input" wire:model="body" rows="4" maxlength="2000" placeholder="Copy the customer's words as they wrote them" @error('body') aria-invalid="true" @enderror></textarea>
                        @error('body')<span class="err">{{ $message }}</span>@enderror
                    </label>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
                        <div class="field">
                            <label for="rv-shot">Screenshot of the review <span class="muted font-normal">(optional)</span></label>
                            <input id="rv-shot" type="file" wire:model="screenshot" accept="image/jpeg,image/png,image/webp" class="text-sm">
                            <p wire:loading wire:target="screenshot" class="help">Uploading…</p>
                            @if ($screenshot && ! $errors->has('screenshot'))<p class="help">Screenshot ready.</p>@endif
                            @error('screenshot')<p class="err">{{ $message }}</p>@enderror
                        </div>
                        <div class="field">
                            <label for="rv-avatar">Customer's profile photo <span class="muted font-normal">(optional)</span></label>
                            <input id="rv-avatar" type="file" wire:model="avatar" accept="image/jpeg,image/png,image/webp" class="text-sm">
                            <p wire:loading wire:target="avatar" class="help">Uploading…</p>
                            @if ($avatar && ! $errors->has('avatar'))<p class="help">Photo ready.</p>@endif
                            @error('avatar')<p class="err">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div class="field">
                        <label for="rv-photos">Product photos the customer shared <span class="muted font-normal">(optional, up to 3)</span></label>
                        <input id="rv-photos" type="file" wire:model="photos" multiple accept="image/jpeg,image/png,image/webp" class="text-sm">
                        <p wire:loading wire:target="photos" class="help">Uploading…</p>
                        @if ($photos && ! $errors->has('photos') && ! $errors->has('photos.*'))<p class="help">{{ count($photos) }} {{ count($photos) === 1 ? 'photo' : 'photos' }} ready.</p>@endif
                        @error('photos')<p class="err">{{ $message }}</p>@enderror
                        @error('photos.*')<p class="err">{{ $message }}</p>@enderror
                    </div>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px">
                        <label class="field">
                            <span>Link to the original <span class="muted font-normal">(optional)</span></span>
                            <input class="input" type="url" wire:model="sourceLink" maxlength="500" placeholder="https://facebook.com/..." @error('sourceLink') aria-invalid="true" @enderror>
                            @error('sourceLink')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Customer's phone <span class="muted font-normal">(optional)</span></span>
                            <input class="input" type="tel" wire:model="phone" maxlength="20" placeholder="01XXXXXXXXX" autocomplete="off" @error('phone') aria-invalid="true" @enderror>
                            <span class="help">If it matches a delivered order for this product, the review gets a "Verified purchase" badge. Never shown on the shop.</span>
                            @error('phone')<span class="err">{{ $message }}</span>@enderror
                        </label>
                    </div>

                    <div style="display:flex;gap:8px;justify-content:flex-end">
                        <button type="button" wire:click="cancelAdd" class="btn btn-ghost">Cancel</button>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="addReview,screenshot,avatar,photos">Add review</button>
                    </div>
                </div>
            </form>
        </div>
    @endif
</div>
