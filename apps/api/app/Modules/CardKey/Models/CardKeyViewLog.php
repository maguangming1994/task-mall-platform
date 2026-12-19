<?php

namespace App\Modules\CardKey\Models;

use Illuminate\Database\Eloquent\Model;

class CardKeyViewLog extends Model
{
    public const VIEWER_USER = 'user';

    public const VIEWER_ADMIN = 'admin';

    public const VIEWER_STORE_MEMBER = 'store_member';

    public const VIEW_DETAIL = 'detail';

    public const VIEW_COPY = 'copy';

    public const VIEW_REVEAL = 'reveal';

    public $timestamps = true;

    protected $fillable = ['card_key_item_id', 'order_id', 'viewer_type', 'viewer_id', 'view_type', 'ip', 'user_agent'];
}
