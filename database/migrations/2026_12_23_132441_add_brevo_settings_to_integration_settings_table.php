<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('integration_settings', function (Blueprint $table) {
            $table->boolean('brevo_enabled')->default(true);
            $table->text('brevo_smtp_key')->nullable();
            $table->text('brevo_login_email')->nullable();
            $table->string('brevo_sender_name')->nullable();
            $table->string('brevo_sender_email')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('integration_settings', function (Blueprint $table) {
            $table->dropColumn([
                'brevo_enabled',
                'brevo_smtp_key',
                'brevo_login_email',
                'brevo_sender_name',
                'brevo_sender_email',
            ]);
        });
    }
};
