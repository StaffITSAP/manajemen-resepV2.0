<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_costings', function (Blueprint $table) {
            $table->string('jadi_sumber_snapshot', 48)->nullable()->after('jadi_per_resep');
            $table->text('deskripsi_resep_snapshot')->nullable()->after('jadi_sumber_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('job_costings', function (Blueprint $table) {
            $table->dropColumn(['jadi_sumber_snapshot', 'deskripsi_resep_snapshot']);
        });
    }
};
