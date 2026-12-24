{{-- Web setup wizard; mirrors the design board "Setup wizard" (card, step row, fields, Back / Continue). --}}
<div class="card" style="width:100%;max-width:680px;padding:32px;display:flex;flex-direction:column;gap:20px">
    @php
        $steps = ['requirements' => 'Check hosting', 'database' => 'Database', 'shop' => 'Shop & owner', 'done' => 'Finish'];
        $at = array_search($step, array_keys($steps), true);
    @endphp
    <div style="display:flex;flex-wrap:wrap;gap:12px 28px;justify-content:center" role="list" aria-label="Setup steps">@foreach ($steps as $key => $label)<span role="listitem" @class(['step', 'on' => $key === $step, 'done' => $loop->index < $at]) @if ($key === $step) aria-current="step" @endif><b>@if ($loop->index < $at)<x-admin.lucide name="check" class="i i-sm" width="16" height="16" /><span class="sr-only">Done:</span>@else{{ $loop->iteration }}@endif</b><span>{{ $label }}</span></span>@endforeach</div>

    {{-- Also shown to the first browser when it is asked for the key (database on another server). --}}
    @if ((! $isOwner || $errors->has('setupKey') || $setupKey !== '') && $step !== 'done')
        <div class="banner-note warn" style="flex-direction:column;gap:8px">
            <b>Setup key needed</b>
            <p>@if (! $isOwner) Setup was started in another browser. @endif To continue, open your hosting <strong>File Manager</strong>, view the file <code class="code">{{ $keyPath }}</code> and type the code from it.</p>
            <input type="text" wire:model.live.debounce.400ms="setupKey" class="input" style="text-transform:uppercase" autocomplete="off" aria-label="Setup key" @error('setupKey') aria-invalid="true" @enderror>
            @error('setupKey') <p class="err">{{ $message }}</p> @enderror
        </div>
    @endif

    @if ($step === 'requirements')
        <h1 class="h1">Is this hosting ready?</h1><p class="sub">E-Commerce Kit checks your hosting. Fix anything marked with a cross, then press "Check again".</p>
        <div role="list">
            @foreach ($checks as $check)
                <div class="row" role="listitem" style="justify-content:flex-start;align-items:flex-start;padding:10px 0">
                    <span @class(['tl-dot', 'done' => $check['ok'], 'bad' => ! $check['ok']]) aria-hidden="true"><x-admin.lucide :name="$check['ok'] ? 'check' : 'x'" /></span>
                    <span style="flex:1">{{ $check['label'] }}<span class="sr-only">: {{ $check['ok'] ? 'OK' : 'needs fixing' }}</span>@unless ($check['ok'])<span class="help" style="display:block">{{ $check['help'] }}</span>@endunless</span>
                </div>
            @endforeach
        </div>
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
            <span></span>
            @if ($ready)
                <button type="button" wire:click="next" class="btn btn-primary">Continue</button>
            @else
                <button type="button" wire:click="$refresh" class="btn btn-ghost">Check again</button>
            @endif
        </div>
    @endif

    @if ($step === 'database')
        <form wire:submit="checkDatabase" style="display:contents">
            <h1 class="h1">Connect the database</h1><p class="sub">In cPanel open <strong>MySQL® Databases</strong>: create a database, create a user, then <strong>add the user to the database</strong> with ALL PRIVILEGES. Type the same names here.</p>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                <label class="field"><span>Database name</span><input class="input" id="db-database" type="text" wire:model="db.database" placeholder="cpaneluser_shop" autocomplete="off" @error('db.database') aria-invalid="true" @enderror>@error('db.database')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Database user</span><input class="input" id="db-username" type="text" wire:model="db.username" placeholder="cpaneluser_shop" autocomplete="off" @error('db.username') aria-invalid="true" @enderror>@error('db.username')<span class="err">{{ $message }}</span>@enderror</label>
            </div>
            <label class="field"><span>Database user's password</span><input class="input" id="db-password" type="password" wire:model="db.password" autocomplete="new-password">@error('db.password')<span class="err">{{ $message }}</span>@enderror</label>
            <details>
                <summary class="link" style="cursor:pointer">Database server (change only if your host says so)</summary>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-top:12px">
                    <label class="field"><span>Server</span><input class="input" id="db-host" type="text" wire:model="db.host"></label>
                    <label class="field"><span>Port</span><input class="input" id="db-port" type="text" inputmode="numeric" wire:model="db.port">@error('db.port')<span class="err">{{ $message }}</span>@enderror</label>
                </div>
            </details>
            @error('db.host') <p class="err" role="alert">{{ $message }}</p> @enderror
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <button type="button" wire:click="back" class="btn btn-ghost">Back</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled"><span wire:loading.remove wire:target="checkDatabase">Continue</span><span wire:loading wire:target="checkDatabase">Checking…</span></button>
            </div>
        </form>
    @endif

    @if ($step === 'shop')
        <form wire:submit="install" style="display:contents">
            <h1 class="h1">Tell us about your shop</h1><p class="sub">The database works. Name your shop and create the owner account you will sign in with. You can change all of this later in Settings.</p>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                <label class="field"><span>Shop name</span><input class="input" id="shop" type="text" wire:model="shop" placeholder="My Shop" @error('shop') aria-invalid="true" @enderror>@error('shop')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Website address</span><input class="input" id="url" type="url" wire:model="url" @error('url') aria-invalid="true" @enderror><span class="help">Check it is the address you typed to open this page.</span>@error('url')<span class="err">{{ $message }}</span>@enderror</label>
            </div>
            <p class="v" style="margin-bottom:-8px">Your owner account</p>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                <label class="field"><span>Your name</span><input class="input" id="name" type="text" wire:model="name" autocomplete="name" @error('name') aria-invalid="true" @enderror>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Your email (to sign in)</span><input class="input" id="email" type="email" wire:model="email" autocomplete="email" @error('email') aria-invalid="true" @enderror>@error('email')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Password</span><input class="input" id="password" type="password" wire:model="password" autocomplete="new-password" @error('password') aria-invalid="true" @enderror><span class="help">At least 10 characters, with letters and numbers.</span>@error('password')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Password again</span><input class="input" id="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password"></label>
            </div>
            @error('install') <div class="banner-note bad" role="alert"><x-admin.lucide name="info" /> <span>{{ $message }}</span></div> @enderror
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <button type="button" wire:click="back" class="btn btn-ghost">Back</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled"><span wire:loading.remove wire:target="install">Install</span><span wire:loading wire:target="install">Installing, about a minute…</span></button>
            </div>
        </form>
    @endif

    @if ($step === 'done' && $done)
        <h1 class="h1">Your shop is ready</h1><p class="sub">Two things to keep, then sign in.</p>
        <div class="field"><span class="v">Your admin address: save it, it is private</span><p class="code" style="padding:8px 12px;word-break:break-all">{{ $done['admin_url'] }}</p></div>
        <div class="field">
            <span class="v">One last step: add this cron job</span>
            <p class="help">In cPanel open <strong>Cron Jobs</strong>, choose <strong>Once Per Minute</strong> and paste this command. It sends order emails and SMS and keeps the shop tidy.</p>
            <p class="code" style="padding:8px 12px;word-break:break-all">{{ $done['cron'] }}</p>
        </div>
        @unless ($done['storage_linked'])
            <p class="help">Note: this hosting does not allow folder links, so uploaded photos are saved straight into <code class="code">public/storage</code>. That is fine.</p>
        @endunless
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap"><span></span><a href="{{ $done['admin_url'] }}" class="btn btn-primary">Go to admin sign-in</a></div>
    @endif
</div>
