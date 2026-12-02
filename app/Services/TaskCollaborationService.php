<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskAssignmentHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TaskCollaborationService
{
    public const FIELDS = ['participant_ids', 'reviewer_ids', 'approver_id'];

    public function ready(): bool
    {
        return Schema::hasTable('task_collaborators') && Schema::hasTable('task_assignment_histories');
    }

    public function state(Task $task): array
    {
        if (! $this->ready()) {
            return ['assigned_user_id' => $task->assigned_user_id, 'participant_ids' => [], 'reviewer_ids' => [], 'approver_id' => null];
        }
        $rows = DB::table('task_collaborators')->where('task_id', $task->id)->orderBy('user_id')->get();

        return [
            'assigned_user_id' => $task->assigned_user_id === null ? null : (int) $task->assigned_user_id,
            'participant_ids' => $rows->where('role', 'participant')->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
            'reviewer_ids' => $rows->where('role', 'reviewer')->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
            'approver_id' => ($id = $rows->firstWhere('role', 'approver')?->user_id) ? (int) $id : null,
        ];
    }

    public function options(?int $projectId, string $role): array
    {
        $project = $projectId ? Project::find($projectId) : null;
        if (! $project || ! auth()->user() || ! app(ProjectAccess::class)->view(auth()->user(), $project)) {
            return [];
        }

        return User::query()->where('status', 'active')
            ->whereHas('projectMemberships', fn ($q) => $q->where('project_id', $projectId)->where('status', 'active'))
            ->orderBy('name')->get()->filter(fn (User $user) => $this->eligible($user, $project, $role))
            ->mapWithKeys(fn (User $user) => [$user->id => $user->name.' (#'.$user->id.')'])->all();
    }

    public function eligible(User $user, Project $project, string $role): bool
    {
        $access = app(ProjectAccess::class);
        if (! $access->view($user, $project) || $project->isArchived() || $user->role?->slug === 'viewer'
            || ($project->organization_id && ! $access->organizationMember($user, $project->organization_id))) {
            return false;
        }
        $roles = $role === 'participant' ? TaskAssignmentService::ASSIGNABLE_ROLES
            : ['owner', 'lead', 'tech_lead', 'reviewer'];

        return $project->memberships()->where('user_id', $user->id)->where('status', 'active')->whereIn('role_in_project', $roles)->exists();
    }

    public function editingOptions(?int $projectId, string $role, ?Task $task): array
    {
        $options = $this->options($projectId, $role);
        if (! $task || ! auth()->user() || ! app(ProjectAccess::class)->view(auth()->user(), $task->project)) {
            return $options;
        }
        $state = $this->state($task);
        $ids = match ($role) {
            'participant' => $state['participant_ids'], 'reviewer' => $state['reviewer_ids'],
            default => array_filter([$state['approver_id']]),
        };
        foreach (User::whereIn('id', $ids)->get() as $user) {
            $options[$user->id] ??= $user->name.' (#'.$user->id.') — vínculo anterior';
        }

        return $options;
    }

    // Called inside the creation/edit transaction; lock the task before reading its snapshot.
    public function sync(Task $task, array $input, array $before): void
    {
        DB::transaction(function () use ($task, $input, $before): void {
            Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            Project::query()->whereKey($task->project_id)->lockForUpdate()->firstOrFail();
            $this->syncValidated($task, $input, $before);
        });
    }

    private function syncValidated(Task $task, array $input, array $before): void
    {
        $provided = array_intersect_key($input, array_flip(self::FIELDS));
        if (! $this->ready()) {
            if (array_filter($provided)) {
                throw ValidationException::withMessages(['data.participant_ids' => 'Aplique a migration de colaboração antes de configurar membros.']);
            }

            return;
        }
        $data = Validator::make($provided, [
            'participant_ids' => ['sometimes', 'array', 'max:200'],
            'participant_ids.*' => ['integer', 'distinct'],
            'reviewer_ids' => ['sometimes', 'array', 'max:200'],
            'reviewer_ids.*' => ['integer', 'distinct'],
            'approver_id' => ['sometimes', 'nullable', 'integer'],
        ])->validate();
        $after = $before;
        $after['assigned_user_id'] = $task->assigned_user_id === null ? null : (int) $task->assigned_user_id;
        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $after[$field] = $field === 'approver_id' ? (filled($data[$field]) ? (int) $data[$field] : null)
                : array_map('intval', $data[$field]);
            if (is_array($after[$field])) {
                sort($after[$field]);
            }
            if ($after[$field] === $before[$field]) {
                continue;
            }
            Gate::authorize('assign', $task);
            $role = match ($field) {
                'participant_ids' => 'participant', 'reviewer_ids' => 'reviewer', default => 'approver'
            };
            $ids = $field === 'approver_id' ? array_filter([$after[$field]]) : $after[$field];
            $oldIds = $field === 'approver_id' ? array_filter([$before[$field]]) : $before[$field];
            foreach (array_diff($ids, $oldIds) as $id) {
                $user = User::query()->lockForUpdate()->find($id);
                if (! $user || ! $this->eligible($user, $task->project, $role)) {
                    throw ValidationException::withMessages(['data.'.$field => 'Escolha membros ativos do projeto com papel autorizado para esta função.']);
                }
            }
            // Replacement affects only this task/role; the before/after history is append-only.
            DB::table('task_collaborators')->where('task_id', $task->id)->where('role', $role)->delete();
            foreach ($ids as $id) {
                DB::table('task_collaborators')->insert(['task_id' => $task->id, 'user_id' => $id, 'role' => $role]);
            }
        }
        if ($before !== $after) {
            TaskAssignmentHistory::create([
                'task_id' => $task->id, 'changed_by_user_id' => auth()->id(),
                'old_values' => $before, 'new_values' => $after,
            ]);
        }
    }

    public function canTransition(User $user, Task $task, string $status): bool
    {
        if (! in_array($status, TaskLifecycleService::OPERATIONAL_STATUSES, true)) {
            return false;
        }
        $access = app(ProjectAccess::class);
        if (! $access->view($user, $task->project) || $task->isArchived() || $task->project->isArchived()) {
            return false;
        }
        $state = $this->state($task);
        $reviewer = in_array($user->id, $state['reviewer_ids'], true) && $this->eligible($user, $task->project, 'reviewer');
        $approver = $user->id === $state['approver_id'] && $this->eligible($user, $task->project, 'approver');
        if ($status === 'done' && ($state['approver_id'] || $state['reviewer_ids'])) {
            return $task->status === 'review' && ($state['approver_id'] ? $approver : $reviewer);
        }
        if ($task->status === 'review' && $status === 'in_progress' && ($reviewer || $approver)) {
            return true;
        }

        return Gate::forUser($user)->allows('update', $task);
    }
}
