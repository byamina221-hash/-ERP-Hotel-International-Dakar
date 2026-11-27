<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->boolean('light_housekeeping_consent')->default(false);
        });

        Schema::table('housekeeping_tasks', function (Blueprint $table): void {
            $table->string('task_type', 24)->default('remise_en_etat');
        });
    }

    public function down(): void
    {
        Schema::table('housekeeping_tasks', function (Blueprint $table): void {
            $table->dropColumn('task_type');
        });

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropColumn('light_housekeeping_consent');
        });
    }
};
