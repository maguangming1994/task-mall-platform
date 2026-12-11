<?php

namespace App\Modules\Task\Exceptions;

use RuntimeException;

class PublicDataAgentLeaseException extends RuntimeException
{
    public function __construct(string $message = '采集任务租约已失效，请重新领取。')
    {
        parent::__construct($message);
    }
}
