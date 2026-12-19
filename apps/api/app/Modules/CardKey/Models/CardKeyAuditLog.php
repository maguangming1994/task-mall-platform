<?php

namespace App\Modules\CardKey\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CardKeyAuditLog extends Model
{
    public const ACTION_IMPORT = 'import';

    public const ACTION_REVOKE_BATCH = 'revoke_batch';

    public const ACTION_VOID_ITEM = 'void_item';

    public const ACTION_DELIVER = 'deliver';

    public const ACTION_STOCKOUT = 'stockout';

    public const ACTION_DECRYPT = 'decrypt_view';

    public const ACTION_EXPORT = 'export';

    public const ACTION_FIELD_CONFIG = 'field_config';

    protected $fillable = [
        'public_id', 'card_key_stock_id', 'card_key_batch_id', 'card_key_item_id', 'order_id',
        'action', 'actor_type', 'actor_id', 'actor_name', 'ip', 'detail',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $log) => $log->public_id ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['detail' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
