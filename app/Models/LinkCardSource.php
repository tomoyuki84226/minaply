<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LinkCardSource extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'link_card_id'];
}
