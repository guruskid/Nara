@extends('layouts.app')

@section('title', 'Developers')
@section('description', 'Implement NARA accountless payment collection with the versioned developer API.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara grid gap-10 py-14 sm:py-20 lg:grid-cols-[1.1fr_0.9fr] lg:items-center">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Developer API</p>
            <h1 class="mt-3 text-4xl font-extrabold tracking-[-0.04em] text-brand-950 sm:text-5xl">Create a payment request from your app.</h1>
            <p class="mt-5 max-w-2xl text-base leading-relaxed text-slate-600">The NARA API creates accountless collection requests, returns the temporary receiving account and exposes a safe status/tracking response. The same server-side verification and automatic settlement engine used by the website applies to API-created orders.</p>
            <div class="mt-7 flex flex-wrap gap-3">
                @if(auth('admin')->check())
                    <a href="{{ route('admin.api-clients.index') }}" class="btn btn-primary h-11 px-5">Admin API keys</a>
                @elseif(auth()->check())
                    <a href="{{ route('developer.dashboard') }}" class="btn btn-primary h-11 px-5">Open developer dashboard</a>
                @else
                    <a href="{{ route('register') }}" class="btn btn-primary h-11 px-5">Create developer account</a>
                @endif
                <a href="{{ route('track') }}" class="btn btn-secondary h-11 px-5">Track a payment</a>
                <a href="{{ asset('openapi.json') }}" target="_blank" class="btn btn-secondary h-11 px-5">OpenAPI spec</a>
            </div>
        </div>
        <div class="card p-5">
            <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Base URL</p>
            <code class="mt-2 block break-all rounded-lg bg-brand-950 px-3 py-2 font-mono text-xs text-white">{{ url('/api/v1') }}</code>
            <p class="mt-4 text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Authentication header</p>
            <code class="mt-2 block break-all rounded-lg bg-slate-950 px-3 py-2 font-mono text-xs text-slate-100">X-API-Key: nara_sandbox_...</code>
            <p class="mt-3 text-[0.68rem] leading-relaxed text-slate-500">Developers can create sandbox keys directly in the developer dashboard. Live keys are created by a NARA administrator and are scoped to that client’s orders. Keys are shown once and hashed at rest.</p>
        </div>
    </div>
</section>

<section class="py-12 sm:py-16">
    <div class="container-nara grid gap-8 lg:grid-cols-[0.65fr_1.35fr]">
        <aside class="lg:sticky lg:top-24 lg:self-start">
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-slate-500">On this page</p>
            <nav class="mt-3 space-y-1 text-sm font-bold text-slate-600">
                <a href="#quickstart" class="block rounded-lg px-3 py-2 hover:bg-white hover:text-brand-900">Quick start</a>
                <a href="#create" class="block rounded-lg px-3 py-2 hover:bg-white hover:text-brand-900">Create an order</a>
                <a href="#status" class="block rounded-lg px-3 py-2 hover:bg-white hover:text-brand-900">Status &amp; tracking</a>
                <a href="#sandbox" class="block rounded-lg px-3 py-2 hover:bg-white hover:text-brand-900">Sandbox</a>
                <a href="#endpoints" class="block rounded-lg px-3 py-2 hover:bg-white hover:text-brand-900">Endpoint reference</a>
                <a href="#checklist" class="block rounded-lg px-3 py-2 hover:bg-white hover:text-brand-900">Integration checklist</a>
            </nav>
            <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-[0.68rem] leading-relaxed text-amber-900">
                Never call the API from frontend code with a live key. Keep API keys on your server.
            </div>
        </aside>

        <div class="space-y-8">
            <article id="quickstart" class="card p-6">
                <h2 class="text-xl font-extrabold text-brand-950">Quick start</h2>
                <ol class="mt-4 space-y-3 text-sm leading-relaxed text-slate-600">
                    <li><strong class="text-brand-950">1.</strong> <a href="{{ auth('admin')->check() ? route('admin.api-clients.index') : (auth()->check() ? route('developer.dashboard') : route('register')) }}" class="font-extrabold text-brand-900 underline">Create a developer account or sign in</a>, then generate a sandbox key from your dashboard. Live keys are issued by a NARA administrator.</li>
                    <li><strong class="text-brand-950">2.</strong> Verify a Nigerian bank account through <code class="rounded bg-slate-100 px-1">GET /api/v1/banks</code> and your own account-verification step.</li>
                    <li><strong class="text-brand-950">3.</strong> Create a payment order with <code class="rounded bg-slate-100 px-1">POST /api/v1/payment-orders</code>.</li>
                    <li><strong class="text-brand-950">4.</strong> Store the returned <code class="rounded bg-slate-100 px-1">management_url</code> and show the <code class="rounded bg-slate-100 px-1">virtual_account</code> to the payer.</li>
                    <li><strong class="text-brand-950">5.</strong> Poll <code class="rounded bg-slate-100 px-1">GET /api/v1/payment-orders/{reference}</code> or use the public status endpoint. Never infer settlement from a bank app screenshot.</li>
                </ol>
            </article>

            <article id="create" class="card p-6">
                <h2 class="text-xl font-extrabold text-brand-950">Create an order</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">Send a fixed amount, or omit <code class="rounded bg-slate-100 px-1">amount</code> for an open-amount request where the payer chooses.</p>
                <pre class="mt-4 overflow-x-auto rounded-xl bg-slate-950 p-4 text-[0.72rem] leading-relaxed text-slate-100"><code>@verbatim
curl -X POST https://getnara.com/api/v1/payment-orders \
  -H "X-API-Key: nara_sandbox_your_key" \
  -H "Content-Type: application/json" \
  -d '{
    "collection_currency": "GHS",
    "amount": null,
    "expiry_minutes": 60,
    "creator_name": "Kofi Mensah",
    "creator_email": "kofi@example.com",
    "creator_phone": "+233...",
    "bank_code": "058",
    "account_number": "0123456789",
    "customer_note": "Invoice 1042",
    "terms_accepted": true
  }'
@endverbatim</code></pre>

                <p class="mt-5 text-xs font-extrabold uppercase tracking-wider text-slate-500">Laravel / PHP</p>
                <pre class="mt-2 overflow-x-auto rounded-xl bg-slate-950 p-4 text-[0.72rem] leading-relaxed text-slate-100"><code>@verbatim
$response = Http::withHeaders([
    'X-API-Key' => config('services.nara.key'),
])->post('https://getnara.com/api/v1/payment-orders', [
    'collection_currency' => 'NGN',
    'amount' => '10000.00',
    'expiry_minutes' => 60,
    'creator_name' => 'Robert',
    'creator_email' => 'robert@example.com',
    'bank_code' => '058',
    'account_number' => '0123456789',
    'terms_accepted' => true,
]);

$order = $response->throw()->json('data');
Storage::put('nara-management-'.$order['reference'], $order['management_url']);
@endverbatim</code></pre>

                <p class="mt-5 text-xs font-extrabold uppercase tracking-wider text-slate-500">Example response</p>
                <pre class="mt-2 max-h-80 overflow-auto rounded-xl bg-slate-950 p-4 text-[0.72rem] leading-relaxed text-slate-100"><code>@verbatim
{
  "data": {
    "reference": "NARA-ABC123XYZ",
    "status": "awaiting_payment",
    "tracking": {
      "state": "awaiting_payment",
      "headline": "Waiting for your payer",
      "steps": []
    },
    "collection_currency": "NGN",
    "settlement_currency": "NGN",
    "is_open_amount": false,
    "requested_amount": "10000.00",
    "virtual_account": {
      "bank_name": "NARA partner bank",
      "account_number": "0123456789",
      "account_name": "NARA / ROBERT",
      "expires_at": "2026-11-26T12:00:00+00:00"
    },
    "payment_url": "https://getnara.com/pay/...",
    "management_url": "https://getnara.com/order/..."
  }
}
@endverbatim</code></pre>
                <p class="mt-3 text-[0.68rem] leading-relaxed text-slate-500"><strong>Store management_url securely.</strong> It contains the private management token and is returned only at creation. NARA cannot recover it.</p>
            </article>

            <article id="status" class="card p-6">
                <h2 class="text-xl font-extrabold text-brand-950">Status and tracking</h2>
                <pre class="mt-3 overflow-x-auto rounded-xl bg-slate-950 p-4 text-[0.72rem] leading-relaxed text-slate-100"><code>GET /api/v1/payment-orders/NARA-ABC123XYZ
X-API-Key: nara_sandbox_your_key</code></pre>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">The response includes the current status, collection amounts, virtual account, and a tracking object with state, headline, message and steps. API keys can only read orders created by the same client.</p>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">For a payer-facing view, use <code class="rounded bg-slate-100 px-1">GET /api/v1/payments/{publicToken}/status</code>. That endpoint is public, rate-limited and returns no beneficiary details.</p>
            </article>

            <article id="sandbox" class="card p-6">
                <h2 class="text-xl font-extrabold text-brand-950">Sandbox</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">When the sandbox provider is active, simulate a payment after creating a sandbox order:</p>
                <pre class="mt-3 overflow-x-auto rounded-xl bg-slate-950 p-4 text-[0.72rem] leading-relaxed text-slate-100"><code>@verbatim
curl -X POST https://getnara.com/api/v1/sandbox/payment-orders/NARA-ABC123XYZ/pay \
  -H "X-API-Key: nara_sandbox_your_key" \
  -H "Content-Type: application/json" \
  -d '{"amount":"250.00"}'
@endverbatim</code></pre>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">The simulator creates a signed sandbox event exactly like the webhook pipeline. Run queue workers to complete collection, conversion and payout. It is disabled in production.</p>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Test-only rates: <code class="rounded bg-slate-100 px-1">GET /api/v1/sandbox/rates</code>.</p>
            </article>

            <article id="endpoints" class="card p-6">
                <h2 class="text-xl font-extrabold text-brand-950">Endpoint reference</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="table-nara">
                        <thead><tr><th>Method</th><th>Path</th><th>Purpose</th></tr></thead>
                        <tbody>
                            <tr><td>GET</td><td class="font-mono">/api/v1/currencies</td><td>Supported currencies, limits and open-amount support</td></tr>
                            <tr><td>GET</td><td class="font-mono">/api/v1/banks</td><td>Active Nigerian settlement banks</td></tr>
                            <tr><td>POST</td><td class="font-mono">/api/v1/payment-orders</td><td>Create an accountless order</td></tr>
                            <tr><td>GET</td><td class="font-mono">/api/v1/payment-orders</td><td>Recent orders for this API client</td></tr>
                            <tr><td>GET</td><td class="font-mono">/api/v1/payment-orders/{reference}</td><td>Order status and tracking</td></tr>
                            <tr><td>POST</td><td class="font-mono">/api/v1/sandbox/payment-orders/{reference}/pay</td><td>Simulate a sandbox payment</td></tr>
                            <tr><td>GET</td><td class="font-mono">/api/v1/payments/{publicToken}/status</td><td>Public payer status</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-[0.68rem] text-slate-500">Authenticated endpoints accept <code>X-API-Key</code> or <code>Authorization: Bearer</code>. Rates are per client and return HTTP 429 when exceeded.</p>
            </article>

            <article id="checklist" class="card p-6">
                <h2 class="text-xl font-extrabold text-brand-950">Integration checklist</h2>
                <ul class="mt-4 space-y-2 text-sm leading-relaxed text-slate-600">
                    <li>✓ Keep API keys server-side and rotate/revoke them after staff or environment changes.</li>
                    <li>✓ Verify bank accounts before creating an order. Never accept an account name copied from a chat.</li>
                    <li>✓ Store <code class="rounded bg-slate-100 px-1">management_url</code> and reconcile the provider reference in your own system.</li>
                    <li>✓ Treat webhook/status events as the source of truth. Do not mark your own records paid from a client callback.</li>
                    <li>✓ Expect underpayments, overpayments and late payments to enter manual review; do not auto-refund without provider evidence.</li>
                    <li>✓ Use the sandbox for integration tests and never use real customer funds in development.</li>
                    <li>✓ Confirm provider approval before enabling non-NGN currencies or USD in production.</li>
                </ul>
            </article>
        </div>
    </div>
</section>
@endsection
