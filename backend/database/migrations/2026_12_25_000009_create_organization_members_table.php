<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per person and organization, kept after they leave: past work stays
        // connected, and a person who comes back gets the same row again.
        Schema::create('organization_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete()
                ->comment('Main department');
            $table->string('role', 30)->comment('App\\Enums\\OrganizationRole');
            $table->string('status', 20)->default('active')->comment('App\\Enums\\MembershipStatus');
            $table->dateTime('joined_at');
            $table->dateTime('ended_at')->nullable()->comment('Left or removed');
            $table->timestamps();

            $table->unique(['organization_id', 'user_id']);
            $table->index(['user_id', 'status']);
            $table->index(['organization_id', 'status', 'role']);
            $table->index(['department_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_members');
    }
};
