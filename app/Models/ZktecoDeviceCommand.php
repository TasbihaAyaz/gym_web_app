<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ZktecoDeviceCommand extends Model
{
    protected $fillable = [
        'serial_number',
        'member_id',
        'kind',
        'command',
        'status',
        'return_code',
        'attempts',
        'sent_at',
        'completed_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'completed_at' => 'datetime',
        'return_code' => 'integer',
        'attempts' => 'integer',
    ];
}
