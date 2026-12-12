<?php

namespace Tests\Unit;

use App\Modules\ExpressPickup\Support\ReceiptTemplateCompiler;
use Tests\TestCase;

class ReceiptTemplateCompilerTest extends TestCase
{
    public function test_feie_uses_bold_tag_for_bold_and_b_tag_for_enlarge(): void
    {
        $content = (new ReceiptTemplateCompiler)->compile($this->template(), ['order_no' => 'EP1'], false, 'feie');

        $this->assertStringContainsString('<C><B><BOLD>标题</BOLD></B></C>', $content);
        $this->assertStringContainsString('<BOLD>仅加粗</BOLD>', $content);
        $this->assertStringContainsString('<B>仅放大</B>', $content);
        $this->assertStringContainsString('<C><QR>EP1</QR></C>', $content);
    }

    public function test_shangpeng_uses_its_own_bold_enlarge_and_qrcode_tags(): void
    {
        $content = (new ReceiptTemplateCompiler)->compile($this->template(), ['order_no' => 'EP1'], false, 'shangpeng');

        $this->assertStringContainsString('<C><L1><B>标题</B></L1></C>', $content);
        $this->assertStringContainsString('<B>仅加粗</B>', $content);
        $this->assertStringContainsString('<L1>仅放大</L1>', $content);
        $this->assertStringContainsString('<C><QRCODE>EP1</QRCODE></C>', $content);
    }

    public function test_plain_mode_keeps_text_without_print_tags(): void
    {
        $content = (new ReceiptTemplateCompiler)->compile($this->template(), ['order_no' => 'EP1'], true, 'feie');

        $this->assertStringNotContainsString('<BOLD>', $content);
        $this->assertStringNotContainsString('<B>', $content);
        $this->assertStringNotContainsString('<QR>', $content);
        $this->assertStringContainsString('仅加粗', $content);
    }

    /** @return array<string, mixed> */
    private function template(): array
    {
        $text = static fn (string $content, string $align, int $bold, int $size): array => [
            'type' => 'text',
            'props' => ['content' => $content, 'align' => $align, 'bold' => $bold, 'font_size' => $size],
        ];

        return [
            'paper_width' => 58,
            'blocks' => [
                $text('标题', 'center', 1, 1),
                $text('仅加粗', 'left', 1, 0),
                $text('仅放大', 'left', 0, 1),
                ['type' => 'qr_code', 'props' => ['content' => '${order_no}', 'align' => 'center', 'bold' => 0, 'font_size' => 0]],
            ],
        ];
    }
}
