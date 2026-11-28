<?php

namespace App\Modules\Distribution\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DistributionCommissionReversal extends Model
{
    protected $fillable = ['commission_id', 'refund_id', 'refund_item_id', 'refund_cash_amount', 'reversal_amount', 'recovered_amount'];

    protected function casts(): array
    {
        return ['refund_cash_amount' => 'integer', 'reversal_amount' => 'integer', 'recovered_amount' => 'integer'];
    }

    public function commission(): BelongsTo
    {
        return $this->belongsTo(DistributionCommission::class, 'commission_id');
    }
}
