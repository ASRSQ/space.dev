<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Project;
use App\Services\ProjectAccess;
use App\Models\AuditLog;
use App\Models\ProjectJoinRequest;
use Illuminate\Validation\ValidationException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            $project = Project::query()->lockForUpdate()->findOrFail($record->id);
            Gate::authorize('update', $project);
            $fields = ['name', 'slug', 'description', 'repository_url'];
            if (app(ProjectAccess::class)->platform(auth()->user())) {
                $fields[] = 'owner_user_id';
            }
            $visibility = $data['visibility'] ?? $project->visibility;
            if (! in_array($visibility, ['public', 'private'], true)) {
                throw ValidationException::withMessages(['visibility' => 'Visibilidade inválida.']);
            }
            if ($visibility !== $project->visibility) {
                $actor = auth()->user();
                $access = app(ProjectAccess::class);
                $projectAdmin = $project->memberships()->where('user_id', $actor->id)->where('status', 'active')->whereIn('role_in_project', ['owner', 'lead', 'tech_lead'])->exists();
                $organizationAdmin = $project->organization_id && $access->organizationAdmin($actor, $project->organization_id);
                abort_unless($actor->status === 'active' && ($actor->role?->slug === 'super-admin' || ($access->view($actor, $project) && ($project->owner_user_id === $actor->id || $projectAdmin || $organizationAdmin))), 403);
                $oldVisibility = $project->visibility;
                if ($visibility === 'private') {
                    ProjectJoinRequest::query()->where('project_id', $project->id)->where('status', 'pending')->lockForUpdate()->get()->each(function ($request): void {
                        $request->update(['status' => 'cancelled', 'pending_marker' => null, 'reviewed_at' => now(), 'review_notes' => 'Projeto tornou-se privado.']);
                        Notification::make()->title('Sua solicitação foi cancelada')->body('O projeto não está mais disponível.')->sendToDatabase($request->user);
                    });
                }
                AuditLog::create(['user_id' => $actor->id, 'project_id' => $project->id, 'action' => 'project.visibility_changed', 'resource_type' => 'projects', 'resource_id' => $project->id, 'old_values_json' => ['visibility' => $oldVisibility], 'new_values_json' => ['visibility' => $visibility]]);
                $fields[] = 'visibility';
            }
            $fields[] = 'public_description';
            $project->update(Arr::only($data, $fields));

            return $project;
        });
    }
}
