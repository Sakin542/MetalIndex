<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Immutable dataset history (append-only).
        Schema::create('dataset_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dataset_id')->constrained('datasets')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('file_path', 768)->unique()->comment('Never reused: each version keeps its own source file');
            $table->string('checksum', 128)->comment('SHA-256 (hex) of the file');
            $table->text('change_summary')->nullable();
            $table->unsignedInteger('record_count')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('created_at')->useCurrent();

            $table->unique(['dataset_id', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dataset_versions');
    }
};
