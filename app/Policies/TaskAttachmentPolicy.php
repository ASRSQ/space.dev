<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use App\Services\ProjectAccess;
use Illuminate\Support\Facades\Gate;

class TaskAttachmentPolicy
{
    public function viewAny(User $user, Task $task): bool { return Gate::forUser($user)->allows('view', $task); }
    public function view(User $user, TaskAttachment $attachment): bool { return $this->viewAny($user, $attachment->task); }
    public function create(User $user, Task $task): bool
    {
        return ! $task->isArchived() && Gate::forUser($user)->allows('view', $task)
            && app(ProjectAccess::class)->contribute($user, $task->project, 'content');
    }
    public function update(User $user, TaskAttachment $attachment): bool
    {
        return $this->create($user, $attachment->task) && ($attachment->uploaded_by_user_id === $user->id || app(ProjectAccess::class)->manage($user, $attachment->task->project));
    }
    public function delete(User $user, TaskAttachment $attachment): bool { return $this->update($user, $attachment); }
}
