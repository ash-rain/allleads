<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trend_analyses', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['business_id', 'created_at']);
        });

        Schema::table('geo_analyses', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['business_id', 'created_at']);
        });

        foreach (['trend_analyses', 'geo_analyses'] as $table) {
            DB::table($table)
                ->whereNull('business_id')
                ->orderBy('id')
                ->chunkById(100, function ($analyses) use ($table): void {
                    foreach ($analyses as $analysis) {
                        $businessIds = DB::table('business_user')
                            ->where('user_id', $analysis->user_id)
                            ->pluck('business_id');

                        if ($businessIds->count() === 1) {
                            DB::table($table)
                                ->where('id', $analysis->id)
                                ->update(['business_id' => $businessIds->first()]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::table('trend_analyses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('business_id');
        });

        Schema::table('geo_analyses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('business_id');
        });
    }
};
