@extends('layouts.admin')

@section('title', 'Screening')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Sanctions &amp; PEP screening</h1>
        <p class="mt-1 text-xs text-slate-500">No provider configured means records stay unscreened. Review manually and update the result.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

@include('partials.flashes')

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.risk.screenings') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <select class="input max-w-[12rem]" name="status">
            @foreach(['' => 'All statuses', 'unscreened' => 'Unscreened', 'clear' => 'Clear', 'potential_match' => 'Potential match', 'blocked' => 'Blocked', 'error' => 'Error'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Time</th><th>Subject</th><th>Provider</th><th>Status</th><th>Matches</th><th>Update</th></tr></thead>
            <tbody>
                @forelse($screenings as $screening)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $screening->created_at?->format('j M g:ia') }}</td>
                        <td class="text-xs"><span class="font-bold">{{ $screening->subject_name }}</span><br><span class="text-[0.65rem] text-slate-500">{{ $screening->subject_type }} #{{ $screening->subject_id }}</span></td>
                        <td class="text-xs">{{ $screening->provider }}</td>
                        <td><span class="badge {{ $screening->status === 'clear' ? 'badge-green' : (in_array($screening->status, ['blocked','potential_match'], true) ? 'badge-red' : 'badge-amber') }}">{{ $screening->status }}</span></td>
                        <td class="text-xs">{{ $screening->match_count }}</td>
                        <td>
                            @if(auth('admin')->user()?->canManageRisk())
                            <form method="POST" action="{{ route('admin.risk.screenings.update', $screening) }}" class="flex flex-wrap items-center gap-1.5">
                                @csrf
                                @method('PUT')
                                <select class="input h-8 py-1 text-xs" name="status">
                                    @foreach(['clear','potential_match','blocked'] as $option)
                                        <option value="{{ $option }}" @selected($screening->status === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
                                    @endforeach
                                </select>
                                <input class="input h-8 max-w-[12rem] py-1 text-xs" name="notes" placeholder="Review note">
                                <button class="btn btn-secondary btn-sm" type="submit">Save</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-xs text-slate-500">No screening records.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $screenings->links() }}</div>
</div>
@endsection
