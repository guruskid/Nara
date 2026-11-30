@extends('layouts.app')

@section('title', 'Bank details')
@section('content')
<div class="container-nara max-w-3xl py-10 sm:py-14">
    <x-wizard-progress :steps="[1 => 'Currency', 2 => 'Amount', 3 => 'Bank', 4 => 'Review']" :current="3" />

    <div class="mt-8">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Step 3 of 4</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">Where should we settle?</h1>
        <p class="mt-2 text-sm text-slate-600">We verify the account with our provider before issuing a collection account. Settlement to an unverified account is not permitted.</p>
    </div>

    @include('partials.flashes')

    @include('partials.settlement-country')

    <form method="POST" action="{{ route('create.beneficiary.verify') }}" class="mt-7 space-y-5"
          x-data="bankValidation(@js(route('create.beneficiary.validate')), @js($draft['bank_code'] ?? ''), @js($draft['account_number'] ?? ''), @js($draft['verified_at'] ?? null ? ($draft['account_name'] ?? '') : ''), @js($draft['bank_name'] ?? ''))"
          @submit="submitting = true">
        @csrf
        <div class="card p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-sm font-extrabold text-brand-950">Beneficiary bank account</h2>
                <span class="badge badge-green">NGN settlement</span>
            </div>

            <div class="mt-5 space-y-4">
                <div>
                    <label class="field-label" for="bank_code">Bank</label>
                    <select id="bank_code" name="bank_code" x-model="bank" @change="onBankChange()" class="input @error('bank_code') input-error @enderror" required>
                        <option value="">Select your bank</option>
                        @foreach($banks as $bank)
                            <option value="{{ $bank->code }}" @selected(old('bank_code', $draft['bank_code'] ?? '') === $bank->code)>{{ $bank->name }}</option>
                        @endforeach
                    </select>
                    @error('bank_code')<p class="error">{{ $message }}</p>@enderror
                </div>

                @if($savedBeneficiaries->isNotEmpty())
                    <div class="rounded-xl border border-line bg-canvas p-3">
                        <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Saved accounts</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach($savedBeneficiaries as $saved)
                                <button type="button" class="btn btn-secondary btn-sm" data-bank="{{ $saved->bank_code }}" data-account="{{ $saved->accountNumber() }}" @click="bank = $el.dataset.bank; account = $el.dataset.account; onAccountInput()">
                                    {{ $saved->bank_name }} · {{ $saved->maskedAccountNumber() }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div>
                    <label class="field-label" for="account_number">Account number</label>
                    <input id="account_number" name="account_number" x-model="account" @input="onAccountInput()" inputmode="numeric" maxlength="10" autocomplete="off" value="{{ old('account_number', $draft['account_number'] ?? '') }}" class="input font-mono tracking-wider @error('account_number') input-error @enderror" placeholder="0123456789" required>
                    @error('account_number')<p class="error">{{ $message }}</p>@enderror
                    <p class="help">We will show the verified account name before you create the request.</p>

                    @auth
                        <label class="mt-3 flex items-center gap-2 text-xs font-semibold text-slate-600">
                            <input type="checkbox" name="save_beneficiary" value="1" class="h-4 w-4 rounded border-line text-brand-900" @checked(old('save_beneficiary'))>
                            Save this bank account for next time
                        </label>
                    @endauth

                    <div x-show="loading" x-cloak class="mt-3 rounded-xl border border-line bg-canvas px-3 py-2.5 text-xs font-bold text-slate-600">
                        Checking account with the bank…
                    </div>
                    <div x-show="!loading && result" x-cloak class="mt-3 rounded-xl border border-brand-200 bg-brand-50 px-3 py-3 text-xs">
                        <p class="flex items-center gap-1.5 font-extrabold text-brand-900">
                            <svg viewBox="0 0 20 20" class="h-4 w-4" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                            Bank account verified
                        </p>
                        <p class="mt-1 font-extrabold text-brand-950" x-text="result?.account_name"></p>
                        <p class="mt-0.5 text-slate-600"><span x-text="result?.bank_name || bankName || 'Selected bank'"></span> · ending <span x-text="result?.account_number_last4 || account.slice(-4)"></span></p>
                    </div>
                    <div x-show="!loading && error" x-cloak class="mt-3 rounded-xl border border-red-200 bg-red-50 px-3 py-2.5 text-xs font-semibold text-red-700" x-text="error"></div>
                </div>
            </div>
        </div>

        <div class="card p-6">
            <h2 class="text-sm font-extrabold text-brand-950">Your contact details</h2>
            <p class="mt-1 text-xs text-slate-500">Used for payment updates and the private receipt. No NARA account is created.</p>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="creator_name">Full name</label>
                    <input id="creator_name" name="creator_name" class="input @error('creator_name') input-error @enderror" value="{{ old('creator_name', $draft['creator_name'] ?? '') }}" required autocomplete="name">
                    @error('creator_name')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="creator_email">Email address</label>
                    <input id="creator_email" name="creator_email" type="email" class="input @error('creator_email') input-error @enderror" value="{{ old('creator_email', $draft['creator_email'] ?? '') }}" required autocomplete="email">
                    @error('creator_email')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="field-label" for="creator_phone">Phone number <span class="font-normal text-slate-400">(optional, for SMS updates)</span></label>
                    <input id="creator_phone" name="creator_phone" type="tel" class="input @error('creator_phone') input-error @enderror" value="{{ old('creator_phone', $draft['creator_phone'] ?? '') }}" autocomplete="tel" placeholder="+234…">
                    @error('creator_phone')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="field-label" for="customer_note">What is this payment for? <span class="font-normal text-slate-400">(optional)</span></label>
                    <input id="customer_note" name="customer_note" class="input @error('customer_note') input-error @enderror" value="{{ old('customer_note', $draft['customer_note'] ?? '') }}" maxlength="500" placeholder="e.g. Website design invoice">
                    @error('customer_note')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <x-notice title="Your bank details stay private">
            Your account number is encrypted and never shown on the payer's page. The payer only sees NARA's temporary collection account.
        </x-notice>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex gap-4"><a href="{{ route('create.amount') }}" class="text-sm font-bold text-slate-500 hover:text-brand-900">← Change amount</a><a href="{{ route('create.start', ['new' => 1]) }}" class="text-sm font-bold text-slate-500 hover:text-brand-900">Change currency</a></div>
            <button type="submit" class="btn btn-primary h-12 px-8" :disabled="submitting">
                <span x-show="!submitting">Verify bank account</span>
                <span x-show="submitting" x-cloak>Verifying…</span>
            </button>
        </div>
    </form>
</div>
@endsection
