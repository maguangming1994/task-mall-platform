<?php

namespace App\Modules\CardKey\Services;

/**
 * 卡密交付内容组装：整条复制文本 + 每字段复制。
 */
class CardKeyContentService
{
    /**
     * 默认整条复制模板：仅拼接参与「整条复制」的字段。
     *
     * @param  array<int,array{field_key:string,field_label:string,include_in_copy_all?:bool}>  $fields
     */
    public function defaultTemplate(array $fields): string
    {
        $lines = [];
        foreach ($fields as $field) {
            if (($field['include_in_copy_all'] ?? true) === false) {
                continue;
            }
            $lines[] = $field['field_label'].'：{'.$field['field_key'].'}';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<int,array{field_key:string,field_label:string,include_in_copy_all?:bool}>  $fields
     * @param  array<int,array<string,string>>  $cardValues
     * @return array<int,array{index:int,content:string,fields:array<int,array{key:string,label:string,value:string,sensitive:bool}>}>
     */
    public function buildCards(array $fields, array $cardValues, ?string $template): array
    {
        $template = $template !== null && trim($template) !== '' ? $template : $this->defaultTemplate($fields);
        $cards = [];
        foreach (array_values($cardValues) as $index => $values) {
            $rows = [];
            $map = [];
            foreach ($fields as $field) {
                $value = (string) ($values[$field['field_key']] ?? '');
                $rows[] = [
                    'key' => $field['field_key'],
                    'label' => $field['field_label'],
                    'value' => $value,
                    'sensitive' => (bool) ($field['is_sensitive'] ?? false),
                ];
                $map['{'.$field['field_key'].'}'] = $value;
                $map['{'.$field['field_label'].'}'] = $value;
            }
            $content = trim(strtr($template, $map));
            if ($content === '' || $content === trim($template)) {
                $content = $this->fallbackContent($fields, $rows);
            }
            $cards[] = ['index' => $index + 1, 'content' => $content, 'fields' => $rows];
        }

        return $cards;
    }

    /**
     * 交付快照：用户端订单详情直接渲染 cards，并提供整段复制文本。
     *
     * @param  array<int,array{index:int,content:string,fields:array<int,array{key:string,label:string,value:string}>}>  $cards
     * @return array<string,mixed>
     */
    public function snapshot(array $cards, ?string $note): array
    {
        $multiple = count($cards) > 1;
        $blocks = [];
        foreach ($cards as $card) {
            $blocks[] = ($multiple ? '卡密'.$card['index']."\n" : '').$card['content'];
        }

        return [
            'delivery_type' => 'card_key',
            'title' => '卡密内容',
            'note' => $note,
            'cards' => $cards,
            'content' => implode("\n\n", $blocks),
        ];
    }

    /**
     * @param  array<int,array{field_key:string,field_label:string,include_in_copy_all?:bool}>  $fields
     * @param  array<int,array{key:string,label:string,value:string}>  $rows
     */
    private function fallbackContent(array $fields, array $rows): string
    {
        $lines = [];
        foreach ($fields as $index => $field) {
            if (($field['include_in_copy_all'] ?? true) === false) {
                continue;
            }
            $lines[] = $field['field_label'].'：'.($rows[$index]['value'] ?? '');
        }

        return implode("\n", $lines);
    }
}
