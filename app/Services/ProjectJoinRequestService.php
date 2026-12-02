<?php

namespace App\Services;

use App\Enums\ProjectVisibility;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectJoinRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Filament\Notifications\Notification;

class ProjectJoinRequestService
{
    public function request(User $actor, int $projectId, ?string $message): ProjectJoinRequest
    {
        abort_unless(auth()->id() === $actor->id && $actor->status === 'active', 403);
        if (mb_strlen($message ?? '') > 2000) {
            throw ValidationException::withMessages(['message' => 'A mensagem deve ter no máximo 2000 caracteres.']);
        }
        $key = 'project-join-request:'.$actor->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['message' => 'Muitas solicitações. Tente novamente mais tarde.']);
        }
        RateLimiter::hit($key, 3600);

        return DB::transaction(function () use ($actor, $projectId, $message): ProjectJoinRequest {
            $project = Project::query()->where('visibility', ProjectVisibility::Public->value)->lockForUpdate()->findOrFail($projectId);
            $this->ensureAvailable($project);
            if (app(ProjectAccess::class)->view($actor, $project) || $project->memberships()->where('user_id', $actor->id)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['message' => 'Você já participa deste projeto.']);
            }
            if (ProjectJoinRequest::query()->where('project_id', $projectId)->where('user_id', $actor->id)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['message' => 'Você já possui uma solicitação pendente.']);
            }
            $request = ProjectJoinRequest::create(['project_id' => $projectId, 'user_id' => $actor->id, 'message' => $message, 'status' => 'pending', 'pending_marker' => 1]);
            $this->audit($actor, $request, 'project_join_request.created');
            $this->notifyManagers($project, 'Nova solicitação de participação');
            return $request;
        });
    }

    public function cancel(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $request = ProjectJoinRequest::query()->lockForUpdate()->findOrFail($id);
            abort_unless(auth()->id() === $actor->id && $actor->status === 'active' && $request->user_id === $actor->id, 403);
            $this->ensurePending($request);
            $request->update(['status' => 'cancelled', 'pending_marker' => null, 'reviewed_at' => now()]);
            $this->audit($actor, $request, 'project_join_request.cancelled');
            $this->notifyManagers($request->project, 'Solicitação de participação cancelada');
        });
    }

    public function decide(User $actor, int $id, bool $approve, ?string $role, ?string $notes): void
    {
        DB::transaction(function () use ($actor, $id, $approve, $role, $notes): void {
            $request = ProjectJoinRequest::query()->findOrFail($id);
            $project = Project::query()->lockForUpdate()->findOrFail($request->project_id);
            $request = ProjectJoinRequest::query()->lockForUpdate()->findOrFail($id);
            abort_unless(auth()->id() === $actor->id && $actor->status === 'active' && $actor->id !== $request->user_id, 403);
            Gate::forUser($actor)->authorize('manageMembers', $project);
            $this->ensurePending($request);
            $this->ensureAvailable($project);
            if ($approve) {
                if (! array_key_exists((string) $role, ProjectAccess::ROLES)) {
                    throw ValidationException::withMessages(['role' => 'Escolha um papel válido.']);
                }
                $user = User::query()->lockForUpdate()->findOrFail($request->user_id);
                if ($user->status !== 'active' || ($project->organization_id && ! app(ProjectAccess::class)->organizationMember($user, $project->organization_id))) {
                    throw ValidationException::withMessages(['role' => 'O solicitante deve estar ativo e pertencer à organização do projeto.']);
                }
                if ($project->memberships()->where('user_id', $user->id)->where('status', 'active')->exists()) {
                    throw ValidationException::withMessages(['role' => 'O solicitante já possui participação ativa.']);
                }
                // The existing membership service applies its own authorization and organization checks.
                app(ProjectMembershipService::class)->grant($project->id, $user->id, $role);
            }
            $request->update(['status' => $approve ? 'approved' : 'rejected', 'pending_marker' => null, 'reviewed_by_user_id' => $actor->id, 'reviewed_at' => now(), 'review_notes' => $notes]);
            $this->audit($actor, $request, $approve ? 'project_join_request.approved' : 'project_join_request.rejected');
            Notification::make()->title($approve ? 'Sua solicitação foi aprovada' : 'Sua solicitação foi recusada')->body($project->name)->sendToDatabase($request->user);
        });
    }

    private function ensureAvailable(Project $project): void
    {
        if ($project->visibility !== ProjectVisibility::Public->value || $project->status !== 'active' || $project->isArchived() || ($project->organization_id && ! $project->organization()->whereNull('archived_at')->exists())) {
            throw ValidationException::withMessages(['message' => 'Projeto indisponível para solicitações.']);
        }
    }

    private function ensurePending(ProjectJoinRequest $request): void
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['message' => 'Esta solicitação não está pendente.']);
        }
    }

    private function audit(User $actor, ProjectJoinRequest $request, string $action): void
    {
        AuditLog::create(['user_id' => $actor->id, 'project_id' => $request->project_id, 'action' => $action, 'resource_type' => 'project_join_requests', 'resource_id' => $request->id, 'new_values_json' => ['status' => $request->status]]);
    }

    private function notifyManagers(Project $project, string $title): void
    {
        User::query()->where('status', 'active')->chunkById(100, function ($users) use ($project, $title): void {
            foreach ($users as $user) {
                if (Gate::forUser($user)->allows('manageMembers', $project)) {
                    Notification::make()->title($title)->body($project->name)->sendToDatabase($user);
                }
            }
        });
    }
}
