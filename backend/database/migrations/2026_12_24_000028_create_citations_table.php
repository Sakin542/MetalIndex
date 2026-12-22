<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bibliographic references.
        Schema::create('citations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained('projects')->restrictOnDelete();
            $table->foreignId('research_note_id')->nullable()->constrained('research_notes')->restrictOnDelete();
            $table->string('title', 500);
            $table->text('authors')->nullable();
            $table->unsignedSmallInteger('publication_year')->nullable();
            $table->string('journal')->nullable();
            $table->string('publisher')->nullable();
            $table->string('doi')->nullable()->comment('Stored lower case, without the https://doi.org/ prefix');
            $table->string('url', 2048)->nullable();
            $table->string('citation_style', 30)->nullable();
            $table->text('reference_text')->nullable()->comment('Original reference exactly as entered');
            $table->timestamps();

            // One citation per DOI and project.
            $table->unique(['project_id', 'doi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('citations');
    }
};
