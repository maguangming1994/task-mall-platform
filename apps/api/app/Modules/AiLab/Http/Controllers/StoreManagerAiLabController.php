<?php

namespace App\Modules\AiLab\Http\Controllers;

use App\Modules\Store\Http\Controllers\Concerns\ResolvesStoreContext;
use Illuminate\Http\Request;

class StoreManagerAiLabController extends AiLabBaseController
{
    use ResolvesStoreContext;

    protected function scope(Request $request): array
    {
        $store = $this->currentStore($request);
        $member = $this->currentMember($request);

        return [
            'type' => 'store',
            'id' => (int) $store->id,
            'owner_user_id' => (int) $member->user_id,
            'store_id' => (int) $store->id,
        ];
    }
}
