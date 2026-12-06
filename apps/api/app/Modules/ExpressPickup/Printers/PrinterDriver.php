<?php

namespace App\Modules\ExpressPickup\Printers;

interface PrinterDriver
{
    public function vendor(): string;

    public function print(PrinterTarget $printer, string $content): void;

    /**
     * @return array{ok: bool, message: string}
     */
    public function test(PrinterTarget $printer): array;
}
