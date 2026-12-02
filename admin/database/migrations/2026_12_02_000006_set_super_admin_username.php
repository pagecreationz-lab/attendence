<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('users')->where('email', 'admin@example.com')->where('role', 'super_admin')->update(['username' => 'superadmin']);
    }

    public function down(): void
    {
        DB::table('users')->where('email', 'admin@example.com')->where('role', 'super_admin')->update(['username' => null]);
    }
};
