<x-layouts.guest title="Two-step verification" heading="">
    {{-- Six boxes fill one hidden "code" field; paste of a whole code works. A recovery code is the fallback. --}}
    <div x-data="{
            recovery: @js($errors->has('recovery_code')),
            d: ['', '', '', '', '', ''],
            get code() { return this.d.join('') },
            type(i, e) {
                const v = e.target.value.replace(/\D/g, '');
                if (v.length > 1) { this.fill(v); return; }
                this.d[i] = v;
                if (v && i < 5) this.$refs['d' + (i + 1)].focus();
                if (this.code.length === 6) this.$nextTick(() => this.$refs.form.requestSubmit());
            },
            back(i, e) { if (!this.d[i] && i > 0) { this.$refs['d' + (i - 1)].focus(); } },
            fill(v) {
                v = v.replace(/\D/g, '').slice(0, 6);
                for (let k = 0; k < 6; k++) this.d[k] = v[k] || '';
                this.$refs['d' + Math.min(v.length, 5)].focus();
                if (v.length === 6) this.$nextTick(() => this.$refs.form.requestSubmit());
            },
         }" style="display:contents">
        <div style="display:flex;flex-direction:column;gap:6px"><h1 class="h1">Two-step verification</h1><p class="sub" x-show="!recovery">Enter the 6-digit code from your authenticator app.</p><p class="sub" x-cloak x-show="recovery">Enter one of your emergency recovery codes.</p></div>
        <form method="POST" action="{{ route('two-factor.login') }}" x-ref="form" style="display:flex;flex-direction:column;gap:16px">
            @csrf
            <input type="hidden" name="code" :value="code" x-bind:disabled="recovery">
            <div x-show="!recovery"><div style="display:grid;grid-template-columns:repeat(6,1fr);gap:8px" role="group" aria-label="Authentication code" @paste.prevent="fill(($event.clipboardData || window.clipboardData).getData('text'))">
                @for ($i = 0; $i < 6; $i++)<input class="input" x-ref="d{{ $i }}" type="text" inputmode="numeric" maxlength="6" aria-label="Digit {{ $i + 1 }}" style="text-align:center;font-size:20px;height:52px;padding:0" @if ($i === 0) autocomplete="one-time-code" autofocus @else autocomplete="off" @endif :value="d[{{ $i }}]" @input="type({{ $i }}, $event)" @keydown.backspace="back({{ $i }}, $event)" @error('code') aria-invalid="true" @enderror>@endfor
            </div></div>
            <div x-cloak x-show="recovery"><x-float-field kit="admin" id="recovery_code" :label="__('Recovery code')" name="recovery_code" autocomplete="off" x-bind:disabled="!recovery" :error="$errors->first('recovery_code')" /></div>
            @error('code')<p class="err" role="alert">{{ $message }}</p>@enderror
            <button type="submit" class="btn btn-primary" style="width:100%;height:44px">Verify and sign in</button>
        </form>
        <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px"><button type="button" class="link" @click="recovery = !recovery"><span x-show="!recovery">Use a recovery code</span><span x-cloak x-show="recovery">Use an authenticator code</span></button><a class="link" href="{{ route('login') }}">Cancel</a></div>
    </div>
</x-layouts.guest>
