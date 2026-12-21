<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PanelAccessRequest extends Model
{
    protected $table = 'panel_access_requests';

    protected $fillable = [
        'user_id',
        'device_id',
        'device_label',
        'wait_token',
        'session_token',
        'status',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
