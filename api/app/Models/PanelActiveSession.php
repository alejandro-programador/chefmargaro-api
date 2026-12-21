<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PanelActiveSession extends Model
{
    protected $table = 'panel_active_sessions';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'request_id',
        'device_id',
        'session_token',
        'updated_at',
    ];
}
