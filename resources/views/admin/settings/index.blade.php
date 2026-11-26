@extends('layouts.admin')

@section('title', 'System settings')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">System settings</h1><p class="mt-1 text-xs text-slate-500">Changes are audited. Provider credentials are configured only through environment variables.</p></div>
</div>

<form method="POST" action="{{ route('admin.settings.update') }}" class="mt-4 grid gap-4 lg:grid-cols-2">
    @csrf
    @method('PUT')

    @foreach($groups as $group => $definitions)
        <div class="card p-5 {{ $group === 'providers' ? 'lg:col-span-2' : '' }}">
            <h2 class="text-sm font-extrabold capitalize text-brand-950">{{ str_replace('_', ' ', $group) }}</h2>
            <div class="mt-4 space-y-4">
                @foreach($definitions as $definition)
                    @php
                        $key = $definition['key'];
                        $value = $values[$key] ?? ($definition['default'] ?? null);
                        $isProviderField = in_array($key, ['active_payment_provider','collection_provider','collection_provider_USD','payout_provider','verification_provider','conversion_provider'], true);
                    @endphp

                    @if($definition['type'] === 'boolean')
                        <label class="flex items-start gap-2.5 rounded-xl border border-line p-3">
                            <input type="hidden" name="settings[{{ $key }}]" value="0">
                            <input type="checkbox" name="settings[{{ $key }}]" value="1" class="mt-0.5 rounded border-line text-brand-900" @checked((bool) $value)>
                            <span>
                                <span class="block text-xs font-extrabold text-brand-950">{{ $definition['label'] }}</span>
                                @if(! empty($definition['description']))<span class="mt-0.5 block text-[0.65rem] text-slate-500">{{ $definition['description'] }}</span>@endif
                            </span>
                        </label>
                    @elseif($isProviderField)
                        <div>
                            <label class="field-label" for="setting-{{ $key }}">{{ $definition['label'] }}</label>
                            <select class="input" id="setting-{{ $key }}" name="settings[{{ $key }}]">
                                <option value="">Use default provider</option>
                                @foreach($providers as $provider)
                                    <option value="{{ $provider->slug }}" @selected((string) $value === $provider->slug)>{{ $provider->name }}{{ $provider->enabled ? '' : ' (disabled)' }}</option>
                                @endforeach
                            </select>
                            <p class="help">The operation will fail explicitly if the selected provider does not support the required capability.</p>
                        </div>
                    @elseif($definition['type'] === 'array')
                        <div>
                            <label class="field-label" for="setting-{{ $key }}">{{ $definition['label'] }}</label>
                            <input class="input" id="setting-{{ $key }}" name="settings[{{ $key }}]" value="{{ implode(',', is_array($value) ? $value : []) }}">
                            <p class="help">{{ $key === 'enabled_collection_currencies' ? 'Comma-separated ISO currency codes, for example NGN, GHS, KES. Provider support is checked separately.' : 'Comma-separated values. Expiry options must be at least 5 minutes.' }}</p>
                        </div>
                    @else
                        <div>
                            <label class="field-label" for="setting-{{ $key }}">{{ $definition['label'] }}</label>
                            <input class="input" id="setting-{{ $key }}" name="settings[{{ $key }}]" type="{{ $definition['type'] === 'integer' ? 'number' : 'text' }}" value="{{ is_scalar($value) ? $value : '' }}">
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    @endforeach

    <div class="lg:col-span-2">
        <div class="card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-extrabold text-brand-950">Save settings</p>
                    <p class="mt-1 text-xs text-slate-500">Provider capability checks are applied at runtime. Enabling USD here does not override provider approval.</p>
                </div>
                <button class="btn btn-primary" type="submit">Save all settings</button>
            </div>
        </div>
    </div>
</form>
@endsection
