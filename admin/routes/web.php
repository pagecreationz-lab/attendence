<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\ManagementController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::view('/login', 'login')->name('login');
    Route::post('/login', function (Request $request) {
        $data = $request->validate(['login' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'regex:/\A[^\x00]{1,72}\z/']]);
        if (!Auth::attempt(['username' => $data['login'], 'password' => $data['password']])) {
            return back()->withErrors(['login' => 'Check your username and password.'])->onlyInput('login');
        }
        $request->session()->regenerate();
        $user = Auth::user();
        $destinations = ['overview' => route('dashboard'), 'attendance' => route('attendance'), 'shifts' => route('shifts'),
            'reports' => route('reports'), 'employees' => route('employees')];
        $destination = collect($destinations)->first(fn ($url, $permission) => $user->canAccess($permission)) ?? route('login');
        return redirect()->intended($destination);
    })->middleware('throttle:8,1');
});

Route::middleware('auth')->controller(AttendanceController::class)->group(function () {
    Route::get('/', 'index')->name('dashboard');
    Route::get('/attendance', 'index')->name('attendance');
    Route::post('/attendance', 'save');
    Route::post('/attendance/quick', 'quickAction')->name('attendance.quick');
    Route::get('/reports/export', 'export')->name('export');
    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    });
});

Route::middleware('auth')->controller(ManagementController::class)->group(function () {
    Route::get('/employees', 'employees')->name('employees');
    Route::post('/employees', 'addEmployee');
    Route::post('/employees/import', 'importEmployees')->name('employees.import');
    Route::put('/employees/{employee}', 'updateEmployee')->whereNumber('employee');
    Route::delete('/employees/{employee}', 'deleteEmployee')->whereNumber('employee');
    Route::get('/shifts', 'shifts')->name('shifts');
    Route::post('/shifts', 'addShift')->name('shifts.add');
    Route::put('/shifts/{shift}', 'updateShift')->whereNumber('shift');
    Route::delete('/shifts/{shift}', 'deleteShift')->whereNumber('shift');
    Route::get('/users', 'users')->name('users');
    Route::get('/logs', 'logs')->name('logs');
    Route::post('/users', 'addManager');
    Route::put('/users/{user}', 'updateManager')->whereNumber('user');
    Route::put('/users/{user}/password', 'updateManagerPassword')->whereNumber('user');
    Route::delete('/users/{user}', 'deleteManager')->whereNumber('user');
    Route::get('/reports', 'reports')->name('reports');
    Route::get('/reports/download', 'exportReport')->name('reports.export');
});

Route::middleware('auth')->controller(AccountController::class)->group(function () {
    Route::get('/account', 'show')->name('account');
    Route::put('/account/password', 'updatePassword')->name('account.password');
});

