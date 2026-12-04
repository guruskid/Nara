@extends('layouts.admin')

@section('title', 'System settings')

@php
    $providerKeys = ['active_payment_provider','collection_provider','collection_provider_USD','payout_provider','verification_provider','conversion_provider'];
@endphp

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div class="max-w-2xl">
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">System settings</h1>
        <p class="mt-1 text-sm text-slate-500">Changes are audited. KYC and risk policy changes require a second administrator.</p>
    </div>
    <a href="{{ route('admin.settings.changes') }}" class="btn btn-secondary btn-sm">
        Approvals &amp; history
        @if($pendingChanges > 0)
            <span class="badge badge-amber ml-1" aria-label="{{ $pendingChanges }} pending">{{ $pendingChanges }}</span>
        @endif
    </a>
</div>

@include('partials.flashes')

@if($errors->any())
    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
        <p class="font-bold">Settings were not saved. Fix the following and try again:</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('admin.settings.update') }}" class="mt-5 grid items-start gap-5 lg:grid-cols-[13rem_minmax(0,1fr)]">
    @csrf
    @method('PUT')

    {{-- Section navigation --}}
    <nav aria-label="Settings sections" class="lg:sticky lg:top-4">
        <ul class="flex gap-1.5 overflow-x-auto pb-1 lg:flex-col lg:overflow-visible lg:pb-0">
            @foreach($groups as $group => $definitions)
                <li class="shrink-0">
                    <a href="#group-{{ $group }}"
                       class="flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm font-bold text-slate-600 hover:bg-white hover:text-brand-950 focus-visible:bg-white focus-visible:text-brand-950">
                        <span class="whitespace-nowrap">{{ \Illuminate\Support\Str::headline($group) }}</span>
                        <span class="hidden text-xs font-medium text-slate-500 lg:inline">{{ count($definitions) }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    <div class="min-w-0 space-y-5">
        @foreach($groups as $group => $definitions)
            @php
                $groupHasProviderFields = collect($definitions)->contains(fn ($d) => in_array($d['key'], $providerKeys, true));
            @endphp

            <section id="group-{{ $group }}" class="card scroll-mt-4 overflow-hidden" aria-labelledby="heading-{{ $group }}">
                <header class="border-b border-line px-5 py-4">
                    <h2 id="heading-{{ $group }}" class="text-base font-extrabold text-brand-950">{{ \Illuminate\Support\Str::headline($group) }}</h2>
                    @if($groupHasProviderFields)
                        <p class="mt-1 max-w-2xl text-sm text-slate-500">
                            An operation fails explicitly if the selected provider doesn’t support the capability it needs. Choose “Use default provider” to fall back to the platform default.
                        </p>
                    @endif
                </header>

                <div class="divide-y divide-line">
                    @foreach($definitions as $definition)
                        @php
                            $key = $definition['key'];
                            $value = $values[$key] ?? ($definition['default'] ?? null);
                            $isProviderField = in_array($key, $providerKeys, true);
                            $isBoolean = $definition['type'] === 'boolean';
                            $isArray = $definition['type'] === 'array';
                            $isText = $definition['type'] === 'text';
                            $isSelect = $definition['type'] === 'select';
                            $arrayHelp = $key === 'enabled_collection_currencies'
                                ? 'Comma-separated ISO currency codes, for example NGN, GHS, KES. Provider support is checked separately.'
                                : 'Comma-separated values. Expiry options must be at least 5 minutes.';
                        @endphp

                        <div class="grid gap-2 px-5 py-4 sm:items-center sm:gap-8 {{ $isArray ? 'sm:grid-cols-[1fr_22rem]' : 'sm:grid-cols-[1fr_16rem]' }}">
                            <div class="min-w-0">
                                <label class="text-sm font-bold text-brand-950" for="setting-{{ $key }}">{{ $definition['label'] }}</label>
                                @if(! empty($definition['description']))
                                    <p class="mt-0.5 max-w-prose text-xs leading-relaxed text-slate-500">{{ $definition['description'] }}</p>
                                @endif
                                @if($isArray)
                                    <p class="mt-0.5 max-w-prose text-xs leading-relaxed text-slate-500" id="help-{{ $key }}">{{ $arrayHelp }}</p>
                                @endif
                            </div>

                            <div class="{{ $isBoolean ? 'sm:justify-self-end' : '' }}">
                                @if($isBoolean)
                                    <input type="hidden" name="settings[{{ $key }}]" value="0">
                                    <label for="setting-{{ $key }}" class="inline-flex cursor-pointer items-center">
                                        <input type="checkbox" id="setting-{{ $key }}" name="settings[{{ $key }}]" value="1" class="peer sr-only" role="switch" @checked((bool) $value)>
                                        <span aria-hidden="true"
                                              class="relative block h-6 w-11 cursor-pointer rounded-full bg-slate-300 transition-colors peer-checked:bg-brand-900 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-900/40 peer-focus-visible:ring-offset-2 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition-transform after:content-[''] peer-checked:after:translate-x-5"></span>
                                    </label>

                                @elseif($isProviderField)
                                    <select class="input" id="setting-{{ $key }}" name="settings[{{ $key }}]">
                                        <option value="">Use default provider</option>
                                        @foreach($providers as $provider)
                                            <option value="{{ $provider->slug }}" @selected((string) $value === $provider->slug)>{{ $provider->name }}{{ $provider->enabled ? '' : ' (disabled)' }}</option>
                                        @endforeach
                                    </select>

                                @elseif($isArray)
                                    <input class="input" id="setting-{{ $key }}" name="settings[{{ $key }}]"
                                           value="{{ implode(',', is_array($value) ? $value : []) }}" aria-describedby="help-{{ $key }}">

                                @elseif($isText)
                                    <textarea class="input min-h-28" id="setting-{{ $key }}" name="settings[{{ $key }}]" rows="4">{{ is_scalar($value) ? $value : '' }}</textarea>

                                @elseif($isSelect)
                                    <select class="input" id="setting-{{ $key }}" name="settings[{{ $key }}]">
                                        @foreach(($definition['options'] ?? []) as $optionValue => $optionLabel)
                                            <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
                                        @endforeach
                                    </select>

                                @else
                                    <input class="input" id="setting-{{ $key }}" name="settings[{{ $key }}]"
                                           type="{{ $definition['type'] === 'integer' ? 'number' : 'text' }}"
                                           @if($definition['type'] === 'integer') inputmode="numeric" @endif
                                           value="{{ is_scalar($value) ? $value : '' }}">
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach

        {{-- Save bar stays in view while scrolling --}}
        <div class="sticky bottom-3 z-10">
            <div class="card flex flex-wrap items-center justify-between gap-3 p-4 shadow-lg">
                <p class="max-w-xl text-xs leading-relaxed text-slate-600">
                    Provider capability checks are applied at runtime. Enabling USD here does not override provider approval.
                </p>
                <button class="btn btn-primary" type="submit">Save all settings</button>
            </div>
        </div>
    </div>
</form>
@endsection