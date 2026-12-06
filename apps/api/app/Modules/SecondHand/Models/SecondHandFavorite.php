<?php

namespace App\Modules\SecondHand\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecondHandFavorite extends Model
{
    protected $fillable = ['user_id', 'second_hand_item_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(SecondHandItem::class, 'second_hand_item_id');
    }
}
