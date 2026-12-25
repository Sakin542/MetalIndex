<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tasks and planned sampling of a project.
        Schema::create('project_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('project_id');
            $table->string('kind', 20)->default('task')->comment('task | sampling');
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('open')->comment('open | done');
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->index(['organization_id', 'project_id', 'status']);
            $table->index(['organization_id', 'assigned_to', 'status']);
        });

        Schema::table('user_preferences', function (Blueprint $table) {
            $table->json('muted_notifications')->nullable()->comment('Kinds of App\\Services\\Research\\Notifier this person does not want');
        });
    }

    public function down(): void
    {
        Schema::table('user_preferences', fn (Blueprint $table) => $table->dropColumn('muted_notifications'));
        Schema::dropIfExists('project_tasks');
    }
};
