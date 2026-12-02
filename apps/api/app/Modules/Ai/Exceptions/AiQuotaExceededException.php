<?php

namespace App\Modules\Ai\Exceptions;

use RuntimeException;

/** 场景当日调用量超过配额；调用方按 fail_mode 降级。 */
class AiQuotaExceededException extends RuntimeException {}
