<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PlyCommentAttachment extends Model
{
    use SoftDeletes;

    public const UPDATED_AT = null;

    protected $fillable = [
        'attachment_id',
        'ply_comment_id',
        'media_type',
        'path',
        'thumbnail_path',
        'mime_type',
        'size',
        'thumbnail_size',
        'width',
        'height',
        'duration_ms',
        'status',
        'archive_disk',
        'archive_path',
    ];

    protected $casts = [
        'size' => 'integer',
        'thumbnail_size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'duration_ms' => 'integer',
        'deleted_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<PlyComment, $this> */
    public function comment(): BelongsTo
    {
        return $this->belongsTo(PlyComment::class, 'ply_comment_id');
    }
}
