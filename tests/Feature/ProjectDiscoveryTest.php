<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Services\ProjectAccess;
use App\Services\ProjectJoinRequestService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\TestCase;
use Livewire\Livewire;
use Filament\Facades\Filament;
use App\Filament\Pages\ExploreProjects;

class ProjectDiscoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('slug'); $t->timestamp('created_at')->nullable(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->foreignId('role_id'); $t->string('name'); $t->string('email'); $t->string('password_hash'); $t->string('status'); $t->timestamps(); });
        Schema::create('projects', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('slug'); $t->foreignId('owner_user_id'); $t->foreignId('organization_id')->nullable(); $t->string('status'); $t->boolean('is_archived')->default(false); $t->timestamp('archived_at')->nullable(); $t->timestamps(); });
        Schema::create('organizations', function (Blueprint $t) { $t->id(); $t->string('name'); $t->timestamp('archived_at')->nullable(); $t->timestamps(); });
        Schema::create('organization_memberships', function (Blueprint $t) { $t->id(); $t->foreignId('organization_id'); $t->foreignId('user_id'); $t->string('role'); $t->string('status'); });
        Schema::create('project_memberships', function (Blueprint $t) { $t->id(); $t->foreignId('project_id'); $t->foreignId('user_id'); $t->string('role_in_project'); $t->string('status'); $t->foreignId('granted_by_user_id'); $t->timestamp('granted_at')->nullable(); $t->foreignId('revoked_by_user_id')->nullable(); $t->timestamp('revoked_at')->nullable(); });
        Schema::create('audit_logs', function (Blueprint $t) { $t->id(); $t->foreignId('user_id')->nullable(); $t->foreignId('project_id')->nullable(); $t->string('action'); $t->string('resource_type'); $t->unsignedBigInteger('resource_id'); $t->json('old_values_json')->nullable(); $t->json('new_values_json')->nullable(); });
        (require base_path('database/migrations/2026_12_02_000001_add_project_discovery.php'))->up();
    }

    private function user(string $role): User
    {
        $r = Role::firstOrCreate(['slug' => $role], ['name' => $role]);
        return User::create(['role_id' => $r->id, 'name' => $role, 'email' => uniqid().'@example.test', 'password_hash' => 'test-only', 'status' => 'active']);
    }

    public function test_request_approval_keeps_global_role_and_requires_project_permission(): void
    {
        $admin = $this->user('super-admin');
        $member = $this->user('developer');
        $project = Project::create(['name' => 'Public', 'slug' => 'public', 'owner_user_id' => $admin->id, 'status' => 'active', 'visibility' => 'public']);
        $service = app(ProjectJoinRequestService::class);
        $this->actingAs($member);
        $this->assertFalse(app(ProjectAccess::class)->view($member, $project));
        $request = $service->request($member, $project->id, 'Olá');
        try { $service->request($member, $project->id, null); $this->fail('duplicate accepted'); } catch (ValidationException) {}
        $this->actingAs($admin);
        $service->decide($admin, $request->id, true, 'developer', null);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame('developer', $member->fresh()->role->slug);
        $this->assertTrue(app(ProjectAccess::class)->view($member, $project));
        $this->assertSame(1, $project->memberships()->where('status', 'active')->count());
        try { $service->decide($admin, $request->id, true, 'developer', null); $this->fail('Repeated approval accepted'); } catch (ValidationException) {}
        $this->assertSame(1, $project->memberships()->where('status', 'active')->count());
    }

    public function test_private_projects_reject_requests(): void
    {
        $admin = $this->user('super-admin');
        $member = $this->user('developer');
        $project = Project::create(['name' => 'Private', 'slug' => 'private', 'owner_user_id' => $admin->id, 'status' => 'active']);
        $this->actingAs($member);
        $this->expectException(ModelNotFoundException::class);
        app(ProjectJoinRequestService::class)->request($member, $project->id, null);
    }

    public function test_catalog_shows_only_public_presentation_and_does_not_grant_project_access(): void
    {
        $admin = $this->user('super-admin');
        $member = $this->user('developer');
        $public = Project::create(['name' => 'Catálogo público', 'slug' => 'public', 'owner_user_id' => $admin->id, 'status' => 'active', 'visibility' => 'public', 'public_description' => 'Apresentação segura']);
        Project::create(['name' => 'Nome privado secreto', 'slug' => 'private', 'owner_user_id' => $admin->id, 'status' => 'active']);
        $this->actingAs($member);
        Filament::setCurrentPanel('admin');
        Livewire::test(ExploreProjects::class)->assertSee('Catálogo público')->assertSee('Apresentação segura')->assertDontSee('Nome privado secreto');
        $this->assertFalse(app(ProjectAccess::class)->view($member, $public));
        $this->assertSame(0, Project::query()->visibleTo($member)->count());
    }

    public function test_applicant_cannot_approve_and_can_cancel_then_apply_again(): void
    {
        $admin = $this->user('super-admin');
        $member = $this->user('developer');
        $project = Project::create(['name' => 'Public', 'slug' => 'public', 'owner_user_id' => $admin->id, 'status' => 'active', 'visibility' => 'public']);
        $this->actingAs($member);
        $service = app(ProjectJoinRequestService::class);
        $first = $service->request($member, $project->id, null);
        try {
            $service->decide($member, $first->id, true, 'developer', null);
            $this->fail('Self approval accepted');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $service->cancel($member, $first->id);
        $this->assertSame('cancelled', $first->fresh()->status);
        $second = $service->request($member, $project->id, null);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame('pending', $second->status);
    }

    public function test_paused_projects_cannot_receive_requests(): void
    {
        $admin = $this->user('super-admin');
        $member = $this->user('developer');
        $project = Project::create(['name' => 'Paused', 'slug' => 'paused', 'owner_user_id' => $admin->id, 'status' => 'paused', 'visibility' => 'public']);
        $this->actingAs($member);
        $this->expectException(ValidationException::class);
        app(ProjectJoinRequestService::class)->request($member, $project->id, null);
    }

    public function test_unprivileged_user_cannot_approve_another_users_request(): void
    {
        $admin = $this->user('super-admin');
        $member = $this->user('developer');
        $other = $this->user('developer');
        $project = Project::create(['name' => 'Public', 'slug' => 'public', 'owner_user_id' => $admin->id, 'status' => 'active', 'visibility' => 'public']);
        $service = app(ProjectJoinRequestService::class);
        $this->actingAs($member);
        $request = $service->request($member, $project->id, null);
        $this->actingAs($other);
        $this->expectException(AuthorizationException::class);
        $service->decide($other, $request->id, true, 'developer', null);
    }

    public function test_approval_requires_organization_membership_and_a_valid_role(): void
    {
        $admin = $this->user('super-admin');
        $member = $this->user('developer');
        $organization = \App\Models\Organization::create(['name' => 'Organização']);
        $project = Project::create(['name' => 'Public', 'slug' => 'public', 'owner_user_id' => $admin->id, 'organization_id' => $organization->id, 'status' => 'active', 'visibility' => 'public']);
        $service = app(ProjectJoinRequestService::class);
        $this->actingAs($member);
        $request = $service->request($member, $project->id, null);
        $this->actingAs($admin);
        foreach (['invalid-role', 'developer'] as $role) {
            try { $service->decide($admin, $request->id, true, $role, null); $this->fail('Approval accepted'); } catch (ValidationException) {}
            $this->assertSame('pending', $request->fresh()->status);
            $this->assertSame(0, $project->memberships()->count());
        }
    }
}
