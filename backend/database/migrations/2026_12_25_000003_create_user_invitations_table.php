<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            // Equals `email` while the invitation is open, NULL afterwards: the unique
            // index makes a second open invitation for one address impossible.
            $table->string('open_email')->nullable()->unique();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->char('token_hash', 64)->unique()->comment('SHA-256; the token itself is never stored');
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('expires_at');
            $table->dateTime('last_sent_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->foreignId('accepted_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_invitations');
    }
};
