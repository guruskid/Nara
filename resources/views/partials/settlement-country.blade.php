@if(isset($settlementCountry))
    @if($settlementCountry['enabled'])
        <div class="mt-5 rounded-xl border border-brand-100 bg-brand-50 p-4 text-sm text-brand-900">
            <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-brand-900/70">Settlement country</p>
            <p class="mt-1 leading-relaxed">You are visiting from <strong>{{ $settlementCountry['name'] }}</strong>. NARA will settle this payment to a bank account in <strong>{{ $settlementCountry['name'] }}</strong> in <strong>{{ $settlementCountry['currency'] }}</strong>.</p>
        </div>
    @else
        <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-amber-900/70">Settlement notice</p>
            <p class="mt-1 leading-relaxed">You are visiting from <strong>{{ $settlementCountry['name'] }}</strong>. Settlement to bank accounts in {{ $settlementCountry['name'] }} is not enabled yet. Every collection currently settles to a verified <strong>Nigerian bank account in NGN</strong>.</p>
        </div>
    @endif
@endif
