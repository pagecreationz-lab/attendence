@extends('layout')
@section('title', 'My password')
@section('content')
<div class="page-heading"><div><h1>Change password</h1><p class="muted">Update the password for {{ auth()->user()->role === 'super_admin' ? 'Super Admin' : auth()->user()->username }}.</p></div></div>
<section class="card account-card"><form method="post" action="{{ route('account.password') }}" class="form-stack">@csrf @method('PUT')<label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><label>New password<input type="password" name="password" minlength="10" maxlength="72" required autocomplete="new-password"></label><label>Confirm new password<input type="password" name="password_confirmation" minlength="10" maxlength="72" required autocomplete="new-password"></label><div class="actions"><button class="button primary">Update password</button></div></form></section>
@endsection
