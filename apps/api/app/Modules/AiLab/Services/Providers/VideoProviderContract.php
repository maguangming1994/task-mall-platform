<?php

namespace App\Modules\AiLab\Services\Providers;

interface VideoProviderContract
{
    public function name(): string;

    public function model(): string;

    public function configured(): bool;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{provider_task_id: ?string, status: string, url: ?string, raw: array<string, mixed>}
     */
    public function submit(array $payload): array;

    /**
     * @return array{status: string, progress: int, url: ?string, error_code: ?string, error_message: ?string, usage: array<string, mixed>, raw: array<string, mixed>}
     */
    public function fetch(string $providerTaskId): array;

    public function cancel(string $providerTaskId): bool;
}
