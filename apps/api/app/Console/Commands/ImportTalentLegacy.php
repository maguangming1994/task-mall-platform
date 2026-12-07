<?php

namespace App\Console\Commands;

use App\Modules\Campus\Models\Campus;
use App\Modules\Talent\Models\TalentAccount;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentProfileType;
use App\Modules\Talent\Services\TalentDictionaryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;
use ZipArchive;

class ImportTalentLegacy extends Command
{
    protected $signature = 'talent:import-legacy {file : xlsx 或 csv 文件路径} {--dry-run : 只校验并输出报告，不写库} {--campus= : 校区 ID 或 code，缺省则写入空校区}';

    protected $description = '导入达人历史台账（Excel/CSV），按平台账号指纹去重，生成达人主档';

    /** @var array<string, string> */
    private array $typeAliases = [
        '美妆护肤' => 'beauty',
        '时尚穿搭' => 'fashion',
        '穿搭时尚' => 'fashion',
        '母婴育儿' => 'parenting',
        '母婴亲子' => 'parenting',
        '美食' => 'food',
        '美食探店' => 'food',
        '旅游出行' => 'travel',
        '旅行户外' => 'travel',
        '运动健身' => 'fitness',
        '健身运动' => 'fitness',
        '家居' => 'home',
        '家居好物' => 'home',
        '摄影摄像' => 'photography',
        '摄影剪辑' => 'photography',
        '职场教育' => 'career',
        '职场干货' => 'career',
        '情感' => 'emotion',
        '萌宠' => 'pets',
        '才艺' => 'talent_show',
        '知识科普' => 'knowledge',
        '健康养生' => 'wellness',
        '财经' => 'finance',
        '校园生活' => 'campus_life',
        '学习成长' => 'study',
        '数码科技' => 'digital',
        '游戏电竞' => 'gaming',
        '影视娱乐' => 'entertainment',
        '音乐舞蹈' => 'music_dance',
    ];

    public function handle(TalentDictionaryService $dictionary): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("文件不存在：{$file}");

            return self::FAILURE;
        }

        $campusId = $this->resolveCampus();
        if ($this->option('campus') !== null && $campusId === null) {
            $this->error('校区不存在。');

            return self::FAILURE;
        }

        try {
            $rows = $this->readRows($file);
        } catch (Throwable $exception) {
            $this->error('读取文件失败：'.$exception->getMessage());

            return self::FAILURE;
        }

        if (count($rows) < 2) {
            $this->error('文件没有数据行。');

            return self::FAILURE;
        }

        $headers = array_map(fn ($value) => trim((string) $value), array_shift($rows));
        $index = $this->headerIndex($headers);
        $required = ['nickname', 'platform', 'account_id', 'wechat', 'phone'];
        $missing = array_filter($required, fn (string $field) => ! isset($index[$field]));
        if ($missing !== []) {
            $this->error('缺少必要列：'.implode(', ', $missing));
            $this->line('识别到的表头：'.implode(' | ', array_slice($headers, 0, 8)));

            return self::FAILURE;
        }

        $platformNames = collect($dictionary->platforms())->pluck('code', 'name')->all();
        $knownTypes = $dictionary->typeCodes();
        $dryRun = (bool) $this->option('dry-run');

        $valid = 0;
        $duplicated = 0;
        $invalid = 0;
        $created = 0;
        $seen = [];
        $report = [];

        foreach ($rows as $rowNumber => $row) {
            $line = $rowNumber + 2;
            $problem = null;

            $nickname = trim($this->cell($row, $index, 'nickname'));
            $platformName = $this->firstSegment(trim($this->cell($row, $index, 'platform')));
            $accountId = trim($this->cell($row, $index, 'account_id'));
            $wechat = trim($this->cell($row, $index, 'wechat'));
            $phoneRaw = trim($this->cell($row, $index, 'phone'));
            if (preg_match('/^\d+(?:\.\d+)?[Ee]\+?\d+$/', $phoneRaw)) {
                $phoneRaw = sprintf('%.0f', (float) $phoneRaw);
            }
            $phone = preg_replace('/\D+/', '', $phoneRaw) ?? '';
            $typeRaw = trim($this->cell($row, $index, 'types'));
            $genderRaw = trim($this->cell($row, $index, 'gender'));

            if ($nickname === '' || $platformName === '' || $accountId === '') {
                $problem = '昵称/平台/达人ID 不能为空';
            } elseif (! isset($platformNames[$platformName])) {
                $problem = "未知平台：{$platformName}";
            } elseif ($wechat === '') {
                $problem = '达人微信不能为空';
            } elseif (! Validator::make(['phone' => $phone], ['phone' => ['required', 'regex:/^1[3-9]\d{9}$/']])->passes()) {
                $problem = '手机号格式不正确';
            }

            $typeNames = $typeRaw === '' ? [] : (preg_split('/[\/、,，|]/u', $typeRaw) ?: []);
            $typeCodes = [];
            $unknownTypes = [];
            foreach ($typeNames as $typeName) {
                $typeName = trim($typeName);
                if ($typeName === '') {
                    continue;
                }
                $code = $this->typeAliases[$typeName] ?? null;
                if ($code !== null && in_array($code, $knownTypes, true)) {
                    $typeCodes[] = $code;
                } else {
                    $unknownTypes[] = $typeName;
                }
            }
            if ($problem === null && $unknownTypes !== []) {
                $problem = '未知达人类型：'.implode('/', array_unique($unknownTypes));
            }

            $platformCode = $problem === null ? $platformNames[$platformName] : null;
            $fingerprint = $platformCode === null ? null : $dictionary->fingerprint($platformCode, $accountId);

            if ($problem === null && $fingerprint !== null) {
                if (isset($seen[$fingerprint]) || TalentAccount::query()->where('account_fingerprint', $fingerprint)->exists()) {
                    $duplicated++;
                    $report[] = [$line, $nickname, $platformName, $accountId, '重复账号，已跳过'];

                    continue;
                }
            }

            if ($problem !== null) {
                $invalid++;
                $report[] = [$line, $nickname ?: '—', $platformName ?: '—', $accountId ?: '—', $problem];

                continue;
            }

            $valid++;
            $seen[$fingerprint] = true;

            if ($dryRun) {
                continue;
            }

            try {
                DB::transaction(function () use ($nickname, $platformCode, $accountId, $wechat, $phone, $genderRaw, $typeCodes, $campusId, $fingerprint, $row, $index): void {
                    $followers = $this->count($this->cell($row, $index, 'followers'));
                    $likes = $this->count($this->cell($row, $index, 'likes'));
                    $collects = $this->count($this->cell($row, $index, 'collects'));

                    $profile = TalentProfile::query()->create([
                        'campus_id' => $campusId,
                        'source' => 'import',
                        'display_name' => $nickname,
                        'gender' => match ($genderRaw) {
                            '男' => 'male',
                            '女' => 'female',
                            '机构' => 'org',
                            default => 'unknown',
                        },
                        'primary_platform_code' => $platformCode,
                        'wechat_encrypted' => $wechat,
                        'phone_encrypted' => $phone,
                        'status' => TalentProfile::STATUS_ACTIVE,
                        'follower_count' => $followers,
                        'like_count' => $likes,
                        'collect_count' => $collects,
                    ]);

                    TalentAccount::query()->create([
                        'talent_profile_id' => $profile->id,
                        'platform_code' => $platformCode,
                        'account_nickname' => $nickname,
                        'account_id' => $accountId,
                        'homepage_url' => $this->nullable($this->cell($row, $index, 'homepage')),
                        'follower_count' => $followers,
                        'like_count' => $likes,
                        'collect_count' => $collects,
                        'is_primary' => true,
                        'status' => 'active',
                        'account_fingerprint' => $fingerprint,
                    ]);

                    foreach (array_unique($typeCodes) as $typeCode) {
                        TalentProfileType::query()->create([
                            'talent_profile_id' => $profile->id,
                            'type_code' => $typeCode,
                        ]);
                    }
                });
                $created++;
            } catch (Throwable $exception) {
                $invalid++;
                $report[] = [$line, $nickname, $platformName, $accountId, '写入失败：'.$exception->getMessage()];
            }
        }

        if ($report !== []) {
            $this->table(['行号', '达人昵称', '平台', '达人ID', '问题'], array_slice($report, 0, 50));
            if (count($report) > 50) {
                $this->warn('仅展示前 50 条问题，共 '.count($report).' 条。');
            }
        }

        $this->info(sprintf(
            '%s完成：有效 %d，写入 %d，重复 %d，异常 %d。',
            $dryRun ? '[dry-run] ' : '',
            $valid,
            $created,
            $duplicated,
            $invalid,
        ));

        return $invalid > 0 && ! $dryRun ? self::FAILURE : self::SUCCESS;
    }

    private function resolveCampus(): ?int
    {
        $value = $this->option('campus');
        if ($value === null || $value === '') {
            return null;
        }
        $campus = Campus::query()
            ->where('id', (int) $value)
            ->orWhere('code', (string) $value)
            ->first();

        return $campus?->id;
    }

    /**
     * @return list<list<string>>
     */
    private function readRows(string $file): array
    {
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (in_array($extension, ['csv', 'tsv'], true)) {
            return $this->readCsv($file, $extension === 'tsv' ? "\t" : ',');
        }

        return $this->readXlsx($file);
    }

    /**
     * @return list<list<string>>
     */
    private function readCsv(string $file, string $delimiter): array
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('无法打开 CSV 文件。');
        }
        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = array_map(fn ($value) => (string) $value, $row);
        }
        fclose($handle);

        return $rows;
    }

    /**
     * 直接读取 xlsx（zip + xml），避免为一次性导入引入额外依赖。
     *
     * @return list<list<string>>
     */
    private function readXlsx(string $file): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            throw new \RuntimeException('无法打开 xlsx 文件。');
        }

        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sharedDom = new \DOMDocument;
            if ($sharedDom->loadXML($sharedXml, LIBXML_NONET)) {
                $sharedXPath = new \DOMXPath($sharedDom);
                $sharedXPath->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                foreach ($sharedXPath->query('//m:si') as $si) {
                    $text = '';
                    foreach ($sharedXPath->query('.//m:t', $si) as $t) {
                        $text .= $t->textContent;
                    }
                    $shared[] = $text;
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_starts_with($name, 'xl/worksheets/') && str_ends_with($name, '.xml')) {
                    $sheetXml = $zip->getFromName($name);
                    break;
                }
            }
        }
        $zip->close();
        if ($sheetXml === false) {
            throw new \RuntimeException('xlsx 中未找到工作表。');
        }

        $dom = new \DOMDocument;
        if (! $dom->loadXML($sheetXml, LIBXML_NONET)) {
            throw new \RuntimeException('工作表 XML 解析失败。');
        }
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $rows = [];
        foreach ($xpath->query('//m:sheetData/m:row') as $rowNode) {
            $cells = [];
            foreach ($xpath->query('m:c', $rowNode) as $cell) {
                $reference = $cell->getAttribute('r');
                $column = $this->columnIndex(preg_replace('/\d+/', '', $reference) ?? 'A');
                $type = $cell->getAttribute('t');
                $value = '';
                if ($type === 's') {
                    $sharedIndex = (int) ($xpath->query('m:v', $cell)->item(0)?->textContent ?? 0);
                    $value = $shared[$sharedIndex] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = $xpath->query('.//m:t', $cell)->item(0)?->textContent ?? '';
                } else {
                    $value = $xpath->query('m:v', $cell)->item(0)?->textContent ?? '';
                }
                $cells[$column] = $value;
            }
            if ($cells === [] || trim(implode('', $cells)) === '') {
                continue;
            }
            $max = max(array_keys($cells));
            $line = [];
            for ($i = 0; $i <= $max; $i++) {
                $line[] = $cells[$i] ?? '';
            }
            $rows[] = $line;
        }

        return $rows;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split(strtoupper($letters)) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    private function headerIndex(array $headers): array
    {
        $map = [
            'nickname' => ['达人昵称', '昵称'],
            'platform' => ['主营平台'],
            'account_id' => ['达人ID', '达人 ID', '账号ID'],
            'types' => ['达人类型'],
            'gender' => ['达人性别', '性别'],
            'homepage' => ['主页链接', '主页'],
            'followers' => ['粉丝数量', '粉丝数'],
            'likes' => ['点赞数量', '点赞数'],
            'collects' => ['收藏数量', '收藏数'],
            'wechat' => ['达人微信号', '达人微信', '微信'],
            'phone' => ['达人手机号码', '达人手机', '手机号'],
        ];

        $result = [];
        foreach ($map as $field => $labels) {
            foreach ($headers as $index => $header) {
                foreach ($labels as $label) {
                    if (str_contains($header, $label)) {
                        $result[$field] = $index;

                        continue 3;
                    }
                }
            }
        }

        return $result;
    }

    /**
     * @param  list<string>  $row
     * @param  array<string, int>  $index
     */
    private function cell(array $row, array $index, string $field): string
    {
        return isset($index[$field]) ? (string) ($row[$index[$field]] ?? '') : '';
    }

    private function firstSegment(string $value): string
    {
        $parts = preg_split('/[\/、,，|]/u', $value) ?: [];

        return trim((string) ($parts[0] ?? $value));
    }

    private function count(string $value): int
    {
        $value = str_replace([',', '，', ' '], '', trim($value));
        if (preg_match('/^\d+(?:\.\d+)?[Ee]\+?\d+$/', $value)) {
            $value = sprintf('%.0f', (float) $value);
        }
        if (! preg_match('/^(\d+(?:\.\d+)?)(万|w|W)?$/u', $value, $matches)) {
            return 0;
        }
        $number = (float) $matches[1];
        if (($matches[2] ?? '') !== '') {
            $number *= 10000;
        }

        return max(0, (int) round($number));
    }

    private function nullable(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
