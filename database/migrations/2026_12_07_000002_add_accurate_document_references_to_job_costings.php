<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_costings', function (Blueprint $table) {
            $table->string('accurate_job_order_number')->nullable()->after('warehouse_name_snapshot');
            $table->unsignedBigInteger('accurate_job_order_id')->nullable()->after('accurate_job_order_number');
            $table->string('accurate_rollover_number')->nullable()->after('accurate_job_order_id');
            $table->unsignedBigInteger('accurate_rollover_id')->nullable()->after('accurate_rollover_number');
        });
    }

    public function down(): void
    {
        Schema::table('job_costings', function (Blueprint $table) {
            $table->dropColumn([
                'accurate_job_order_number',
                'accurate_job_order_id',
                'accurate_rollover_number',
                'accurate_rollover_id',
            ]);
        });
    }
};
