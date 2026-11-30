<?php

namespace App\Modules\Saobei\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentSplitEvent extends Model
{
    protected $fillable = [
        'plan_id', 'action', 'request_summary', 'response_summary',
        'status', 'error_code', 'error_message',
    ];

    protected function casts(): array
    {
        return [
            'request_summary' => 'array',
            'response_summary' => 'array',
        ];
    }
}
