<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TaskCollaborationMigrationTest extends TestCase
{
    public function test_incremental_migration_preserves_existing_task_and_user_data(): void
    {
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assigned_user_id')->constrained('users');
            $table->foreignId('reporter_user_id')->constrained('users');
            $table->string('title');
            $table->string('status');
        });
        $userId = DB::table('users')->insertGetId(['name' => 'Pessoa fictícia']);
        DB::table('tasks')->insert([
            'assigned_user_id' => $userId, 'reporter_user_id' => $userId,
            'title' => 'Tarefa anterior à migration', 'status' => 'review',
        ]);
        $users = DB::table('users')->get()->toJson();
        $tasks = DB::table('tasks')->get()->toJson();
        $migration = require database_path('migrations/2026_11_01_000001_add_task_collaboration.php');
        $migration->up();
        $this->assertSame($users, DB::table('users')->get()->toJson());
        $this->assertSame($tasks, DB::table('tasks')->get()->toJson());
        $this->assertSame(0, DB::table('task_collaborators')->count());
        $this->assertSame(0, DB::table('task_assignment_histories')->count());
        try {
            $migration->down();
            $this->fail('Destructive rollback accepted');
        } catch (\RuntimeException) {
            $this->assertTrue(Schema::hasTable('task_assignment_histories'));
        }
    }
}
