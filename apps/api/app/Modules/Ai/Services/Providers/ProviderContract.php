<?php

namespace App\Modules\Ai\Services\Providers;

use App\Modules\Ai\Exceptions\AiCallFailedException;

interface ProviderContract
{
    public function name(): string;

    public function model(): string;

    /**
     * @param  list<array{role:string,content:string}>  $messages
     * @param  array{temperature?:float|int|null,max_tokens?:int|null,timeout?:int|null}  $options
     * @return array{content:string,prompt_tokens:int,completion_tokens:int}
     *
     * @throws AiCallFailedException
     */
    public function chat(array $messages, array $options): array;
}
