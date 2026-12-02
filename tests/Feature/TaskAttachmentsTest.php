<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskAttachmentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Filament\Facades\Filament;
use Livewire\Livewire;
use App\Filament\Resources\Tasks\Pages\ViewTask;
use App\Filament\Resources\Tasks\RelationManagers\AttachmentsRelationManager;

class TaskAttachmentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('task_attachments');
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('slug'); $t->timestamp('created_at')->nullable(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->foreignId('role_id'); $t->string('name'); $t->string('email'); $t->string('password_hash'); $t->string('status'); $t->timestamps(); });
        Schema::create('projects', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('slug'); $t->foreignId('owner_user_id'); $t->foreignId('organization_id')->nullable(); $t->string('status'); $t->boolean('is_archived')->default(false); $t->timestamp('archived_at')->nullable(); $t->timestamps(); });
        Schema::create('organizations', function (Blueprint $t) { $t->id(); $t->string('name'); $t->timestamp('archived_at')->nullable(); $t->timestamps(); });
        Schema::create('organization_memberships', function (Blueprint $t) { $t->id(); $t->foreignId('organization_id'); $t->foreignId('user_id'); $t->string('role'); $t->string('status'); });
        Schema::create('project_memberships', function (Blueprint $t) { $t->id(); $t->foreignId('project_id'); $t->foreignId('user_id'); $t->string('role_in_project'); $t->string('status'); });
        Schema::create('tasks', function (Blueprint $t) { $t->id(); $t->foreignId('project_id'); $t->string('title'); $t->string('status')->default('todo'); $t->boolean('is_archived')->default(false); $t->timestamp('archived_at')->nullable(); $t->date('start_date')->nullable(); $t->date('due_date')->nullable(); $t->foreignId('reporter_user_id'); $t->foreignId('assigned_user_id')->nullable(); $t->timestamps(); });
        Schema::create('audit_logs', function (Blueprint $t) { $t->id(); $t->foreignId('user_id')->nullable(); $t->foreignId('project_id')->nullable(); $t->string('action'); $t->string('resource_type'); $t->unsignedBigInteger('resource_id'); $t->json('old_values_json')->nullable(); $t->json('new_values_json')->nullable(); });
        (require base_path('database/migrations/2026_12_03_000001_create_task_attachments.php'))->up();
    }

    private function user(string $role): User
    {
        $r = Role::firstOrCreate(['slug' => $role], ['name' => $role]);
        return User::create(['role_id' => $r->id, 'name' => $role, 'email' => uniqid().'@example.test', 'password_hash' => 'test-only', 'status' => 'active']);
    }

    private function scenario(): array
    {
        $admin = $this->user('super-admin');
        $member = $this->user('developer');
        $project = Project::create(['name' => 'P', 'slug' => uniqid(), 'owner_user_id' => $admin->id, 'status' => 'active']);
        DB::table('project_memberships')->insert(['project_id' => $project->id, 'user_id' => $member->id, 'role_in_project' => 'developer', 'status' => 'active']);
        $task = new Task(['title' => 'T', 'project_id' => $project->id]);
        $task->reporter_user_id = $admin->id; $task->save();
        return [$admin, $member, $project, $task];
    }

    public function test_upload_download_and_delete_are_private_and_audited(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($member);
        $service = app(TaskAttachmentService::class);
        $files = [UploadedFile::fake()->createWithContent('one.txt', 'hello'), UploadedFile::fake()->createWithContent('two.html', '<h1>hi</h1>')];
        $attachments = $service->upload($task, $files, 'test', 'evidence');
        $this->assertCount(2, $attachments);
        Storage::disk('task_attachments')->assertExists($attachments[0]->path);
        $this->get(route('task-attachments.download', $attachments[1]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'application/octet-stream');
        $other = $this->user('developer');
        $this->actingAs($other)->get(route('task-attachments.download', $attachments[0]))->assertForbidden();
        $this->actingAs($member);
        $path = $attachments[0]->path;
        $service->delete($attachments[0]);
        Storage::disk('task_attachments')->assertMissing($path);
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'task.attachment.uploaded')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'task.attachment.deleted')->count());
    }

    public function test_unapproved_extension_is_rejected_without_file_or_record(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($member);
        try { app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('run.exe', 'content')], null); $this->fail('Accepted executable'); }
        catch (ValidationException) { $this->assertSame(0, $task->attachments()->count()); }
    }

    public function test_total_limit_is_enforced(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($member);
        config(['task_attachments.max_total_mb' => 0]);
        $this->expectException(ValidationException::class);
        app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('one.txt', 'hello')], null);
    }

    public function test_viewer_can_download_but_cannot_upload_or_delete(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $viewer = $this->user('viewer');
        DB::table('project_memberships')->insert(['project_id' => $project->id, 'user_id' => $viewer->id, 'role_in_project' => 'viewer', 'status' => 'active']);
        $this->actingAs($member);
        $attachment = app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('file.txt', 'hello')], null)[0];
        $this->actingAs($viewer);
        $this->get(route('task-attachments.download', $attachment))->assertOk();
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('delete', $attachment));
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('create', [\App\Models\TaskAttachment::class, $task]));
    }

    public function test_attachment_table_is_accessible_on_task_view(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($member);
        app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('file.txt', 'hello')], null);
        Filament::setCurrentPanel('admin');
        Livewire::test(AttachmentsRelationManager::class, ['ownerRecord' => $task, 'pageClass' => ViewTask::class])->assertSee('file.txt');
    }

    public function test_attachment_upload_action_accepts_multiple_files(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($member);
        Filament::setCurrentPanel('admin');
        Livewire::test(AttachmentsRelationManager::class, ['ownerRecord' => $task, 'pageClass' => ViewTask::class])
            ->callAction(\Filament\Actions\Testing\TestAction::make('upload')->table(), ['files' => [UploadedFile::fake()->createWithContent('first.txt', 'hello'), UploadedFile::fake()->createWithContent('second.txt', 'world')], 'category' => 'other'])
            ->assertHasNoActionErrors();
        $this->assertSame(2, $task->attachments()->count());
    }

    public function test_foreign_user_cannot_upload_and_member_cannot_delete_anothers_attachment(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($admin);
        $attachment = app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('file.txt', 'hello')], null)[0];
        $this->actingAs($member);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('delete', $attachment));
        $outsider = $this->user('developer');
        $this->actingAs($outsider);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('x.txt', 'hello')], null);
    }

    public function test_invalid_content_and_batch_limit_are_rejected(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($member);
        foreach ([
            [UploadedFile::fake()->createWithContent('fake.png', 'not an image')],
            array_fill(0, 11, UploadedFile::fake()->createWithContent('file.txt', 'hello')),
        ] as $files) {
            try { app(TaskAttachmentService::class)->upload($task, $files, null); $this->fail('Upload inválido aceito'); }
            catch (ValidationException) { $this->assertSame(0, $task->attachments()->count()); }
        }
    }

    public function test_archived_task_preserves_attachments_and_rejects_new_uploads(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($member);
        $attachment = app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('file.txt', 'hello')], null)[0];
        $task->is_archived = true; $task->save();
        Storage::disk('task_attachments')->assertExists($attachment->path);
        $this->get(route('task-attachments.download', $attachment))->assertOk();
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('create', [\App\Models\TaskAttachment::class, $task]));
    }

    public function test_grouped_notification_is_sent_to_authorized_assignee(): void
    {
        Schema::create('notifications', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('type'); $t->morphs('notifiable'); $t->text('data'); $t->timestamp('read_at')->nullable(); $t->timestamps(); });
        [$admin, $member, $project, $task] = $this->scenario();
        $task->assigned_user_id = $member->id; $task->save();
        $this->actingAs($admin);
        app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('a.txt', 'alpha content'), UploadedFile::fake()->createWithContent('b.txt', 'beta content')], null, 'reference');
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $member->id)->count());
    }

    public function test_forged_project_membership_cannot_bypass_organization_isolation(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $orgId = DB::table('organizations')->insertGetId(['name' => 'Organização', 'created_at' => now(), 'updated_at' => now()]);
        $project->organization_id = $orgId; $project->save();
        $this->actingAs($admin);
        $attachment = app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('file.txt', 'hello')], null)[0];
        $this->actingAs($member)->get(route('task-attachments.download', $attachment))->assertForbidden();
    }

    public function test_failed_storage_leaves_no_attachment_or_audit_record(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($member);
        $disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturnFalse();
        $disk->shouldReceive('delete')->once()->andReturnTrue();
        Storage::shouldReceive('disk')->with('task_attachments')->andReturn($disk);
        try {
            app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('file.txt', 'hello')], null);
            $this->fail('Falha de armazenamento ignorada');
        } catch (\RuntimeException) {
            $this->assertSame(0, $task->attachments()->count());
            $this->assertSame(0, DB::table('audit_logs')->count());
        }
    }

    public function test_file_size_limit_and_anonymous_download(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($member);
        $attachment = app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('file.txt', 'hello')], null)[0];
        config(['task_attachments.max_file_mb' => 0]);
        try {
            app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('large.txt', 'too large')], null);
            $this->fail('Arquivo acima do limite aceito');
        } catch (ValidationException) {
            $this->assertSame(1, $task->attachments()->count());
        }
        auth()->logout();
        $this->get(route('task-attachments.download', $attachment))->assertRedirect();
    }

    public function test_pending_request_does_not_grant_access_to_project_attachments(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        Schema::create('project_join_requests', function (Blueprint $t) { $t->id(); $t->foreignId('project_id'); $t->foreignId('user_id'); $t->string('status'); });
        $outsider = $this->user('developer');
        DB::table('project_join_requests')->insert(['project_id' => $project->id, 'user_id' => $outsider->id, 'status' => 'pending']);
        $this->actingAs($member);
        $attachment = app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('file.txt', 'hello')], null)[0];
        $this->actingAs($outsider)->get(route('task-attachments.download', $attachment))->assertForbidden();
    }

    public function test_source_code_is_served_only_as_attachment(): void
    {
        [$admin, $member, $project, $task] = $this->scenario();
        $this->actingAs($member);
        $attachment = app(TaskAttachmentService::class)->upload($task, [UploadedFile::fake()->createWithContent('script.php', '<?php echo "hello";')], null, 'source')[0];
        $this->get(route('task-attachments.download', $attachment))->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Disposition', 'attachment; filename=script.php');
    }
}
