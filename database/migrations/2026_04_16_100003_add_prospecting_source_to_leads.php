<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('leads', function (Blueprint $table): void {
                $table->enum('source', ['csv', 'json', 'manual', 'prospecting'])
                    ->default('manual')
                    ->change();
            });

            return;
        }

        DB::statement('ALTER TABLE leads DROP CONSTRAINT IF EXISTS leads_source_check');
        DB::statement("ALTER TABLE leads ADD CONSTRAINT leads_source_check CHECK (source IN ('csv', 'json', 'manual', 'prospecting'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('leads', function (Blueprint $table): void {
                $table->enum('source', ['csv', 'json', 'manual'])
                    ->default('manual')
                    ->change();
            });

            return;
        }

        DB::statement('ALTER TABLE leads DROP CONSTRAINT IF EXISTS leads_source_check');
        DB::statement("ALTER TABLE leads ADD CONSTRAINT leads_source_check CHECK (source IN ('csv', 'json', 'manual'))");
    }
};
