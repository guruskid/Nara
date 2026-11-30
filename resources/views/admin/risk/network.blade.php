@extends('layouts.admin')

@section('title', 'Network intelligence')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Network intelligence</h1>
        <p class="mt-1 text-xs text-slate-500">Shared devices, IPs, bank accounts and emails across beneficiary accounts.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    @foreach([
        ['Shared devices', $clusters['devices'], 'device_hash', 'Device hash'],
        ['Shared IP addresses', $clusters['ips'], 'ip', 'IP address'],
        ['Shared bank accounts', $clusters['bank_accounts'], 'account_number_hash', 'Bank hash'],
        ['Shared emails', $clusters['emails'], 'creator_email_hash', 'Email hash'],
    ] as [$title, $rows, $key, $label])
        <div class="card overflow-hidden">
            <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">{{ $title }}</h2></div>
            <div class="overflow-x-auto">
                <table class="table-nara">
                    <thead><tr><th>{{ $label }}</th><th>Accounts</th><th>Orders</th></tr></thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr>
                                <td class="max-w-[16rem] break-all font-mono text-[0.62rem]">{{ $row->{$key} ?? '—' }}</td>
                                <td class="font-bold">{{ $row->accounts ?? 0 }}</td>
                                <td class="text-xs text-slate-500">{{ $row->orders ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-6 text-center text-xs text-slate-500">No shared clusters detected.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>
@endsection