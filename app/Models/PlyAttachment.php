<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlyAttachment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['ply_id', 'media_type', 'path', 'mime_type', 'size'];

    protected $casts = ['size' => 'integer'];
}
