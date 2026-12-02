<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use App\Models\TaskAttachment;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/task-attachments/{attachment}/download', function (TaskAttachment $attachment) {
    Gate::authorize('view', $attachment);
    abort_unless($attachment->disk === config('task_attachments.disk'), 404);
    return Storage::disk(config('task_attachments.disk'))->download($attachment->path, $attachment->original_name, [
        'Content-Type' => 'application/octet-stream',
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; sandbox",
        'Cache-Control' => 'private, no-store',
    ]);
})->middleware('auth')->name('task-attachments.download');
