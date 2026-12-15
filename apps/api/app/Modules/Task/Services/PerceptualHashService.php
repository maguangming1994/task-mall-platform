<?php

namespace App\Modules\Task\Services;

use GdImage;

/**
 * 图片感知哈希（dHash）工具。
 *
 * 只用于任务提交时的「素材是否一致」预检：把图片缩成 9x8 灰度图后比较相邻像素亮度，
 * 得到 64 位指纹。阈值命中只提示人工重点看，不作为通过或驳回依据。
 */
class PerceptualHashService
{
    public function dhashFromPath(string $path): ?string
    {
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }
        $bytes = @file_get_contents($path);

        return $bytes === false ? null : $this->dhashFromBytes($bytes);
    }

    /** @param resource $stream */
    public function dhashFromStream($stream): ?string
    {
        if (! is_resource($stream)) {
            return null;
        }
        $bytes = stream_get_contents($stream);

        return is_string($bytes) && $bytes !== '' ? $this->dhashFromBytes($bytes) : null;
    }

    public function dhashFromBytes(string $bytes): ?string
    {
        if ($bytes === '' || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $source = @imagecreatefromstring($bytes);
        if (! $source instanceof GdImage) {
            return null;
        }
        try {
            $width = imagesx($source);
            $height = imagesy($source);
            if ($width < 9 || $height < 8) {
                return null;
            }
            $canvas = imagecreatetruecolor(9, 8);
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, 9, 8, $width, $height);
            $bits = '';
            for ($y = 0; $y < 8; $y++) {
                for ($x = 0; $x < 8; $x++) {
                    $bits .= $this->grayAt($canvas, $x, $y) > $this->grayAt($canvas, $x + 1, $y) ? '1' : '0';
                }
            }
            imagedestroy($canvas);

            $hex = '';
            for ($offset = 0; $offset < 64; $offset += 4) {
                $hex .= dechex((int) bindec(substr($bits, $offset, 4)));
            }

            return $hex;
        } finally {
            imagedestroy($source);
        }
    }

    /** 汉明距离：0 表示完全一致，越大差异越明显（最大 64）。 */
    public function distance(?string $left, ?string $right): ?int
    {
        if ($left === null || $right === null || strlen($left) !== 16 || strlen($right) !== 16) {
            return null;
        }
        $distance = 0;
        for ($index = 0; $index < 16; $index++) {
            $xor = hexdec($left[$index]) ^ hexdec($right[$index]);
            $distance += substr_count(decbin($xor), '1');
        }

        return $distance;
    }

    private function grayAt(GdImage $canvas, int $x, int $y): int
    {
        $color = imagecolorat($canvas, $x, $y);
        $red = ($color >> 16) & 0xFF;
        $green = ($color >> 8) & 0xFF;
        $blue = $color & 0xFF;

        return (int) (0.299 * $red + 0.587 * $green + 0.114 * $blue);
    }
}
