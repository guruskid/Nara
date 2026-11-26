@extends('layouts.admin')

@section('title', 'Payment providers')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Payment providers</h1><p class="mt-1 text-xs text-slate-500">Capabilities are enforced operation-by-operation. Credentials remain in environment variables and are never stored in the database.</p></div>
</div>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    @foreach($providers as $provider)
        @php $row = $provider['row']; @endphp
        <div class="card p-5">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="text-base font-extrabold text-brand-950">{{ $provider['name'] }}</h2>
                    <p class="mt-0.5 font-mono text-[0.65rem] text-slate-500">{{ $provider['slug'] }}</p>
                </div>
                <div class="flex gap-1.5">
                    @if($active === $provider['slug'])
                        <span class="badge badge-green">Default</span>
                    @endif
                    @if($row?->enabled)
                        <span class="badge badge-blue">Enabled</span>
                    @else
                        <span class="badge badge-slate">Disabled</span>
                    @endif
                </div>
            </div>

            <div class="mt-3 flex flex-wrap gap-1.5">
                @foreach($provider['configured'] as $config)
                    <span class="badge {{ $config['configured'] ? 'badge-green' : 'badge-red' }}">{{ $config['key'] }}: {{ $config['configured'] ? 'set' : 'missing' }}</span>
                @endforeach
            </div>

            @if($row)
                <form method="POST" action="{{ route('admin.providers.update', $provider['slug']) }}" class="mt-4 space-y-3">
                    @csrf
                    @method('PUT')
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="flex items-center gap-2 text-xs font-bold text-slate-700"><input type="checkbox" name="enabled" value="1" class="rounded border-line" @checked($row->enabled)> Enabled</label>
                        <label class="flex items-center gap-2 text-xs font-bold text-slate-700"><input type="checkbox" name="supports_usd" value="1" class="rounded border-line" @checked($row->supports_usd)> USD approved</label>
                        <div class="flex items-center gap-2 text-xs">
                            <span class="text-slate-500">Mode</span>
                            <select name="mode" class="input py-1.5">
                                <option value="sandbox" @selected($row->mode === 'sandbox')>sandbox</option>
                                <option value="live" @selected($row->mode === 'live')>live</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <p class="field-label">Capabilities</p>
                        <div class="grid gap-1.5 sm:grid-cols-2">
                            @foreach($capabilities as $capability)
                                <label class="flex items-center gap-2 text-[0.68rem] font-semibold text-slate-600">
                                    <input type="checkbox" name="capabilities[]" value="{{ $capability->value }}" class="rounded border-line" @checked(in_array($capability->value, $row->capabilityList(), true))>
                                    {{ $capability->label() }}
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="field-label" for="currencies-{{ $provider['slug'] }}">Supported collection currencies (ISO codes)</label>
                        <input class="input" id="currencies-{{ $provider['slug'] }}" name="collection_currencies" value="{{ implode(', ', $row->collection_currencies ?? []) }}" placeholder="NGN, GHS, KES">
                        <p class="help">Separate with commas. Only enable currencies the provider has approved. Leave empty to mean NGN only.</p>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-[0.4fr_1fr]">
                        <div><label class="field-label" for="priority-{{ $provider['slug'] }}">Priority</label><input class="input" id="priority-{{ $provider['slug'] }}" name="priority" type="number" min="0" max="100" value="{{ $row->priority }}"></div>
                        <div><label class="field-label" for="notes-{{ $provider['slug'] }}">Notes</label><input class="input" id="notes-{{ $provider['slug'] }}" name="notes" value="{{ $row->notes }}"></div>
                    </div>

                    <button class="btn btn-primary btn-sm" type="submit">Save provider</button>
                </form>

                @if(auth('admin')->user()?->canManageSettings())
                    <form method="POST" action="{{ route('admin.providers.activate', $provider['slug']) }}" class="mt-2">
                        @csrf
                        <input type="hidden" name="target" value="active_payment_provider">
                        <button class="btn btn-secondary btn-sm" type="submit">Set as default provider</button>
                    </form>
                @endif
            @else
                <p class="mt-4 text-xs text-red-700">Provider row is missing. Run <code class="rounded bg-slate-100 px-1">php artisan nara:sync-providers</code>.</p>
            @endif
        </div>
    @endforeach
</div>

<div class="card mt-4 p-5">
    <h2 class="text-sm font-extrabold text-brand-950">Capability routing</h2>
    <p class="mt-1 text-xs text-slate-500">Leave blank to use the default provider. Configure separate providers for collection, payout, verification and conversion.</p>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach(['collection_provider' => 'NGN collection', 'collection_provider_USD' => 'USD collection', 'payout_provider' => 'Payouts', 'verification_provider' => 'Bank verification', 'conversion_provider' => 'FX conversion'] as $key => $label)
            <div class="rounded-xl border border-line p-3">
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">{{ $label }}</p>
                <p class="mt-1 text-sm font-extrabold text-brand-950">{{ $routing[$key] ?: 'Default' }}</p>
            </div>
        @endforeach
    </div>
    @if(auth('admin')->user()?->canManageSettings())
        <a href="{{ route('admin.settings.index') }}" class="btn btn-secondary btn-sm mt-4">Edit routing in settings</a>
    @endif
</div>
@endsection
