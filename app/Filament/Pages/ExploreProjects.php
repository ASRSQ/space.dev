<?php

namespace App\Filament\Pages;

use App\Models\Project;
use App\Models\ProjectJoinRequest;
use App\Services\ProjectAccess;
use App\Services\ProjectJoinRequestService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class ExploreProjects extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.project-table';
    protected static ?string $title = 'Explorar projetos';
    protected static string|\UnitEnum|null $navigationGroup = 'Projetos';
    protected static ?int $navigationSort = 11;

    public static function canAccess(): bool { return auth()->user()?->status === 'active'; }

    public function table(Table $table): Table
    {
        return $table->query(Project::query()->where('visibility', 'public')->where('status', 'active')->where('is_archived', false)->whereNull('archived_at')->where(fn ($q) => $q->whereNull('organization_id')->orWhereHas('organization', fn ($org) => $org->whereNull('archived_at'))))
            ->columns([
                TextColumn::make('name')->label('Projeto')->searchable()->sortable(),
                TextColumn::make('public_description')->label('Apresentação')->wrap(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('participation')->label('Participação')->state(function (Project $record): string {
                    if (app(ProjectAccess::class)->view(auth()->user(), $record)) return 'Você já participa deste projeto';
                    $status = ProjectJoinRequest::query()->where('project_id', $record->id)->where('user_id', auth()->id())->latest('id')->value('status');
                    return match ($status) { 'pending' => 'Solicitação pendente', 'rejected' => 'Solicitação recusada', 'cancelled' => 'Solicitação cancelada', default => 'Solicitar participação' };
                }),
            ])
            ->recordActions([
                Action::make('request')->label('Solicitar participação')->schema([Textarea::make('message')->label('Mensagem de apresentação')->maxLength(2000)])
                    ->visible(fn (Project $record): bool => ! app(ProjectAccess::class)->view(auth()->user(), $record) && ! ProjectJoinRequest::query()->where('project_id', $record->id)->where('user_id', auth()->id())->where('status', 'pending')->exists())
                    ->action(fn (Project $record, array $data) => app(ProjectJoinRequestService::class)->request(auth()->user(), $record->id, $data['message'] ?? null)),
            ])->defaultSort('name')->emptyStateHeading('Nenhum projeto público disponível');
    }
}
