<?php

namespace App\Modules\Ai\Exceptions;

use RuntimeException;

/** AI 调用失败（网络、超时、非 2xx、输出不可解析）；message 可直接展示给管理员。 */
class AiCallFailedException extends RuntimeException
{
    public function __construct(string $message, private readonly string $errorCode = 'failed')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
