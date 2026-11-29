<?php

namespace App\Common\Exceptions;

use RuntimeException;

class DistributionDisabledException extends RuntimeException
{
    public const ERROR_CODE = 'DISTRIBUTION_DISABLED';

    public const STATUS = 422;

    public function __construct(string $message = '分销功能暂未开放。')
    {
        parent::__construct($message);
    }
}
