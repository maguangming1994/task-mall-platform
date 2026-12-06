<?php

namespace App\Modules\Campus\Models;

use App\Common\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealerPrinterPrintJob extends Model
{
    use HasPublicId;

    protected $fillable = [
        'public_id', 'printer_id', 'order_id',
        'business_type', 'business_id', 'source', 'dedupe_key', 'content',
        'status', 'attempts', 'error_message', 'printed_at', 'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'printed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(DealerPrinter::class, 'printer_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(DealerPurchaseOrder::class, 'order_id');
    }
}
