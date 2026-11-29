<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pending_email', 255)->nullable();
            $table->timestamp('pending_email_expires_at')->nullable();
            $table->string('pending_email_nonce', 64)->nullable();
            $table->unsignedBigInteger('email_identity_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pending_email', 'pending_email_expires_at', 'pending_email_nonce', 'email_identity_version']);
        });
    }
};
