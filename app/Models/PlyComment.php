<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlyComment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['comment_id', 'ply_id', 'user_id', 'body'];

    /** @return BelongsTo<Ply, $this> */
    public function ply(): BelongsTo
    {
        return $this->belongsTo(Ply::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
