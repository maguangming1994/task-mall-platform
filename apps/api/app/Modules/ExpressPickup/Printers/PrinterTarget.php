<?php

namespace App\Modules\ExpressPickup\Printers;

/**
 * 打印驱动只依赖打印机的最小能力，校区小票机和门店小票机都实现该接口。
 */
interface PrinterTarget
{
    public function vendor(): string;

    public function sn(): string;

    public function username(): ?string;

    public function secret(): ?string;

    public function paperWidth(): int;
}
