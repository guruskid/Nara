@extends('layouts.app')

@section('title', 'Verify your identity')
@section('description', 'Secure NARA beneficiary identity verification.')

@section('content')
<div class="min-h-[calc(100vh-4rem)] bg-canvas py-8 sm:py-12">
    <div class="container-nara max-w-2xl">
        <div class="mb-5 flex items-center justify-between">
            <x-logo />
            <span class="badge badge-green">Secure verification</span>
        </div>

        @include('partials.flashes')

        <div class="card p-6 sm:p-8">
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Beneficiary verification</p>
            <h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Verify your identity</h1>
            <p class="mt-2 text-sm leading-relaxed text-slate-600">
                A payment has been received for {{ $beneficiary->full_name ?: $beneficiary->account_name }}.
                Identity verification is required before NARA can settle the funds to the destination bank account.
            </p>

            <div class="mt-4 grid gap-2 rounded-xl border border-line bg-canvas p-4 text-xs text-slate-600">
                @if($order)
                    <p><span class="font-bold text-brand-950">Payment reference:</span> {{ $order->public_reference }}</p>
                    <p><span class="font-bold text-brand-950">Amount received:</span> {{ $order->collectionMoney()->format() }}</p>
                @endif
                <p><span class="font-bold text-brand-950">Destination:</span> {{ $beneficiary->bank_name }} {{ $beneficiary->maskedAccountNumber() }}</p>
                <p><span class="font-bold text-brand-950">Email on file:</span> {{ $beneficiary->email() ? \Illuminate\Support\Str::mask($beneficiary->email(), '*', 2, 4) : 'Not available' }}</p>
            </div>

            @if($unlocked)
                <form method="POST" action="{{ route('beneficiary.verify.submit', ['token' => $token]) }}" enctype="multipart/form-data" class="mt-6 space-y-4">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="field-label" for="full_name">Full legal name</label>
                            <input class="input" id="full_name" name="full_name" value="{{ old('full_name', $beneficiary->full_name ?: $beneficiary->account_name) }}" required>
                            @error('full_name')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="field-label" for="date_of_birth">Date of birth</label>
                            <input class="input" id="date_of_birth" name="date_of_birth" type="date" value="{{ old('date_of_birth') }}" max="{{ now()->subYears(18)->toDateString() }}" required>
                            <p class="help">You must be at least 18 years old.</p>
                            @error('date_of_birth')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="field-label" for="phone">Phone number</label>
                            <input class="input" id="phone" name="phone" type="tel" value="{{ old('phone', $beneficiary->phone()) }}" required>
                            @error('phone')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label class="field-label" for="address">Residential address</label>
                            <textarea class="input min-h-20" id="address" name="address" required>{{ old('address') }}</textarea>
                            @error('address')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="field-label" for="id_type">ID type</label>
                            <select class="input" id="id_type" name="id_type" required>
                                @foreach(['nin' => 'NIN', 'bvn' => 'BVN', 'passport' => 'Passport', 'drivers_license' => "Driver's licence"] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('id_type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('id_type')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="field-label" for="id_number">ID number</label>
                            <input class="input" id="id_number" name="id_number" value="{{ old('id_number') }}" required>
                            @error('id_number')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label class="field-label" for="id_document">Government-issued ID document</label>
                            <input class="input" id="id_document" name="id_document" type="file" accept=".pdf,.jpg,.jpeg,.png" required>
                            <p class="help">PDF, JPG or PNG. Maximum 10 MB. Stored privately and encrypted at rest by the server.</p>
                            @error('id_document')<p class="error">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <label class="flex items-start gap-2 text-xs leading-relaxed text-slate-600">
                        <input type="checkbox" name="consent" value="1" class="mt-0.5 h-4 w-4 rounded border-line" required>
                        I confirm the information is accurate and consent to identity verification and sanctions screening.
                    </label>

                    <button class="btn btn-primary h-11 w-full" type="submit">Submit for verification</button>
                </form>
            @else
                <div class="mt-6 space-y-4">
                    @if($sendFailed ?? false)
                        <p class="text-xs leading-relaxed text-amber-800">We could not send the verification code automatically. Click <strong>Send / resend code</strong> below to try again.</p>
                    @else
                        <p class="text-xs leading-relaxed text-slate-600">We sent a 6-digit code to the email address on file. Enter it below. The code is sent automatically; use resend only if it does not arrive.</p>
                    @endif

                    <form method="POST" action="{{ route('beneficiary.verify.otp', ['token' => $token]) }}">
                        @csrf
                        <button class="btn btn-secondary w-full" type="submit">Send / resend code</button>
                    </form>

                    <form method="POST" action="{{ route('beneficiary.verify.unlock', ['token' => $token]) }}" class="space-y-3">
                        @csrf
                        <div>
                            <label class="field-label" for="code">Verification code</label>
                            <input class="input text-center text-lg tracking-[0.3em]" id="code" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required>
                            @error('code')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <button class="btn btn-primary w-full" type="submit">Continue</button>
                    </form>
                </div>
            @endif

            <p class="mt-5 text-[0.65rem] leading-relaxed text-slate-500">Never share this link, your verification code or your ID document with anyone. NARA will not ask for your banking password, card PIN or OTP.</p>
        </div>
    </div>
</div>
@endsection
