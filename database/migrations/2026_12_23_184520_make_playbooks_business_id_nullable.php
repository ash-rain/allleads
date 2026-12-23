<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('playbooks', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('playbooks')->whereNull('business_id')->delete();

        Schema::table('playbooks', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable(false)->change();
        });
    }
};
