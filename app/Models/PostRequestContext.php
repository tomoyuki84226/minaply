<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostRequestContext extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'request_id',
        'ip_address',
        'browser_id_hash',
        'user_agent',
    ];
}
