<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $table = 'holidays';

    protected $fillable = [
        'name',
        'date',
        'type',
        'visible',
    ];

    protected $casts = [
        'date' => 'date',
        'visible' => 'string',
    ];
}
