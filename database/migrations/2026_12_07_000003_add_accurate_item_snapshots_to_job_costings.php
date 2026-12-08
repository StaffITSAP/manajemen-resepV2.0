<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_costings', function (Blueprint $table) {
            $table->string('barang_hasil_kode_snapshot')->nullable()->after('barang_hasil_snapshot');
        });

        Schema::table('job_costing_items', function (Blueprint $table) {
            $table->string('kode_barang_snapshot')->nullable()->after('nama_bahan_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('job_costing_items', function (Blueprint $table) {
            $table->dropColumn('kode_barang_snapshot');
        });

        Schema::table('job_costings', function (Blueprint $table) {
            $table->dropColumn('barang_hasil_kode_snapshot');
        });
    }
};
