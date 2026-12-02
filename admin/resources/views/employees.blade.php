@extends('layout')
@section('title', 'Employees')
@section('content')
<div class="page-heading"><div><h1>Employee directory</h1><p class="muted">Create, import, modify and remove employee accounts.</p></div><div class="heading-actions"><button class="button secondary" data-open="import-employees">↑ Import CSV</button><button class="button primary" data-open="new-employee">+ Add employee</button></div></div>
<dialog id="import-employees" aria-labelledby="import-title"><h2 id="import-title">Bulk import employees</h2><p class="muted">CSV columns: code, name, department, shift, joined_on</p><form method="post" action="{{ route('employees.import') }}" enctype="multipart/form-data" class="form-stack">@csrf<label>CSV file<input type="file" name="file" accept=".csv,text/csv" required></label><div class="actions"><button type="button" class="button secondary" data-close>Cancel</button><button class="button primary">Import employees</button></div></form></dialog>
<dialog id="new-employee" aria-labelledby="new-title" @if(old('code')) data-reopen @endif>
<h2 id="new-title">Add employee</h2>
<form method="post" action="{{ route('employees') }}" class="form-stack">
    @csrf
    <label>Full name<input name="name" value="{{ old('name') }}" maxlength="100" required></label>
    <label>Employee code<input name="code" value="{{ old('code') }}" placeholder="EMP-001" maxlength="24" required></label>
    <label>Department<input name="department" value="{{ old('department') }}" maxlength="80" required></label>
    <label>Shift<select name="shift_id" required>@foreach($shifts as $shift)<option value="{{ $shift->id }}">{{ $shift->name }} · {{ substr($shift->starts_at, 0, 5) }}–{{ substr($shift->ends_at, 0, 5) }}</option>@endforeach</select></label>
    <label>Start date<input name="joined_on" type="date" value="{{ old('joined_on', now('Asia/Kolkata')->toDateString()) }}" min="2000-01-01" required></label>
    @include('employee-company-fields', ['companyName' => old('company_name'), 'verificationType' => old('verification_id_type'), 'verificationLastFour' => ''])
    <div class="actions"><button type="button" class="button secondary" data-close>Cancel</button><button class="button primary">Add employee</button></div>
</form>
</dialog>
<section class="card records">
<div class="section-heading"><div><h2>All employees</h2><p class="muted">{{ $employees->total() }} {{ Str::plural('employee', $employees->total()) }}</p></div></div>
<div class="table-wrap"><table><thead><tr><th>Employee</th><th>Department</th><th>Company</th><th>Shift</th><th>Start date</th><th>Access</th></tr></thead>
<tbody>
@forelse($employees as $employee)
<tr><td><div class="person"><span class="avatar">{{ mb_strtoupper(mb_substr($employee->name, 0, 1)) }}</span><span><strong>{{ $employee->name }}</strong><small>{{ $employee->code }}</small></span></div></td><td>{{ $employee->department }}</td><td>{{ $employee->company_name ?? '—' }}</td><td><form method="post" action="/employees/{{ $employee->id }}/shift" class="inline-form">@csrf<select name="shift_id" aria-label="Shift for {{ $employee->name }}" onchange="this.form.submit()">@foreach($shifts as $shift)<option value="{{ $shift->id }}" @selected($employee->shift_id == $shift->id)>{{ $shift->name }}</option>@endforeach</select></form></td><td>{{ $employee->joined_on }}</td>
<td><div class="quick-actions"><button class="button compact secondary" data-open="edit-employee-{{ $employee->id }}">Edit</button><form method="post" action="/employees/{{ $employee->id }}" data-confirm="Delete {{ $employee->name }} and all attendance history?">@csrf @method('DELETE')<button class="button compact danger">Delete</button></form></div>
<dialog id="edit-employee-{{ $employee->id }}" aria-label="Edit {{ $employee->name }}">
    <h2>Edit employee</h2>
    <form method="post" action="/employees/{{ $employee->id }}" class="form-stack">
        @csrf @method('PUT')
        <label>Full name<input name="name" value="{{ $employee->name }}" maxlength="100" required></label>
        <label>Employee code<input name="code" value="{{ $employee->code }}" maxlength="24" required></label>
        <label>Department<input name="department" value="{{ $employee->department }}" maxlength="80" required></label>
        <label>Shift<select name="shift_id" required>@foreach($shifts as $shift)<option value="{{ $shift->id }}" @selected($employee->shift_id == $shift->id)>{{ $shift->name }}</option>@endforeach</select></label>
        <label>Start date<input type="date" name="joined_on" value="{{ $employee->joined_on }}" required></label>
        @include('employee-company-fields', ['companyName' => $employee->company_name, 'verificationType' => $employee->verification_id_type, 'verificationLastFour' => $employee->verification_id_last_four])
        <div class="actions"><button type="button" class="button secondary" data-close>Cancel</button><button class="button primary">Save changes</button></div>
    </form>
</dialog>
</td></tr>
@empty
<tr><td colspan="6" class="empty">Add an employee to start recording attendance.</td></tr>
@endforelse
</tbody></table></div>
@include('pagination', ['items' => $employees])
</section>
@endsection
