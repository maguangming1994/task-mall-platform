<?php

namespace App\Modules\Store\Models;

use App\Common\Models\Concerns\HasPublicId;
use App\Modules\Campus\Models\Concerns\BelongsToCampus;
use App\Modules\Order\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorePrinterPrintJob extends Model
{
    use BelongsToCampus;
    use HasPublicId;

    protected $fillable = [
        'public_id', 'store_id', 'printer_id', 'campus_id', 'order_id',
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

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(StorePrinter::class, 'printer_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
