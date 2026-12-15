@php $emailKnown = filled(old('email', $request->email)) && ! $errors->has('email'); @endphp
<x-layouts.guest title="Choose a new password" sub="Use at least 8 characters. Avoid passwords you use elsewhere.">
    {{-- The strength bar is only a hint; the server enforces the password rules. --}}
    <form method="POST" action="{{ route('password.update') }}" style="display:flex;flex-direction:column;gap:16px"
          x-data="{ pw: '', get score() { const p = this.pw; if (!p) return 0; let s = p.length >= 8 ? 1 : 0; if (p.length >= 12) s++; if (/[a-z]/.test(p) && /[A-Z0-9]/.test(p)) s++; if (/[^A-Za-z0-9]/.test(p)) s++; return Math.max(1, s); } }">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        @if ($emailKnown)
            <input type="hidden" name="email" value="{{ old('email', $request->email) }}">
        @else
            <x-float-field kit="admin" id="email" :label="__('Email')" type="email" name="email" :value="old('email', $request->email)" required autocomplete="username" :error="$errors->first('email')" />
        @endif
        <x-float-field kit="admin" id="password" :label="__('New password')" type="password" name="password" x-model="pw" required autofocus autocomplete="new-password" :error="$errors->first('password')" />
        <x-float-field kit="admin" id="password_confirmation" :label="__('Confirm new password')" type="password" name="password_confirmation" required autocomplete="new-password" />
        <div style="display:flex;gap:6px" role="img" :aria-label="'Password strength: ' + ['none', 'weak', 'fair', 'good', 'strong'][score]">@for ($i = 1; $i <= 4; $i++)<span style="flex:1;height:4px;border-radius:2px;background:var(--line)" :style="score >= {{ $i }} && { background: score < 2 ? 'var(--bad)' : (score < 3 ? 'var(--accent)' : 'var(--good)') }"></span>@endfor</div>
        <button type="submit" class="btn btn-primary" style="width:100%;height:44px">Save new password</button>
    </form>
</x-layouts.guest>
