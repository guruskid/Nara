@extends('layouts.app')

@section('title', 'Create a payment request')
@section('description', 'Choose the currency you want to collect and create a temporary receiving account.')

@section('content')
<div class="container-nara max-w-3xl py-10 sm:py-14">
    <x-wizard-progress :steps="[1 => 'Currency', 2 => 'Amount', 3 => 'Bank', 4 => 'Review']" :current="1" />

    <div class="mt-8">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Step 1 of 4</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">Where is your payer sending from?</h1>
        <p class="mt-2 text-sm text-slate-600">Choose the currency your payer will send. Every collection currently settles in Nigerian naira; more settlement currencies are coming later.</p>
    </div>

    @include('partials.flashes')

    @include('partials.settlement-country')

    @if($currencies->isEmpty())
        <div class="mt-7 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            No collection currencies are enabled right now. Please contact support.
        </div>
    @else
        <form method="POST" action="{{ route('create.currency.store') }}" class="mt-7 space-y-5" x-data="{ selected: @js(old('collection_currency', $currencies->first()->value)) }">
            @csrf

            <div class="card p-6">
                <label class="field-label" for="collection_currency">Collection currency</label>
                <select id="collection_currency" name="collection_currency" class="input h-14 text-base font-extrabold" x-model="selected">
                    @foreach($currencies as $currency)
                        <option value="{{ $currency->value }}">
                            {{ $currency->flag() }} {{ $currency->value }} · {{ $currency->country() }} — {{ $currency->label() }}
                        </option>
                    @endforeach
                </select>

                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach($currencies->filter(fn ($currency) => in_array($currency->value, ['NGN', 'GHS', 'KES', 'ZAR', 'XOF', 'EGP', 'USD'], true))->take(7) as $currency)
                        <button type="button" class="rounded-lg border px-3 py-1.5 text-xs font-extrabold transition"
                                :class="selected === '{{ $currency->value }}' ? 'border-brand-600 bg-brand-50 text-brand-900' : 'border-line bg-canvas text-slate-600 hover:border-brand-500'"
                                @click="selected = '{{ $currency->value }}'">
                            {{ $currency->flag() }} {{ $currency->value }}
                        </button>
                    @endforeach
                </div>

                <div class="mt-5 rounded-xl bg-brand-50 p-4">
                    <p class="text-xs font-extrabold uppercase tracking-wider text-brand-900">Settlement</p>
                    <p class="mt-1 text-sm text-brand-900/80">Your collection settles in <strong>NGN</strong> to a verified Nigerian bank account. Cross-border collections require a provider-supported exchange quote.</p>
                </div>
            </div>

            @if($currencies->contains('value', 'USD') && ! $usdEnabled)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-relaxed text-amber-900">
                    <strong>USD is not enabled.</strong> USD collection requires provider approval and a supported corridor.
                    <a href="{{ route('usd') }}" class="font-extrabold underline">Read more</a>.
                </div>
            @endif

            <div class="pt-1">
                <button type="submit" class="btn btn-primary h-12 w-full sm:w-auto sm:px-8">Continue to amount</button>
            </div>
        </form>
    @endif

    <p class="mt-6 text-xs text-slate-500">Already created a request? Use the private management link you saved. NARA cannot recover it for you because no account is required.</p>
</div>
@endsection
