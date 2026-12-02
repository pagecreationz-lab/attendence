<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('attendance')->where('status', 'Absent')->update(['status' => 'On leave']);
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE attendance MODIFY status ENUM('Present','Late','On leave') NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE attendance MODIFY status ENUM('Present','Late','Absent','On leave') NOT NULL");
        }
    }
};
