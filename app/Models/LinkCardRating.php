<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LinkCardRating extends Model
{
    public $incrementing = false;

    protected $fillable = ['user_id', 'link_card_id', 'rating'];

    protected $casts = ['rating' => 'integer'];
}
