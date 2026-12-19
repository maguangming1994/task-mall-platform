<?php

namespace App\Modules\CardKey\Services;

use App\Modules\CardKey\Models\CardKeyAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CardKeyAuditService
{
    /**
     * @param  array<string,mixed>  $detail
     */
    public function record(
        string $action,
        string $actorType,
        ?int $actorId,
        ?string $actorName,
        array $detail = [],
        ?int $stockId = null,
        ?int $batchId = null,
        ?int $itemId = null,
        ?int $orderId = null,
        ?Request $request = null,
    ): CardKeyAuditLog {
        $log = CardKeyAuditLog::query()->create([
            'card_key_stock_id' => $stockId,
            'card_key_batch_id' => $batchId,
            'card_key_item_id' => $itemId,
            'order_id' => $orderId,
            'action' => $action,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName === null ? null : mb_substr($actorName, 0, 80),
            'ip' => $request?->ip(),
            'detail' => $detail,
        ]);

        // 解密查看与异常告警同时进应用日志，便于天级别巡检。
        if (in_array($action, [CardKeyAuditLog::ACTION_DECRYPT, CardKeyAuditLog::ACTION_STOCKOUT], true)) {
            Log::warning('card key sensitive operation', [
                'action' => $action,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'stock_id' => $stockId,
                'batch_id' => $batchId,
                'item_id' => $itemId,
                'order_id' => $orderId,
                'detail' => $detail,
            ]);
        }

        return $log;
    }
}
