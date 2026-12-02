<?php

namespace App\Filament\Pages;

use App\Models\ProjectJoinRequest;
use App\Services\ProjectJoinRequestService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class MyProjectRequests extends Page implements HasTable
{
    use InteractsWithTable;
    protected string $view = 'filament.pages.project-table';
    protected static ?string $title = 'Minhas solicitações';
    protected static string|\UnitEnum|null $navigationGroup = 'Projetos';
    protected static ?int $navigationSort = 12;
    public static function canAccess(): bool { return auth()->user()?->status === 'active'; }

    public function table(Table $table): Table
    {
        return $table->query(ProjectJoinRequest::query()->where('user_id', auth()->id())->with('project'))
            ->columns([TextColumn::make('project.name')->label('Projeto'), TextColumn::make('status')->label('Estado')->badge(), TextColumn::make('created_at')->label('Enviada em')->dateTime(), TextColumn::make('review_notes')->label('Observação')])
            ->recordActions([Action::make('cancel')->label('Cancelar')->requiresConfirmation()->visible(fn (ProjectJoinRequest $record) => $record->status === 'pending')->action(fn (ProjectJoinRequest $record) => app(ProjectJoinRequestService::class)->cancel(auth()->user(), $record->id))])
            ->defaultSort('id', 'desc');
    }
}
