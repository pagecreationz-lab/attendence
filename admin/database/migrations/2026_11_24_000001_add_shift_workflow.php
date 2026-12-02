<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedSmallInteger('grace_minutes')->default(15);
        });

        DB::table('shifts')->insert([
            'name' => 'General shift',
            'starts_at' => '09:00:00',
            'ends_at' => '18:00:00',
            'grace_minutes' => 15,
        ]);
        $defaultShift = DB::table('shifts')->value('id');

        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('shift_id')->nullable()->after('department')->constrained('shifts')->nullOnDelete();
        });
        DB::table('employees')->update(['shift_id' => $defaultShift]);

        Schema::table('attendance', function (Blueprint $table) {
            $table->time('break_started')->nullable()->after('checked_in');
            $table->time('break_ended')->nullable()->after('break_started');
            $table->time('permission_started')->nullable()->after('break_ended');
            $table->time('permission_ended')->nullable()->after('permission_started');
        });
    }

    public function down(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->dropColumn(['break_started', 'break_ended', 'permission_started', 'permission_ended']);
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shift_id');
        });
        Schema::dropIfExists('shifts');
    }
};
