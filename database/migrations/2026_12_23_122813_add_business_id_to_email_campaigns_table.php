<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_campaigns', function (Blueprint $table) {
            $table->foreignId('business_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->cascadeOnDelete();
        });

        DB::table('email_campaigns')
            ->whereNull('business_id')
            ->orderBy('id')
            ->chunkById(100, function ($campaigns): void {
                foreach ($campaigns as $campaign) {
                    $businessIds = DB::table('business_user')
                        ->where('user_id', $campaign->created_by)
                        ->pluck('business_id');

                    if ($businessIds->count() === 1) {
                        DB::table('email_campaigns')
                            ->where('id', $campaign->id)
                            ->update(['business_id' => $businessIds->first()]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('email_campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('business_id');
        });
    }
};
