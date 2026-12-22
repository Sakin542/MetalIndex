<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Research notebook entries.
        Schema::create('research_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->longText('content');
            $table->string('note_type', 30)->default('observation')->comment('App\\Enums\\ResearchNoteType');
            $table->boolean('is_private')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'note_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_notes');
    }
};
