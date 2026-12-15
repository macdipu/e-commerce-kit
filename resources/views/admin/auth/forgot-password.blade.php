<x-layouts.guest title="Reset your password" sub="Enter your email and we will send a reset link.">
    @if (session('status'))
        <div class="banner-note good" role="status"><x-admin.lucide name="check-circle" style="color:var(--good-ink)" /> <span>{{ session('status') }}</span></div>
    @endif
    @if (in_array(config('mail.default'), ['log', 'array'], true))
        {{-- No real email sending: say so instead of promising a link that never arrives. --}}
        <div class="banner-note warn" role="note"><x-admin.lucide name="info" style="color:var(--warn-ink)" /> <span>This shop cannot send emails yet, so no reset link will arrive. Ask the shop owner to set a new password for you (Employees → your name). Owner locked out? Run <code>php artisan hellosquare:rescue-admin</code> on the server.</span></div>
    @endif
    <form method="POST" action="{{ route('password.email') }}" style="display:flex;flex-direction:column;gap:16px">
        @csrf
        <x-float-field kit="admin" id="email" :label="__('Email')" type="email" name="email" :value="old('email')" placeholder="you@shop.com" required autofocus autocomplete="username" :error="$errors->first('email')" />
        <button type="submit" class="btn btn-primary" style="width:100%;height:44px">Send reset link</button>
    </form>
    <a class="link" href="{{ route('login') }}" style="text-align:center">Back to sign in</a>
</x-layouts.guest>
