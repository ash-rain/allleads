<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospecting_results', function (Blueprint $table): void {
            $table->dropUnique(['source', 'source_id']);
            $table->unique(['prospecting_session_id', 'source', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::table('prospecting_results', function (Blueprint $table): void {
            $table->dropUnique(['prospecting_session_id', 'source', 'source_id']);
            $table->unique(['source', 'source_id']);
        });
    }
};
