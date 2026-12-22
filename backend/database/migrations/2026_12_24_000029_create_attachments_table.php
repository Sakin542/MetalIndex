<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // File metadata; files live on Laravel Storage.
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->restrictOnDelete();
            $table->string('file_name')->comment('Stored name on the disk');
            $table->string('original_name');
            $table->string('file_path', 768)->unique()->comment('Path on the Laravel Storage disk; contents are never stored in MySQL');
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('file_size')->comment('Bytes');
            $table->string('file_category', 20)->comment('App\\Enums\\AttachmentCategory');
            $table->nullableMorphs('attachable');
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
