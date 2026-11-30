@extends('layouts.app')

@section('title', 'Developer webhooks')
@section('description', 'Receive signed NARA payment and settlement events on your own endpoint.')

@section('content')
<div class="container-nara py-8 sm:py-12">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Developer portal</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">Webhooks</h1>
            <p class="mt-1 max-w-2xl text-sm leading-relaxed text-slate-600">NARA sends signed events when a payment request is created, paid, settled, expired or needs review. Verify the <code class="rounded bg-slate-100 px-1">X-NARA-Signature</code> header before trusting a delivery.</p>
        </div>
        <a href="{{ route('developer.dashboard') }}" class="btn btn-secondary btn-sm">Back to dashboard</a>
    </div>

    @include('partials.flashes')

    @if($manageableClients->isEmpty())
        <x-notice title="Create an API key first" class="mt-6">
            Webhooks belong to an API client. Create a sandbox key on your dashboard, then add an endpoint here.
        </x-notice>
    @else
        <div class="mt-6 card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Add an endpoint</h2>
            <p class="mt-0.5 text-xs text-slate-500">Use a public HTTPS URL. Private and loopback addresses are rejected.</p>

            <form method="POST" action="{{ route('developer.webhooks.store') }}" class="mt-4 space-y-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="field-label" for="api_client_id">API client</label>
                        <select class="input" id="api_client_id" name="api_client_id" required>
                            @foreach($manageableClients as $client)
                                <option value="{{ $client->id }}" @selected(old('api_client_id') == $client->id)>{{ $client->name }} · {{ $client->environment }}</option>
                            @endforeach
                        </select>
                        @error('api_client_id')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="field-label" for="description">Description (optional)</label>
                        <input class="input" id="description" name="description" value="{{ old('description') }}" maxlength="160" placeholder="Production order events">
                        @error('description')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label class="field-label" for="url">Endpoint URL</label>
                    <input class="input font-mono text-xs" id="url" name="url" type="url" value="{{ old('url') }}" placeholder="https://example.com/nara/webhooks" required>
                    @error('url')<p class="error">{{ $message }}</p>@enderror
                </div>

                <fieldset>
                    <legend class="field-label">Events</legend>
                    <div class="mt-1 grid gap-2 sm:grid-cols-2">
                        @foreach($events as $event => $label)
                            @continue($event === 'ping')
                            <label class="flex items-center gap-2 rounded-lg border border-line bg-canvas px-3 py-2 text-xs font-semibold text-slate-700">
                                <input type="checkbox" name="events[]" value="{{ $event }}" class="h-4 w-4 rounded border-line text-brand-900" @checked(in_array($event, old('events', ['order.paid', 'order.settled']), true))>
                                <span>{{ $label }} <code class="ml-1 text-[0.6rem] text-slate-400">{{ $event }}</code></span>
                            </label>
                        @endforeach
                    </div>
                    @error('events')<p class="error">{{ $message }}</p>@enderror
                    @error('events.*')<p class="error">{{ $message }}</p>@enderror
                </fieldset>

                <button class="btn btn-primary" type="submit">Create endpoint</button>
            </form>
        </div>

        <div class="mt-5 space-y-3">
            @forelse($endpoints as $endpoint)
                <div class="card p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="badge {{ $endpoint->active ? 'badge-green' : 'badge-slate' }}">{{ $endpoint->active ? 'Active' : 'Inactive' }}</span>
                                <span class="badge badge-slate">{{ $endpoint->apiClient?->name }}</span>
                                <span class="badge badge-slate">{{ $endpoint->apiClient?->environment }}</span>
                            </div>
                            <p class="mt-2 break-all font-mono text-xs font-bold text-brand-950">{{ $endpoint->url }}</p>
                            @if($endpoint->description)
                                <p class="mt-1 text-xs text-slate-500">{{ $endpoint->description }}</p>
                            @endif
                        </div>
                        @if($user->canManageApiClient($endpoint->apiClient))
                        <div class="flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('developer.webhooks.test', $endpoint) }}">
                                @csrf
                                <button class="btn btn-secondary btn-sm" type="submit">Send test</button>
                            </form>
                            <form method="POST" action="{{ route('developer.webhooks.rotate', $endpoint) }}" onsubmit="return confirm('Rotate the signing secret? Update your endpoint before the next delivery.');">
                                @csrf
                                <button class="btn btn-secondary btn-sm" type="submit">Rotate secret</button>
                            </form>
                            <form method="POST" action="{{ route('developer.webhooks.destroy', $endpoint) }}" onsubmit="return confirm('Delete this webhook endpoint?');">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-secondary btn-sm text-red-700" type="submit">Delete</button>
                            </form>
                        </div>
                        @endif
                    </div>

                    <div class="mt-3 flex flex-wrap gap-1.5">
                        @foreach($endpoint->eventList() as $event)
                            <span class="badge badge-slate">{{ $event }}</span>
                        @endforeach
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2 rounded-lg bg-canvas px-3 py-2">
                        <span class="text-[0.62rem] font-extrabold uppercase tracking-wider text-slate-500">Signing secret</span>
                        <code class="min-w-0 flex-1 break-all font-mono text-[0.65rem] text-brand-950">{{ $endpoint->secret() }}</code>
                        <button type="button" class="btn btn-secondary btn-sm" x-data="copyButton(@js($endpoint->secret()))" @click="copy()" x-text="copied ? 'Copied' : 'Copy'"></button>
                    </div>

                    <p class="mt-2 text-[0.65rem] text-slate-500">
                        Last success: {{ $endpoint->last_success_at?->diffForHumans() ?? 'never' }} ·
                        Last failure: {{ $endpoint->last_failure_at?->diffForHumans() ?? 'never' }} ·
                        Failures: {{ $endpoint->failure_count }}
                    </p>

                    @if($user->canManageApiClient($endpoint->apiClient))
                    <details class="mt-3">
                        <summary class="cursor-pointer text-xs font-extrabold text-brand-900">Edit endpoint</summary>
                        <form method="POST" action="{{ route('developer.webhooks.update', $endpoint) }}" class="mt-3 space-y-3">
                            @csrf
                            @method('PUT')
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="field-label" for="url-{{ $endpoint->id }}">Endpoint URL</label>
                                    <input class="input font-mono text-xs" id="url-{{ $endpoint->id }}" name="url" type="url" value="{{ $endpoint->url }}" required>
                                </div>
                                <div>
                                    <label class="field-label" for="description-{{ $endpoint->id }}">Description</label>
                                    <input class="input" id="description-{{ $endpoint->id }}" name="description" value="{{ $endpoint->description }}" maxlength="160">
                                </div>
                            </div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach($events as $event => $label)
                                    @continue($event === 'ping')
                                    <label class="flex items-center gap-2 rounded-lg border border-line bg-canvas px-3 py-2 text-xs font-semibold text-slate-700">
                                        <input type="checkbox" name="events[]" value="{{ $event }}" class="h-4 w-4 rounded border-line text-brand-900" @checked($endpoint->subscribesTo($event))>
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <label class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                                <input type="checkbox" name="active" value="1" class="h-4 w-4 rounded border-line text-brand-900" @checked($endpoint->active)>
                                Endpoint active
                            </label>
                            <button class="btn btn-primary btn-sm" type="submit">Save changes</button>
                        </form>
                    </details>
                    @endif
                </div>
            @empty
                <div class="card p-6 text-center text-sm text-slate-500">No webhook endpoints yet.</div>
            @endforelse
        </div>

        <div class="mt-6 card overflow-hidden">
            <div class="border-b border-line px-5 py-4">
                <h2 class="text-sm font-extrabold text-brand-950">Recent deliveries</h2>
                <p class="mt-0.5 text-xs text-slate-500">Failed deliveries retry with backoff for up to six attempts.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="table-nara">
                    <thead><tr><th>Time</th><th>Event</th><th>Endpoint</th><th>Status</th><th>Attempts</th><th>Response</th><th></th></tr></thead>
                    <tbody>
                        @forelse($deliveries as $delivery)
                            <tr>
                                <td class="whitespace-nowrap text-[0.65rem] text-slate-500">{{ $delivery->created_at?->format('j M g:ia') }}</td>
                                <td><span class="badge badge-slate">{{ $delivery->event_type }}</span></td>
                                <td class="max-w-[16rem] truncate text-[0.65rem] text-slate-600">{{ $delivery->endpoint?->url }}</td>
                                <td>
                                    <span class="badge {{ $delivery->status === 'delivered' ? 'badge-green' : ($delivery->status === 'failed' ? 'badge-red' : 'badge-amber') }}">{{ ucfirst($delivery->status) }}</span>
                                </td>
                                <td class="text-xs text-slate-500">{{ $delivery->attempts }}</td>
                                <td class="text-[0.65rem] text-slate-500">{{ $delivery->response_code ?? $delivery->error ?? '—' }}</td>
                                <td>
                                    @if($delivery->status !== 'delivered')
                                        <form method="POST" action="{{ route('developer.webhooks.replay', $delivery) }}">
                                            @csrf
                                            <button class="btn btn-secondary btn-sm" type="submit">Replay</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No deliveries yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="mt-6 card p-5 text-xs leading-relaxed text-slate-600">
        <h2 class="text-sm font-extrabold text-brand-950">Verifying signatures</h2>
        <p class="mt-2">Each request includes <code class="rounded bg-slate-100 px-1">X-NARA-Timestamp</code> and <code class="rounded bg-slate-100 px-1">X-NARA-Signature: sha256=&lt;hex&gt;</code>. Compute <code class="rounded bg-slate-100 px-1">hash_hmac('sha256', timestamp.'.'.rawBody, secret)</code> and compare it in constant time. Reject stale timestamps and never trust the payload without a valid signature.</p>
    </div>
</div>
@endsection
