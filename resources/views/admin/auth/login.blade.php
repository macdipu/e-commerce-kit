@php $shopName = settings('business.name', config('app.name')); @endphp
<x-layouts.guest title="Sign in to admin" heading="Welcome back" :sub="'Sign in to manage '.$shopName.'.'">
    @if (session('status'))
        <div class="banner-note good" role="status"><x-admin.lucide name="check-circle" style="color:var(--good-ink)" /> <span>{{ session('status') }}</span></div>
    @endif
    @if (\App\Domain\Settings\PublicDemo::enabled())
        @php $demoEmail = \App\Domain\Settings\PublicDemo::LOGIN; $demoPassword = \App\Domain\Settings\PublicDemo::PASSWORD; @endphp
        <div class="banner-note" role="note" style="flex-direction:column;align-items:flex-start;gap:6px">
            <strong>Admin demo: for demo purposes, sign in with</strong>
            <span>ID: <code>{{ $demoEmail }}</code> &nbsp; Password: <code>{{ $demoPassword }}</code></span>
            <button type="button" class="btn btn-ghost btn-sm" onclick="[['email', @js($demoEmail)], ['password', @js($demoPassword)]].forEach(([id, v]) => { const f = document.getElementById(id); f.value = v; f.dispatchEvent(new Event('input', { bubbles: true })); });">Fill in the demo login</button>
            <span class="help">Sample data only. The demo admin is view only: you can look around, but changes are turned off.</span>
        </div>
    @endif
    <form method="POST" action="{{ route('login') }}" style="display:flex;flex-direction:column;gap:16px" novalidate>
        @csrf
        <x-float-field kit="admin" id="email" :label="__('Email')" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" :error="$errors->first('email')" />
        <x-float-field kit="admin" id="password" :label="__('Password')" type="password" name="password" required autocomplete="current-password" />
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px"><label style="display:flex;gap:10px;align-items:center"><input type="checkbox" name="remember" class="cb" @checked(old('remember'))><span>Keep me signed in</span></label><a class="link" href="{{ route('password.request') }}">Forgot password?</a></div>
        <button type="submit" class="btn btn-primary" style="width:100%;height:44px">Sign in</button>
    </form>
    <p class="help" style="text-align:center">Trouble signing in? Ask the shop owner to reset your password.</p>
</x-layouts.guest>
