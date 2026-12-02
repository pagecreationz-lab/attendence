<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'Overview') · Revampfy</title>
<link rel="stylesheet" href="{{ asset('revampfy.css') }}">
<script src="{{ asset('dashboard.js') }}" defer></script>
</head>
<body>
<div class="shell">
<aside class="sidebar">
    <a class="brand" href="{{ route('dashboard') }}">
        <img class="brand-logo" src="{{ asset('revampfy-logo.jpeg') }}" alt="Revampfy" width="934" height="159">
        <small>A Unit of PCGS</small>
    </a>
    <nav aria-label="Workspace">
        <p>WORKSPACE</p>
        @if(auth()->user()->canAccess('overview'))<a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])><span aria-hidden="true">▦</span> Overview</a>@endif
        @if(auth()->user()->canAccess('employees'))<a href="{{ route('employees') }}" @class(['active' => request()->routeIs('employees')])><span aria-hidden="true">♙</span> Employees</a>@endif
        @if(auth()->user()->canAccess('attendance'))<a href="{{ route('attendance') }}" @class(['active' => request()->routeIs('attendance')])><span aria-hidden="true">◷</span> Attendance</a>@endif
        @if(auth()->user()->canAccess('shifts'))<a href="{{ route('shifts') }}" @class(['active' => request()->routeIs('shifts')])><span aria-hidden="true">⌚</span> Shift & Timings</a>@endif
        @if(auth()->user()->canAccess('reports'))<a href="{{ route('reports') }}" @class(['active' => request()->routeIs('reports')])><span aria-hidden="true">▤</span> Reports</a>@endif
        @if(auth()->user()->role === 'super_admin')
        <a href="{{ route('users') }}" @class(['active' => request()->routeIs('users')])><span aria-hidden="true">♜</span> Manager accounts</a>
        <a href="{{ route('logs') }}" @class(['active' => request()->routeIs('logs')])><span aria-hidden="true">☷</span> Logs</a>
        @endif
    </nav>
    <div class="account"><span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><div><strong>{{ auth()->user()->role === 'super_admin' ? 'Super Admin' : auth()->user()->name }}</strong><small>{{ auth()->user()->role === 'super_admin' ? 'Full access' : 'Manager' }}</small></div><a class="icon" href="{{ route('account') }}" aria-label="Change password" title="Change password">⚿</a>
    <form method="post" action="/logout">@csrf<button class="icon" aria-label="Sign out" title="Sign out">↪</button></form></div>
</aside>
<main>
    <header class="topbar"><span>Workspace <span aria-hidden="true">/</span> <strong>@yield('title', 'Overview')</strong></span><span class="timezone">IST · Asia/Kolkata</span></header>
    <div class="content">
    @if(session('success'))<p class="notice" role="status">{{ session('success') }}</p>@endif
    @if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @yield('content')
    </div>
</main>
</div>
</body>
</html>
