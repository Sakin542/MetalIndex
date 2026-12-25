<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('research_focus')->nullable();
            $table->string('status', 20)->default('active')->comment('App\\Enums\\ActiveStatus');
            $table->timestamps();

            $table->index(['organization_id', 'status', 'name']);
            $table->index(['department_id', 'status']);
        });

        // Points at the membership, not the user: only members of an organization can be in its teams.
        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->restrictOnDelete();
            $table->foreignId('organization_member_id')->constrained('organization_members')->restrictOnDelete();
            $table->string('role', 20)->default('member')->comment('App\\Enums\\TeamRole');
            $table->timestamps();

            $table->unique(['team_id', 'organization_member_id']);
            $table->index(['team_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_members');
        Schema::dropIfExists('teams');
    }
};
