<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MeetingAttendance extends Model
{
    protected $table = 'meeting_attendance';

    protected $guarded = ['id'];
}
