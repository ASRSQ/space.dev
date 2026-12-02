<?php

namespace App\Filament\Pages;

use App\Models\ProjectJoinRequest;
use App\Services\ProjectAccess;
use App\Services\ProjectJoinRequestService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class ManageProjectRequests extends Page implements HasTable
{
    use InteractsWithTable;
    protected string $view = 'filament.pages.project-table';
    protected static ?string $title = 'Solicitações de participação';
    protected static string|\UnitEnum|null $navigationGroup = 'Administração';
    public static function canAccess(): bool { return static::shouldRegisterNavigation(); }
    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();
        return $user && \Illuminate\Support\Facades\Schema::hasTable('projects') && (app(ProjectAccess::class)->platform($user) || app(ProjectAccess::class)->scope(\App\Models\Project::query(), $user)->get()->contains(fn ($p) => app(ProjectAccess::class)->manage($user, $p)));
    }
    public static function getNavigationBadge(): ?string
    {
        if (! static::canAccess() || ! \Illuminate\Support\Facades\Schema::hasTable('project_join_requests')) return null;
        $user = auth()->user();
        $access = app(ProjectAccess::class);
        $ids = $access->scope(\App\Models\Project::query(), $user)->get()->filter(fn ($p) => $access->manage($user, $p))->modelKeys();
        $count = ProjectJoinRequest::query()->whereIn('project_id', $ids)->where('status', 'pending')->count();
        return $count ? (string) $count : null;
    }
    public function table(Table $table): Table
    {
        $access = app(ProjectAccess::class);
        $user = auth()->user();
        $projectIds = $access->scope(\App\Models\Project::query(), $user)->get()->filter(fn ($p) => $access->manage($user, $p))->modelKeys();
        return $table->query(ProjectJoinRequest::query()->whereIn('project_id', $projectIds)->with(['project', 'user']))
            ->columns([TextColumn::make('project.name')->label('Projeto')->searchable(), TextColumn::make('user.name')->label('Solicitante')->searchable(), TextColumn::make('message')->label('Mensagem')->wrap(), TextColumn::make('status')->label('Estado')->badge(), TextColumn::make('review_notes')->label('Justificativa'), TextColumn::make('created_at')->label('Enviada em')->dateTime()])
            ->recordActions([
                Action::make('approve')->label('Aprovar')->visible(fn (ProjectJoinRequest $record) => $record->status === 'pending')->schema([Select::make('role')->label('Papel no projeto')->options(ProjectAccess::ROLES)->default(fn (ProjectJoinRequest $record) => $record->user->role?->slug === 'developer' ? 'developer' : 'viewer')->required(), Textarea::make('notes')->label('Justificativa')->maxLength(2000)])->action(fn (ProjectJoinRequest $record, array $data) => app(ProjectJoinRequestService::class)->decide(auth()->user(), $record->id, true, $data['role'], $data['notes'] ?? null)),
                Action::make('reject')->label('Recusar')->visible(fn (ProjectJoinRequest $record) => $record->status === 'pending')->schema([Textarea::make('notes')->label('Justificativa')->maxLength(2000)])->action(fn (ProjectJoinRequest $record, array $data) => app(ProjectJoinRequestService::class)->decide(auth()->user(), $record->id, false, null, $data['notes'] ?? null)),
            ])->defaultSort('id', 'desc');
    }
}
