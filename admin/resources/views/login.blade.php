<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin sign in · Revampfy</title>
<link rel="stylesheet" href="{{ asset('revampfy.css') }}">
</head>
<body class="auth">
<main class="auth-card">
    <div class="brand">
        <img class="brand-logo" src="{{ asset('revampfy-logo.jpeg') }}" alt="Revampfy" width="934" height="159">
        <small>A Unit of PCGS</small>
    </div>
    <h1>Admin sign in</h1>
    <p class="muted">Manage your team’s attendance.</p>
    @if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
    <form method="post" action="/login" class="form-stack">
        @csrf
        <label>Username<input name="login" value="{{ old('login') }}" required autocomplete="username"></label>
        <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
        <button class="button primary">Sign in</button>
    </form>
</main>
</body>
</html>
