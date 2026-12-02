<?php

namespace App\Modules\Ai\Exceptions;

use RuntimeException;

/** AI 未配置或场景被关闭；调用方应按 fail_mode 降级，不得直接报错给用户。 */
class AiNotConfiguredException extends RuntimeException {}
