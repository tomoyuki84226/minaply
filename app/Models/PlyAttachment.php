<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlyAttachment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'attachment_id',
        'ply_id',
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
    ];

    protected $casts = [
        'size' => 'integer',
        'thumbnail_size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'duration_ms' => 'integer',
    ];
}
