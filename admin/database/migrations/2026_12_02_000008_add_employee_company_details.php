<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('company_name', 120)->nullable();
            $table->string('verification_id_type', 20)->nullable();
            $table->string('verification_id_last_four', 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['company_name', 'verification_id_type', 'verification_id_last_four']);
        });
    }
};
