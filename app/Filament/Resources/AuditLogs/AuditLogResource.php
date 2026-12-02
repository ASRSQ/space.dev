<?php

namespace App\Filament\Resources\AuditLogs;

use App\Models\AuditLog;
use App\Services\ProjectAccess;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $navigationLabel = 'Auditoria';

    protected static ?string $pluralModelLabel = 'Auditoria';

    protected static string|\UnitEnum|null $navigationGroup = 'Administração';

    protected static ?int $navigationSort = 30;

    public static function canViewAny(): bool
    {
        return app(ProjectAccess::class)->platform(auth()->user());
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->when(! static::canViewAny(), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('created_at')->label('Data')->dateTime()->sortable(),
            TextColumn::make('user.name')->label('Autor')->searchable(),
            TextColumn::make('project.name')->label('Projeto')->searchable(),
            TextColumn::make('action')->label('Ação')->searchable(),
            TextColumn::make('resource_type')->label('Recurso')->searchable(),
            TextColumn::make('resource_id')->label('ID do recurso'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAuditLogs::route('/')];
    }
}
