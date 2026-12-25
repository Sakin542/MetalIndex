<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One visit of a platform administrator to an organization. Never deleted.
        Schema::create('support_accesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->dateTime('started_at');
            $table->dateTime('expires_at')->comment('Access ends here even if nobody ends it');
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'started_at']);
            $table->index(['user_id', 'ended_at', 'expires_at']);
            $table->index(['ended_at', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_accesses');
    }
};
