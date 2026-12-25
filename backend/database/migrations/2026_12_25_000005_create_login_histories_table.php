<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sign-in attempts. Pruned after metalindex.auth.login_history_months.
        Schema::create('login_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->comment('NULL: no account has this email')
                ->constrained('users')->cascadeOnDelete();
            $table->string('email');
            $table->boolean('successful');
            $table->string('failure_reason', 30)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->dateTime('created_at')->useCurrent()->index();

            $table->index(['user_id', 'created_at']);
            $table->index(['successful', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_histories');
    }
};
