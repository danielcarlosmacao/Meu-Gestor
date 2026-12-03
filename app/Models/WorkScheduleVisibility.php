<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkScheduleVisibility extends Model
{
    protected $table = 'work_schedule_visibilities';

    protected $fillable = [
        'month_year',
        'visible',
    ];
}
