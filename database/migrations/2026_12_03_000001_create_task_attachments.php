<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('task_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->restrictOnDelete();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('original_name', 255);
            $table->string('stored_name', 100);
            $table->string('disk', 50);
            $table->string('path', 512);
            $table->string('mime_type', 150);
            $table->string('extension', 10);
            $table->unsignedBigInteger('size_bytes');
            $table->text('description')->nullable();
            $table->string('category', 30)->default('other');
            $table->timestamps();
            $table->index(['task_id', 'created_at']);
            $table->index('uploaded_by_user_id');
        });
    }
    public function down(): void
    {
        throw new RuntimeException('Rollback bloqueado para preservar os metadados dos anexos.');
    }
};
