<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 100);
            $table->string('department', 80);
            $table->string('password');
            $table->date('joined_on');
        });

        Schema::create('attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained();
            $table->date('work_date');
            $table->enum('status', ['Present', 'Late', 'On leave']);
            $table->time('checked_in')->nullable();
            $table->time('checked_out')->nullable();
            $table->string('note', 255)->nullable();
            $table->unique(['employee_id', 'work_date']);
            $table->index('work_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance');
        Schema::dropIfExists('employees');
    }
};
