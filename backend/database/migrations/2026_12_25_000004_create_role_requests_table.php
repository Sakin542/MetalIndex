<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // Equals user_id while the request is open: one open request per user.
            $table->unsignedBigInteger('open_user_id')->nullable()->unique();
            $table->foreignId('current_role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->foreignId('requested_role_id')->constrained('roles')->restrictOnDelete();
            $table->string('reason', 1000);
            $table->string('status', 20)->default('pending')->index()->comment('App\\Enums\\RoleRequestStatus');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_requests');
    }
};
