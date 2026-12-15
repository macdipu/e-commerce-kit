<x-layouts.guest title="Confirm your password" sub="This is a sensitive area. Please enter your password to continue.">
    <form method="POST" action="{{ route('password.confirm') }}" style="display:flex;flex-direction:column;gap:16px">
        @csrf
        <x-float-field kit="admin" id="password" :label="__('Password')" type="password" name="password" required autofocus autocomplete="current-password" :error="$errors->first('password')" />
        <button type="submit" class="btn btn-primary" style="width:100%;height:44px">Confirm</button>
    </form>
</x-layouts.guest>
