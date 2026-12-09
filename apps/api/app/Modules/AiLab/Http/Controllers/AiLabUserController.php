<?php

namespace App\Modules\AiLab\Http\Controllers;

use Illuminate\Http\Request;

class AiLabUserController extends AiLabBaseController
{
    protected function scope(Request $request): array
    {
        $userId = (int) $request->user()->id;

        return [
            'type' => 'user',
            'id' => $userId,
            'owner_user_id' => $userId,
            'store_id' => null,
        ];
    }
}
