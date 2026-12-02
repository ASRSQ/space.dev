<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Task;
use App\Models\TaskAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Schema;

class TaskAttachmentService
{
    public function upload(Task $task, array $files, ?string $description, string $category = 'other'): array
    {
        Gate::authorize('create', [TaskAttachment::class, $task]);
        $maxFiles = (int) config('task_attachments.max_files_per_upload');
        if (count($files) < 1 || count($files) > $maxFiles || ! array_key_exists($category, config('task_attachments.categories')) || mb_strlen($description ?? '') > 2000) {
            throw ValidationException::withMessages(['files' => 'Selecione uma quantidade válida de arquivos e uma categoria válida.']);
        }
        $validated = [];
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                throw ValidationException::withMessages(['files' => 'Não foi possível receber o arquivo.']);
            }
            $name = $file->getClientOriginalName();
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $types = config('task_attachments.types');
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';
            if ($name === '' || strlen($name) > 255 || preg_match('/[\\\\\/\x00-\x1f\x7f]/', $name) || ! isset($types[$ext]) || ! in_array($mime, $types[$ext], true)) {
                throw ValidationException::withMessages(['files' => 'Nome, extensão ou conteúdo do arquivo não permitido.']);
            }
            $size = $file->getSize();
            if ($size === false || $size > (int) config('task_attachments.max_file_mb') * 1048576) {
                throw ValidationException::withMessages(['files' => 'O arquivo excede o tamanho máximo permitido.']);
            }
            $validated[] = [$file, $name, $ext, $mime, $size];
        }
        $disk = Storage::disk(config('task_attachments.disk'));
        $stored = [];
        try {
            return DB::transaction(function () use ($task, $validated, $description, $category, $disk, &$stored): array {
                $task = Task::query()->lockForUpdate()->findOrFail($task->id);
                Gate::authorize('create', [TaskAttachment::class, $task]);
                $size = $task->attachments()->sum('size_bytes') + array_sum(array_column($validated, 4));
                if ($size > (int) config('task_attachments.max_total_mb') * 1048576) {
                    throw ValidationException::withMessages(['files' => 'O limite total de anexos desta tarefa foi atingido.']);
                }
                $created = [];
                foreach ($validated as [$file, $name, $ext, $mime, $size]) {
                    $storedName = Str::uuid().'.'.$ext;
                    $path = 'projects/'.$task->project_id.'/tasks/'.$task->id.'/attachments/'.$storedName;
                    $stored[] = $path;
                    $stream = fopen($file->getRealPath(), 'rb');
                    if ($stream === false) throw new \RuntimeException('Falha ao ler arquivo enviado.');
                    try {
                        if (! $disk->put($path, $stream)) throw new \RuntimeException('Falha ao armazenar arquivo enviado.');
                    } finally { if (is_resource($stream)) fclose($stream); }
                    $attachment = TaskAttachment::create(['task_id' => $task->id, 'uploaded_by_user_id' => auth()->id(), 'original_name' => $name, 'stored_name' => $storedName, 'disk' => config('task_attachments.disk'), 'path' => $path, 'mime_type' => $mime, 'extension' => $ext, 'size_bytes' => $size, 'description' => $description, 'category' => $category]);
                    $this->audit($attachment, 'task.attachment.uploaded');
                    $created[] = $attachment;
                }
                $this->notifyParticipants($task, $category, count($created));
                return $created;
            });
        } catch (Throwable $e) {
            foreach ($stored as $path) { try { $disk->delete($path); } catch (Throwable $cleanup) { Log::error('Falha ao limpar anexo após erro de upload', ['path' => $path]); } }
            throw $e;
        }
    }

    public function updateDescription(TaskAttachment $attachment, ?string $description): void
    {
        if (mb_strlen($description ?? '') > 2000) throw ValidationException::withMessages(['description' => 'Descrição muito longa.']);
        DB::transaction(function () use ($attachment, $description): void {
            $attachment = TaskAttachment::query()->lockForUpdate()->findOrFail($attachment->id);
            Gate::authorize('update', $attachment);
            $attachment->update(['description' => $description]);
            $this->audit($attachment, 'task.attachment.updated');
        });
    }

    public function delete(TaskAttachment $attachment): void
    {
        $disk = Storage::disk(config('task_attachments.disk'));
        $quarantine = null;
        try {
            DB::transaction(function () use ($attachment, $disk, &$quarantine): void {
                $attachment = TaskAttachment::query()->lockForUpdate()->findOrFail($attachment->id);
                Gate::authorize('delete', $attachment);
                $path = $attachment->path;
                $quarantine = 'attachment-trash/'.Str::uuid();
                if (! $disk->move($path, $quarantine)) throw new \RuntimeException('Falha ao remover arquivo.');
                $this->audit($attachment, 'task.attachment.deleted');
                $attachment->delete();
            });
        } catch (Throwable $e) {
            if ($quarantine && $disk->exists($quarantine)) {
                try { $disk->move($quarantine, $attachment->path); } catch (Throwable $restore) { Log::critical('Falha ao restaurar anexo', ['attachment_id' => $attachment->id, 'quarantine' => $quarantine]); }
            }
            throw $e;
        }
        try {
            if (! $disk->delete($quarantine)) Log::error('Falha na limpeza de arquivo removido', ['quarantine' => $quarantine]);
        } catch (Throwable $e) { Log::error('Falha na limpeza de arquivo removido', ['quarantine' => $quarantine]); }
    }

    private function audit(TaskAttachment $attachment, string $action): void
    {
        AuditLog::create(['user_id' => auth()->id(), 'project_id' => $attachment->task->project_id, 'action' => $action, 'resource_type' => 'task_attachments', 'resource_id' => $attachment->id, 'new_values_json' => ['task_id' => $attachment->task_id, 'name' => $attachment->original_name, 'category' => $attachment->category, 'size_bytes' => $attachment->size_bytes]]);
    }

    private function notifyParticipants(Task $task, string $category, int $count): void
    {
        if (! Schema::hasTable('notifications')) return;
        $actor = auth()->user();
        $access = app(ProjectAccess::class);
        $recipient = null;
        if ($category === 'reference' && $access->manage($actor, $task->project)) {
            $recipient = $task->assignedUser;
        } elseif (in_array($category, ['evidence', 'deliverable'], true) && $task->assigned_user_id === $actor->id) {
            $recipient = $task->reporter;
        }
        if ($recipient && $recipient->id !== $actor->id && Gate::forUser($recipient)->allows('view', $task)) {
            Notification::make()->title('Novos anexos na tarefa')->body($count.' arquivo(s) adicionado(s) à tarefa '.$task->title)->sendToDatabase($recipient);
        }
    }
}
