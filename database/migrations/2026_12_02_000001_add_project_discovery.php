<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->enum('visibility', ['public', 'private'])->default('private')->index();
            $table->text('public_description')->nullable();
        });
        Schema::create('project_join_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects');
            $table->foreignId('user_id')->constrained('users');
            $table->text('message')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            // NULL for historical records permits multiple decisions in MySQL 5.7 and SQLite.
            $table->unsignedTinyInteger('pending_marker')->nullable()->default(1);
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'user_id', 'pending_marker'], 'join_request_one_pending');
            $table->index(['project_id', 'status']);
            $table->index(['user_id', 'status']);
        });
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->string('notifiable_type', 150);
                $table->unsignedBigInteger('notifiable_id');
                $table->index(['notifiable_type', 'notifiable_id']);
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Do not destroy notification or request history on rollback.
        throw new RuntimeException('Rollback automático bloqueado para preservar o histórico de solicitações e notificações.');
    }
};
