<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAttachment extends Model
{
    protected $fillable = ['task_id', 'uploaded_by_user_id', 'original_name', 'stored_name', 'disk', 'path', 'mime_type', 'extension', 'size_bytes', 'description', 'category'];
    protected $hidden = ['path', 'disk', 'stored_name'];
    public function task(): BelongsTo { return $this->belongsTo(Task::class); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by_user_id'); }
}
