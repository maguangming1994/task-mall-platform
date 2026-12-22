<?php

namespace App\Modules\Supplier;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PurchaseWebhook
{
    public function dispatch(?int $retry = null): int
    {
        $sent = 0;
        foreach (config('supplier_hooks', []) as $code => $target) {
            if (! is_array($target) || ! str_starts_with($target['url'] ?? '', 'https://') || strlen($target['secret'] ?? '') < 32) {
                continue;
            }
            $org = DB::table('suppliers')->where('code', $code)->where('status', 'active')->first();
            if (! $org || ! in_array('api', json_decode($org->services, true), true)) {
                continue;
            }
            $q = DB::table('supplier_purchase_events as e')->join('supplier_purchases as p', 'p.id', '=', 'e.purchase_id')->where('p.supplier_id', $org->id)->whereNull('e.pushed_at');
            if ($retry !== null) {
                $q->where('e.id', $retry);
            } else {
                $q->where('e.push_attempts', '<', 6)->where(fn ($b) => $b->whereNull('e.next_push')->orWhere('e.next_push', '<=', now()));
            }
            $items = $q->orderBy('e.id')->limit(50)->get(['e.id', 'e.quantity', 'e.status', 'e.action', 'e.push_attempts', 'p.reference', 'p.sku']);
            foreach ($items as $item) {
                $sent += (int) Cache::lock('supplier-webhook-'.$item->id, 30)->get(function () use ($item, $target, $code) {
                    $event = DB::table('supplier_purchase_events')->where('id', $item->id)->where('push_attempts', $item->push_attempts)->whereNull('pushed_at');
                    if (! (clone $event)->exists()) {
                        return false;
                    }
                    $body = json_encode(['supplier' => $code, 'event_id' => $item->id, 'reference' => $item->reference, 'sku' => $item->sku, 'quantity' => $item->quantity, 'action' => $item->action, 'status' => $item->status], JSON_THROW_ON_ERROR);
                    $ts = (string) time();
                    try {
                        $response = Http::withoutRedirecting()->timeout(5)->connectTimeout(2)->withHeaders(['X-Timestamp' => $ts, 'X-Signature' => hash_hmac('sha256', $ts."\n".$body, $target['secret'])])->withBody($body, 'application/json')->post($target['url']);
                        $ok = $response->successful() && (string) $response->json('event_id') === (string) $item->id;
                    } catch (ConnectionException) {
                        $ok = false;
                    }
                    $event->update(['push_attempts' => $item->push_attempts + 1, 'pushed_at' => $ok ? now() : null, 'next_push' => $ok ? null : now()->addMinutes(2 ** min($item->push_attempts, 6))]);

                    return $ok;
                });
            }
        }

        return $sent;
    }
}
