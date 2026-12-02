<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Project;
use App\Services\ProjectAccess;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class Documentation extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.documentation';

    protected static ?string $title = 'Documentação';

    protected static string|\UnitEnum|null $navigationGroup = 'Projetos';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        return auth()->user() && app(ProjectAccess::class)->panel(auth()->user());
    }

    public function table(Table $table): Table
    {
        return $table->query(Project::query()->visibleTo(auth()->user()))
            ->columns([
                TextColumn::make('name')->label('Projeto')->searchable()->sortable()
                    ->url(fn (Project $record) => ProjectResource::getUrl('documentation', ['record' => $record])),
            ])->defaultSort('name')->emptyStateHeading('Nenhum projeto autorizado');
    }
}
