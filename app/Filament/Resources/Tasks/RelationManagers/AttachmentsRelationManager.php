<?php

namespace App\Filament\Resources\Tasks\RelationManagers;

use App\Models\TaskAttachment;
use App\Services\TaskAttachmentService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Database\Eloquent\Model;

class AttachmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'attachments';
    protected static ?string $title = 'Anexos';

    public function isReadOnly(): bool { return false; }
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable('task_attachments') && Gate::allows('view', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('original_name')->label('Arquivo')->icon(fn (TaskAttachment $record): string => match (true) {
                in_array($record->extension, ['png', 'jpg', 'jpeg', 'webp'], true) => 'heroicon-o-photo',
                in_array($record->extension, ['zip', 'rar', '7z'], true) => 'heroicon-o-archive-box',
                in_array($record->extension, ['html', 'css', 'js', 'ts', 'json', 'xml', 'sql', 'php', 'py', 'yaml', 'yml'], true) => 'heroicon-o-code-bracket',
                default => 'heroicon-o-document-text',
            })->wrap(),
            TextColumn::make('category')->label('Categoria')->formatStateUsing(fn (string $state): string => config('task_attachments.categories')[$state] ?? $state),
            TextColumn::make('description')->label('Descrição')->wrap()->placeholder('—'),
            TextColumn::make('size_bytes')->label('Tamanho')->formatStateUsing(fn ($state): string => number_format($state / 1048576, 2, ',', '.').' MB'),
            TextColumn::make('uploader.name')->label('Enviado por'),
            TextColumn::make('created_at')->label('Enviado em')->dateTime(),
        ])->headerActions([
            Action::make('upload')->label('Adicionar anexos')
                ->visible(fn (): bool => Gate::allows('create', [TaskAttachment::class, $this->getOwnerRecord()]))
                ->schema([
                    FileUpload::make('files')->label('Arquivos')->multiple()->storeFiles(false)->previewable(false)->maxFiles(fn () => (int) config('task_attachments.max_files_per_upload'))->maxSize(fn () => (int) config('task_attachments.max_file_mb') * 1024)->required(),
                    Select::make('category')->label('Categoria')->options(config('task_attachments.categories'))->default('other')->required(),
                    Textarea::make('description')->label('Descrição')->maxLength(2000),
                ])
                ->action(fn (array $data) => app(TaskAttachmentService::class)->upload($this->getOwnerRecord(), $data['files'], $data['description'] ?? null, $data['category'])),
        ])->recordActions([
            Action::make('download')->label('Baixar')->url(fn (TaskAttachment $record) => route('task-attachments.download', $record))->visible(fn (TaskAttachment $record) => Gate::allows('view', $record)),
            Action::make('description')->label('Editar descrição')->visible(fn (TaskAttachment $record) => Gate::allows('update', $record))->schema([Textarea::make('description')->label('Descrição')->maxLength(2000)])->fillForm(fn (TaskAttachment $record): array => ['description' => $record->description])->action(fn (TaskAttachment $record, array $data) => app(TaskAttachmentService::class)->updateDescription($record, $data['description'] ?? null)),
            Action::make('delete')->label('Excluir')->color('danger')->requiresConfirmation()->visible(fn (TaskAttachment $record) => Gate::allows('delete', $record))->action(fn (TaskAttachment $record) => app(TaskAttachmentService::class)->delete($record)),
        ])->defaultSort('created_at', 'desc');
    }
}
