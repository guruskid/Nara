@extends('layouts.app')

@section('title', 'Request live access')
@section('content')
<div class="container-nara max-w-3xl py-8 sm:py-12">
    @include('partials.flashes')

    <a href="{{ route('developer.dashboard') }}" class="text-xs font-bold text-slate-500 hover:text-brand-900">← Developer dashboard</a>
    <div class="mt-3">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">KYB / KYC</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">Request live access</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Tell us about the business behind the integration. NARA reviews this information and the payment provider’s approval before issuing live access. Sandbox keys continue to work while you wait.</p>
    </div>

    @if($user->live_access_status === 'rejected')
        <div class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <p class="font-extrabold">Previous application was not approved.</p>
            <p class="mt-1">{{ $user->live_access_rejection_reason }}</p>
        </div>
    @endif

    <form method="POST" action="{{ route('developer.live-access.store') }}" enctype="multipart/form-data" class="mt-5 space-y-4">
        @csrf
        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Business details</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="field-label" for="legal_name">Registered legal name</label>
                    <input id="legal_name" name="legal_name" class="input" value="{{ old('legal_name', $user->company_name) }}" required>
                    @error('legal_name')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="business_type">Business type</label>
                    <select id="business_type" name="business_type" class="input" required>
                        <option value="">Select type</option>
                        @foreach(['Sole proprietor','Limited company','Partnership','Non-profit','Individual / freelancer','Other'] as $type)
                            <option value="{{ $type }}" @selected(old('business_type') === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                    @error('business_type')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="country">Country of incorporation</label>
                    <select id="country" name="country" class="input" required>
                        <option value="">Select country</option>
                        @foreach(['NG' => 'Nigeria', 'GH' => 'Ghana', 'KE' => 'Kenya', 'ZA' => 'South Africa', 'CI' => 'Côte d’Ivoire', 'SN' => 'Senegal', 'CM' => 'Cameroon', 'EG' => 'Egypt', 'MA' => 'Morocco', 'TZ' => 'Tanzania', 'UG' => 'Uganda', 'RW' => 'Rwanda', 'ZM' => 'Zambia'] as $code => $name)
                            <option value="{{ $code }}" @selected(old('country') === $code)>{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('country')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="website">Website</label>
                    <input id="website" name="website" type="url" class="input" value="{{ old('website') }}" placeholder="https://">
                    @error('website')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="registration_number">Business registration number</label>
                    <input id="registration_number" name="registration_number" class="input" value="{{ old('registration_number') }}" required>
                    @error('registration_number')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="tax_id">Tax / TIN <span class="font-normal text-slate-400">(optional)</span></label>
                    <input id="tax_id" name="tax_id" class="input" value="{{ old('tax_id') }}">
                    @error('tax_id')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Representative</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="representative_name">Representative full name</label>
                    <input id="representative_name" name="representative_name" class="input" value="{{ old('representative_name', $user->name) }}" required>
                    @error('representative_name')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="representative_role">Role / authority</label>
                    <select id="representative_role" name="representative_role" class="input" required>
                        <option value="">Select role</option>
                        @foreach(['Director','Company secretary','Chief executive','Authorised signatory','Owner / proprietor','Other authorised representative'] as $role)
                            <option value="{{ $role }}" @selected(old('representative_role') === $role)>{{ $role }}</option>
                        @endforeach
                    </select>
                    @error('representative_role')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="representative_email">Representative email</label>
                    <input id="representative_email" name="representative_email" type="email" class="input" value="{{ old('representative_email', $user->email) }}" required>
                    @error('representative_email')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="representative_phone">Phone number</label>
                    <input id="representative_phone" name="representative_phone" type="tel" class="input" value="{{ old('representative_phone', $user->phone) }}" required>
                    @error('representative_phone')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="representative_id_type">ID type</label>
                    <select id="representative_id_type" name="representative_id_type" class="input" required>
                        <option value="">Select ID type</option>
                        @foreach(['National ID / NIN','International passport','Driver’s licence','Voter’s card','Residence permit'] as $type)
                            <option value="{{ $type }}" @selected(old('representative_id_type') === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                    @error('representative_id_type')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="representative_id_number">ID number</label>
                    <input id="representative_id_number" name="representative_id_number" class="input" value="{{ old('representative_id_number') }}" required>
                    @error('representative_id_number')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            <p class="mt-3 text-[0.68rem] text-slate-500">The representative must be a director, owner or authorised signatory of the business.</p>
        </div>

        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Verification documents</h2>
            <p class="mt-1 text-xs text-slate-500">PDF, JPG or PNG. Maximum 10 MB per file. Documents are stored privately and only visible to authorised NARA reviewers.</p>
            <div class="mt-4 space-y-4">
                @foreach([
                    ['company_registration_document', 'Company registration document', 'CAC certificate of incorporation, business registration certificate or equivalent.', true],
                    ['cac_status_report', 'CAC status report / company extract', 'Current CAC status report, company extract or equivalent official company record.', true],
                    ['representative_id_document', 'Representative government ID', 'Clear copy of the representative’s ID document.', true],
                    ['proof_of_address', 'Proof of business address', 'Utility bill, bank statement or tenancy document (optional).', false],
                    ['authorization_letter', 'Authorization letter', 'Letter authorising the representative, if they are not a director (optional).', false],
                ] as [$field, $label, $help, $required])
                    <div>
                        <label class="field-label" for="{{ $field }}">{{ $label }} @if($required)<span class="text-red-600">*</span>@else<span class="font-normal text-slate-400">(optional)</span>@endif</label>
                        <input id="{{ $field }}" name="{{ $field }}" type="file" accept=".pdf,.jpg,.jpeg,.png" class="input py-2" @required($required)>
                        <p class="help">{{ $help }}</p>
                        @error($field)<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Expected activity</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="expected_monthly_volume">Expected monthly volume</label>
                    <input id="expected_monthly_volume" name="expected_monthly_volume" inputmode="decimal" class="input" value="{{ old('expected_monthly_volume') }}" placeholder="0.00" required>
                    @error('expected_monthly_volume')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="volume_currency">Volume currency</label>
                    <select id="volume_currency" name="volume_currency" class="input" required>
                        @foreach(['NGN','USD','GHS','KES','ZAR','XOF','XAF','EGP','MAD'] as $code)
                            <option value="{{ $code }}" @selected(old('volume_currency', 'NGN') === $code)>{{ $code }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <span class="field-label">Collection currencies needed</span>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach(['NGN','USD','GHS','KES','ZAR','XOF','XAF','EGP','MAD','TZS','UGX','RWF','ZMW'] as $code)
                            <label class="flex items-center gap-2 rounded-lg border border-line px-2.5 py-2 text-[0.68rem] font-bold text-slate-600">
                                <input type="checkbox" name="currencies[]" value="{{ $code }}" @checked(in_array($code, (array) old('currencies', ['NGN']), true))>
                                {{ $code }}
                            </label>
                        @endforeach
                    </div>
                    @error('currencies')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="field-label" for="use_case">Describe your business and how you will use NARA</label>
                    <textarea id="use_case" name="use_case" class="input min-h-32" required minlength="30" maxlength="3000">{{ old('use_case') }}</textarea>
                    @error('use_case')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <label class="flex items-start gap-2 text-xs leading-relaxed text-slate-600">
            <input type="checkbox" name="terms_accepted" value="1" class="mt-0.5 rounded border-line" required>
            <span>I confirm this information is accurate and I am authorised to apply on behalf of this business. I agree to the <a href="{{ route('terms') }}" target="_blank" class="font-bold text-brand-900 underline">Terms</a> and <a href="{{ route('privacy') }}" target="_blank" class="font-bold text-brand-900 underline">Privacy Policy</a>.</span>
        </label>
        @error('terms_accepted')<p class="error">{{ $message }}</p>@enderror

        <x-turnstile />
        <button class="btn btn-primary h-12 w-full sm:w-auto sm:px-8" type="submit">Submit for review</button>
    </form>
</div>
@endsection
