<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountController extends Controller
{
    public function show()
    {
        return view('account');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:10', 'confirmed', 'regex:/\A[^\x00]{1,72}\z/'],
        ]);
        DB::transaction(function () use ($request, $data) {
            $user = $request->user();
            $user->update(['password' => $data['password']]);
            ActivityLog::record('Own password changed', $user->username ?? $user->name);
        });
        $request->session()->regenerate();
        return back()->with('success', 'Your password was updated.');
    }
}
