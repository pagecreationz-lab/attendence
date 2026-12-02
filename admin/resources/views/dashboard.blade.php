@extends('layout')
@section('title', request()->routeIs('attendance') ? 'Attendance' : 'Overview')
@section('content')
<div class="page-heading">
    <div><p class="eyebrow">{{ $date->format('l, F j, Y') }}</p><h1>Attendance overview</h1><p class="muted">Admin-controlled punches, breaks, permissions and leave by assigned shift.</p></div>
    <a class="button secondary" href="{{ route('export', $filters) }}">↓ Export CSV</a>
</div>
<div class="metrics">
    @foreach(['Team members' => ['◫', 'violet'], 'Present' => ['✓', 'green'], 'Late' => ['◷', 'amber'], 'On leave' => ['○', 'blue']] as $label => [$icon, $color])
    <article class="metric"><span class="metric-icon {{ $color }}" aria-hidden="true">{{ $icon }}</span><div><p>{{ $label }}</p><strong>{{ $loop->first ? $counts->sum() : ($counts[$label] ?? 0) }}</strong></div></article>
    @endforeach
</div>
@if(request()->routeIs('dashboard'))
<div class="insights">
    <section class="card chart-card">
        <h2>Attendance trend</h2><p class="muted">Present and late check-ins over seven days</p>
        <div class="bars" role="group" aria-label="Seven-day attendance trend">
            @foreach($days as $day)
                @php($count = $trend[$day->toDateString()] ?? 0)
                <div class="bar-column"><div class="bar-area"><div @class(['bar', 'current' => $loop->last]) style="height: {{ max(2, round(100 * $count / max(1, $trend->max()))) }}%"><span>{{ $count }}</span></div></div><small>{{ $day->format('D j') }}</small></div>
            @endforeach
        </div>
    </section>
    <section class="card breakdown">
        <h2>Daily breakdown</h2><p class="muted">{{ $date->format('F j') }}</p>
        <div class="breakdown-list">
            @foreach(['Present' => 'green', 'Late' => 'amber', 'On leave' => 'blue', 'Unmarked' => 'gray'] as $label => $color)
            <a href="{{ route('attendance', ['date' => $filters['date'], 'status' => $label]) }}"><span class="dot {{ $color }}"></span>{{ $label }}<strong>{{ $counts[$label] ?? 0 }}</strong></a>
            @endforeach
        </div>
    </section>
</div>
@endif
@if(request()->routeIs('attendance'))
<section class="card records">
    <div class="section-heading"><div><h2>Attendance records</h2><p class="muted">{{ $rows->total() }} matching {{ Str::plural('employee', $rows->total()) }} @if($filters['date'] === now('Asia/Kolkata')->toDateString())· Use the quick buttons to record the next action.@endif</p></div>@if(auth()->user()->canAccess('employees'))<a class="text-link" href="{{ route('employees') }}">Manage employees →</a>@endif</div>
    <form method="get" action="{{ url()->current() }}" class="filters">
        <label class="search">Search<input name="q" placeholder="Name, code or department" value="{{ $filters['q'] }}"></label>
        <label>Date<input name="date" type="date" value="{{ $filters['date'] }}" min="2000-01-01" max="{{ now('Asia/Kolkata')->toDateString() }}" required></label>
        <label>Status<select name="status"><option value="">All statuses</option>@foreach([...$statuses, 'Unmarked'] as $status)<option @selected($filters['status'] === $status)>{{ $status }}</option>@endforeach</select></label>
        <button class="button secondary">Apply filters</button>
    </form>
    <div class="table-wrap"><table>
        <thead><tr><th>Employee</th><th>Shift</th><th>Status</th><th>Punches</th><th>Break</th><th>Permission</th><th>Action</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
        <tr><td><div class="person"><span class="avatar">{{ mb_strtoupper(mb_substr($row->name, 0, 1)) }}</span><span><strong>{{ $row->name }}</strong><small>{{ $row->code }} · {{ $row->department }}</small></span></div></td><td><strong>{{ $row->shift_name ?? 'No shift' }}</strong><small class="table-subtitle">{{ $row->shift_starts_at ? substr($row->shift_starts_at, 0, 5).'–'.substr($row->shift_ends_at, 0, 5) : '—' }}</small></td><td><span class="pill {{ Str::slug($row->status ?? 'Unmarked') }}">{{ $row->status ?? 'Unmarked' }}</span></td><td>{{ $row->checked_in ? substr($row->checked_in, 0, 5) : '—' }} → {{ $row->checked_out ? substr($row->checked_out, 0, 5) : '—' }}</td><td>{{ $row->break_started ? substr($row->break_started, 0, 5) : '—' }} → {{ $row->break_ended ? substr($row->break_ended, 0, 5) : '—' }}</td><td>{{ $row->permission_started ? substr($row->permission_started, 0, 5) : '—' }} → {{ $row->permission_ended ? substr($row->permission_ended, 0, 5) : '—' }}</td>
        <td><div class="quick-actions">
        @if($filters['date'] === now('Asia/Kolkata')->toDateString())
            @if(!$row->status)
                @foreach(['punch_in' => ['Punch in', 'primary'], 'leave' => ['On leave', 'secondary']] as $action => [$label, $style])
                <form method="post" action="{{ route('attendance.quick') }}">@csrf<input type="hidden" name="employee_id" value="{{ $row->id }}"><input type="hidden" name="work_date" value="{{ $filters['date'] }}"><input type="hidden" name="action" value="{{ $action }}"><button class="button compact {{ $style }}">{{ $label }}</button></form>
                @endforeach
            @elseif(in_array($row->status, ['Present', 'Late']) && !$row->checked_out)
                @if(!$row->break_started)
                <form method="post" action="{{ route('attendance.quick') }}">@csrf<input type="hidden" name="employee_id" value="{{ $row->id }}"><input type="hidden" name="work_date" value="{{ $filters['date'] }}"><input type="hidden" name="action" value="break_start"><button class="button compact secondary">Start break</button></form>
                @elseif(!$row->break_ended)
                <form method="post" action="{{ route('attendance.quick') }}">@csrf<input type="hidden" name="employee_id" value="{{ $row->id }}"><input type="hidden" name="work_date" value="{{ $filters['date'] }}"><input type="hidden" name="action" value="break_end"><button class="button compact secondary">End break</button></form>
                @endif
                @if(!$row->permission_started)
                <form method="post" action="{{ route('attendance.quick') }}">@csrf<input type="hidden" name="employee_id" value="{{ $row->id }}"><input type="hidden" name="work_date" value="{{ $filters['date'] }}"><input type="hidden" name="action" value="permission_start"><button class="button compact secondary">Permission out</button></form>
                @elseif(!$row->permission_ended)
                <form method="post" action="{{ route('attendance.quick') }}">@csrf<input type="hidden" name="employee_id" value="{{ $row->id }}"><input type="hidden" name="work_date" value="{{ $filters['date'] }}"><input type="hidden" name="action" value="permission_end"><button class="button compact secondary">Permission return</button></form>
                @endif
                <form method="post" action="{{ route('attendance.quick') }}">@csrf<input type="hidden" name="employee_id" value="{{ $row->id }}"><input type="hidden" name="work_date" value="{{ $filters['date'] }}"><input type="hidden" name="action" value="punch_out"><button class="button compact primary">Punch out</button></form>
            @endif
        @endif
        <button type="button" class="button compact secondary" data-open="edit-{{ $row->id }}" aria-label="Edit attendance for {{ $row->name }}">Edit</button>
        </div>
        <dialog id="edit-{{ $row->id }}" aria-labelledby="edit-title-{{ $row->id }}">
            <h2 id="edit-title-{{ $row->id }}">{{ $row->name }}</h2><p class="muted">{{ $date->format('F j, Y') }}</p>
            <form method="post" action="{{ route('attendance') }}" class="form-stack attendance-form">
                @csrf
                <input type="hidden" name="employee_id" value="{{ $row->id }}"><input type="hidden" name="work_date" value="{{ $filters['date'] }}">
                <p class="shift-summary">{{ $row->shift_name ?? 'No shift assigned' }} @if($row->shift_starts_at)· {{ substr($row->shift_starts_at, 0, 5) }}–{{ substr($row->shift_ends_at, 0, 5) }} · {{ $row->grace_minutes }} min grace @endif</p>
                <label>Attendance type<select name="status"><option value="Present" @selected(in_array($row->status, ['Present', 'Late']) || !$row->status)>Punch in / Punch out</option><option value="On leave" @selected($row->status === 'On leave')>On leave</option></select></label>
                <div class="form-pair"><label>Punch-in<input type="time" name="checked_in" value="{{ substr($row->checked_in ?? '', 0, 5) }}"></label><label>Punch-out<input type="time" name="checked_out" value="{{ substr($row->checked_out ?? '', 0, 5) }}"></label></div>
                <div class="form-pair"><label>Break start<input type="time" name="break_started" value="{{ substr($row->break_started ?? '', 0, 5) }}"></label><label>Break end<input type="time" name="break_ended" value="{{ substr($row->break_ended ?? '', 0, 5) }}"></label></div>
                <div class="form-pair"><label>Permission start<input type="time" name="permission_started" value="{{ substr($row->permission_started ?? '', 0, 5) }}"></label><label>Permission end<input type="time" name="permission_ended" value="{{ substr($row->permission_ended ?? '', 0, 5) }}"></label></div>
                <label>Note <input name="note" maxlength="255" value="{{ $row->note }}"></label>
                <div class="actions"><button type="button" class="button secondary" data-close>Cancel</button><button class="button primary">Save attendance</button></div>
            </form>
        </dialog></td></tr>
        @empty
        <tr><td colspan="7" class="empty">No employees match this view.@if(auth()->user()->canAccess('employees')) <a class="text-link" href="{{ route('employees') }}">Open employee directory</a>@endif</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @include('pagination', ['items' => $rows])
</section>
@endif
@endsection
