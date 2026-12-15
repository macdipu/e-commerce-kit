@php
    $initials = collect(preg_split('/\s+/', trim($user->name)) ?: [])->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    $ago = fn ($at) => $at->gt(now()->subMinutes(5)) ? 'Active now' : $at->diffForHumans();
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">My profile</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    @error('general')<div class="banner-note bad" role="alert"><x-icon name="warning" class="i" /> <span>{{ $message }}</span></div>@enderror
    @if ($user->mustSetUpTwoFactor())
        <div class="banner-note warn" role="alert"><x-icon name="lock" class="i" /> <span><b>Two-step verification needed.</b> Your shop asks you to turn it on before you can use the rest of the admin. Follow the steps under “Two-step verification”.</span></div>
    @endif

    <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
        <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
            {{-- Details: saved with the bar at the bottom --}}
            <form id="profile-form" wire:submit="saveProfile" class="card">
                <div class="card-h">Details</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
                        <span class="ava ava-lg">@if ($user->avatar_url)<img src="{{ $user->avatar_url }}" alt="Your photo">@else{{ $initials }}@endif</span>
                        <label class="btn btn-outline btn-sm" style="cursor:pointer"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"></path></svg> <span wire:loading.remove wire:target="photo">{{ $user->avatar_path ? 'Change photo' : 'Add photo' }}</span><span wire:loading wire:target="photo">Uploading…</span><input type="file" wire:model="photo" accept="image/png,image/jpeg,image/webp" class="sr-only"></label>
                        @if ($user->avatar_path)<button type="button" wire:click="removePhoto" class="btn btn-ghost btn-sm">Remove</button>@endif
                        @error('photo')<span class="err" style="flex-basis:100%">{{ $message }}</span>@enderror
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field">
                            <span>Full name</span>
                            <input id="name" class="input" type="text" wire:model="name" autocomplete="name" @error('name') aria-invalid="true" @enderror>
                            @error('name')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Phone</span>
                            <input id="phone" class="input" type="text" inputmode="tel" wire:model="phone" placeholder="01XXXXXXXXX" @error('phone') aria-invalid="true" @enderror>
                            @error('phone')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Email</span>
                            <input id="email" class="input" type="email" wire:model="email" autocomplete="email" @error('email') aria-invalid="true" @enderror>
                            @error('email')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Language</span>
                            <select id="locale" class="input" wire:model="locale">
                                @foreach ($locales as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
                            </select>
                            @error('locale')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        {{-- Shown only while the email is being changed: a full-width row, so the grid above keeps its shape. --}}
                        <div x-data x-show="$wire.email.trim().toLowerCase() !== @js($user->email)" x-cloak style="grid-column:1 / -1">
                            <div class="banner-note warn" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
                                <span style="flex:1 1 220px;min-width:0"><b>Changing your sign-in email?</b> Type your current password to confirm.</span>
                                <span style="flex:0 1 280px;min-width:0;display:flex;flex-direction:column;gap:4px">
                                    <input id="emailPassword" class="input" type="password" wire:model="emailPassword" autocomplete="current-password" aria-label="Current password" placeholder="Current password" @error('emailPassword') aria-invalid="true" @enderror>
                                    @error('emailPassword')<span class="err">{{ $message }}</span>@enderror
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                {{-- Save sits with the details it saves (not below the other cards). --}}
                <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;padding:14px 20px;border-top:1px solid var(--line)"><span class="sub">Changes apply right away.</span><span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap"><button type="button" wire:click="discard" class="btn btn-ghost">Discard</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveProfile"><span wire:loading.remove wire:target="saveProfile">Save changes</span><span wire:loading wire:target="saveProfile">Saving…</span></button></span></div>
            </form>

            <form wire:submit="changePassword" class="card">
                <div class="card-h">Change password</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field">
                            <span>Current password</span>
                            <input id="current_password" class="input" type="password" wire:model="current_password" autocomplete="current-password" @error('current_password') aria-invalid="true" @enderror>
                            @error('current_password')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>New password</span>
                            <input id="new_password" class="input" type="password" wire:model="password" autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
                            @error('password')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Confirm new password</span>
                            <input id="password_confirmation" class="input" type="password" wire:model="password_confirmation" autocomplete="new-password">
                        </label>
                    </div>
                    <div><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="changePassword">Update password</button></div>
                </div>
            </form>
        </div>

        <div style="flex:0 1 380px;min-width:0;display:flex;flex-direction:column;gap:20px">
            <section class="card">
                <div class="card-h">Two-step verification</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div class="row">
                        <div style="min-width:0"><p class="v">Authenticator app</p><p class="help">Ask for a code when you sign in</p></div>
                        {{-- The switch only asks; the server turns it on/off after the password check below. --}}
                        <label class="swl" title="{{ $twoFactorEnabled && $twoFactorRequired ? 'Your shop requires this for your account' : '' }}"><input type="checkbox" aria-label="Authenticator app" @checked($twoFactorEnabled || $twoFactorPending) @disabled(($twoFactorEnabled && $twoFactorRequired) || $twoFactorPending)
                            x-on:change="$event.target.checked = {{ $twoFactorEnabled ? 'true' : 'false' }}; @if ($twoFactorEnabled) if (confirm('Turn off two-step verification?')) $wire.disableTwoFactor() @else $wire.enableTwoFactor() @endif"><span class="sw"></span></label>
                    </div>

                    @if ($twoFactorPending)
                        <div style="display:flex;flex-direction:column;gap:12px">
                            <p><b>Step 1:</b> scan this code with an app such as Google Authenticator or Microsoft Authenticator.</p>
                            <div class="paper" style="display:inline-block;padding:12px;align-self:flex-start">{!! $qrSvg !!}</div>
                            <form wire:submit="confirmTwoFactor" style="display:flex;flex-direction:column;gap:8px">
                                <label for="code"><b>Step 2:</b> type the 6-digit code it shows</label>
                                <div style="display:flex;gap:8px">
                                    <input id="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="code" class="input" style="letter-spacing:.3em" @error('code') aria-invalid="true" @enderror>
                                    <button type="submit" class="btn btn-primary">Turn on</button>
                                </div>
                                @error('code')<p class="err">{{ $message }}</p>@enderror
                            </form>
                        </div>
                    @else
                        @if ($twoFactorEnabled)
                            <div><button type="button" wire:click="revealRecoveryCodes" class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg> Show recovery codes</button></div>
                        @endif
                        {{-- Extras: password check for any change, new codes, set-up button --}}
                        <label class="field">
                            <span>Confirm your password to {{ $twoFactorEnabled ? 'change this' : 'set it up' }}</span>
                            <input id="twoFactorPassword" class="input" type="password" wire:model="twoFactorPassword" autocomplete="current-password" @error('twoFactorPassword') aria-invalid="true" @enderror>
                            @error('twoFactorPassword')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <div style="display:flex;flex-wrap:wrap;gap:8px">
                            @if ($twoFactorEnabled)
                                <button type="button" wire:click="regenerateRecoveryCodes" wire:confirm="Make new recovery codes? The old ones stop working." class="btn btn-ghost btn-sm">New codes</button>
                                @unless ($twoFactorRequired)
                                    <button type="button" wire:click="disableTwoFactor" wire:confirm="Turn off two-step verification?" class="btn btn-ghost btn-sm" style="color:var(--bad)">Turn off</button>
                                @endunless
                            @else
                                <button type="button" wire:click="enableTwoFactor" class="btn btn-primary btn-sm">Set up two-step verification</button>
                            @endif
                        </div>
                        @if ($twoFactorRequired && $twoFactorEnabled)<p class="help">Your shop requires this for your account, so it stays on.</p>@endif
                    @endif

                    @if ($recoveryCodes)
                        <div class="banner-note warn" style="flex-direction:column;gap:8px">
                            <p>Save these recovery codes somewhere safe. Each one works once if you lose your phone.</p>
                            <ul style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13px;list-style:none;margin:0;padding:0">
                                @foreach ($recoveryCodes as $rc)<li>{{ $rc }}</li>@endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            </section>

            <section class="card">
                <div class="card-h">Signed-in devices</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    @if ($devicesAvailable)
                        {{-- The newest 3 show; the rest open with "Show all" so the page stays short. --}}
                        <div x-data="{ all: false }" style="display:flex;flex-direction:column;gap:16px">
                        @forelse ($devices as $i => $d)
                            <div class="row" wire:key="device-{{ $d['key'] }}" @if ($i >= 3) x-show="all" x-cloak @endif>
                                <div style="min-width:0"><p class="v">{{ $d['name'] }}</p><p class="help">{{ $d['ip'] ?: 'Unknown address' }} · {{ $d['current'] ? 'This device' : $ago($d['last_active']) }}</p></div>
                                @if ($d['current'])
                                    <span class="chip c-active">Now</span>
                                @else
                                    <button type="button" wire:click="askSignOut('{{ $d['key'] }}')" class="btn btn-ghost btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><path d="m16 17 5-5-5-5"></path><path d="M21 12H9"></path></svg> Sign out</button>
                                @endif
                            </div>
                        @empty
                            <p class="sub">No devices found.</p>
                        @endforelse
                        @if (count($devices) > 3)
                            <div x-show="!all"><button type="button" class="link" @click="all = true">Show all {{ count($devices) }} devices</button></div>
                        @endif
                        </div>
                        @if (count($devices) > 1)
                            <div><button type="button" wire:click="askSignOut('others')" class="btn btn-ghost btn-sm">Sign out all other devices</button></div>
                        @endif
                    @else
                        <p class="help">The list of devices needs sessions stored in the database (SESSION_DRIVER=database). You can still sign out everywhere else.</p>
                        <div><button type="button" wire:click="askSignOut('others')" class="btn btn-ghost btn-sm">Sign out all other devices</button></div>
                    @endif
                </div>
            </section>
        </div>
    </div>


    @if ($signingOut !== null)
        <div class="modal-bg" wire:keydown.escape="$set('signingOut', null)">
            <form wire:submit="signOutDevices" class="modal" role="dialog" aria-modal="true" aria-labelledby="signout-title">
                <div class="card-h"><span id="signout-title">{{ $signingOut === 'others' ? 'Sign out all other devices' : 'Sign out this device' }}</span></div>
                <div class="card-b" style="display:flex;flex-direction:column;gap:12px">
                    <p>Type your password to confirm. You stay signed in here.</p>
                    <div class="field">
                        <label for="devicePassword">Password</label>
                        <input id="devicePassword" type="password" wire:model="devicePassword" autocomplete="current-password" class="input" autofocus @error('devicePassword') aria-invalid="true" @enderror>
                        @error('devicePassword')<p class="err">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:8px;padding:14px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" wire:click="$set('signingOut', null)">Cancel</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="signOutDevices">Sign out</button>
                </div>
            </form>
        </div>
    @endif
</div>
