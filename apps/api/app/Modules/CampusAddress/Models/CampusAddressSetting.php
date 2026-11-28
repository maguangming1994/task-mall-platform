<?php

namespace App\Modules\CampusAddress\Models;

use App\Modules\Campus\Models\Campus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampusAddressSetting extends Model
{
    protected $fillable = ['campus_id', 'address_mode', 'delivery_fee_mode', 'runner_fee_mode'];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }
}
