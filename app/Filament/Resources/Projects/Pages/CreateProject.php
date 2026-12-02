<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectAccess;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CreateProject extends CreateRecord
{
    protected static string $resource = ProjectResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        Gate::authorize('create', Project::class);
        if (! in_array($data['visibility'] ?? 'private', ['private', 'public'], true)) {
            throw ValidationException::withMessages(['visibility' => 'Visibilidade inválida.']);
        }
        if (($data['visibility'] ?? 'private') === 'public') {
            abort_unless(auth()->user()->role?->slug === 'super-admin' || (int) ($data['owner_user_id'] ?? 0) === auth()->id(), 403);
        }
        if (filled($data['organization_id'] ?? null)) {
            abort_unless(Organization::query()->whereKey($data['organization_id'])->whereNull('archived_at')->exists(), 422);
            abort_unless(app(ProjectAccess::class)->organizationMember(User::findOrFail($data['owner_user_id']), (int) $data['organization_id']), 422);
        }

        return Project::query()->create(Arr::only($data, ['name', 'slug', 'description', 'repository_url', 'owner_user_id', 'organization_id', 'visibility', 'public_description']));
    }
}
