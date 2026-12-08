<?php

namespace App\Modules\Store\Services;

use App\Common\Support\XlsxSpreadsheet;
use App\Models\User;
use App\Modules\Auth\Services\PhoneVerificationService;
use App\Modules\Campus\Models\Campus;
use App\Modules\Store\Models\Store;
use App\Modules\Store\Models\StoreMember;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 后台批量建店：按表格创建门店，并把店主、店长绑定到对应账号。
 */
class StoreBulkImportService
{
    public const HEADERS = [
        '门店名称', '店主手机号', '店长手机号', '联系电话', '所属校区',
        '门店地址', '营业时间', '门店简介', '配送范围(米)',
        '起送金额(元)', '配送费(元)', '餐盒费(元)', '平台抽成(%)',
    ];

    private const WIDTHS = [24, 16, 26, 16, 22, 34, 20, 40, 14, 12, 12, 12, 12];

    private const MAX_ROWS = 200;

    public function __construct(
        private readonly PhoneVerificationService $phones,
        private readonly StoreSettingsService $storeSettings,
    ) {}

    public function template(): string
    {
        return XlsxSpreadsheet::write([
            ['name' => '批量建店', 'rows' => [self::HEADERS], 'widths' => self::WIDTHS],
            ['name' => '填写示例', 'rows' => [self::HEADERS, $this->exampleRow()], 'widths' => self::WIDTHS],
            ['name' => '填写说明', 'rows' => $this->instructions(), 'widths' => [22, 90]],
        ]);
    }

    /** CSV 模板：单表结构，只保留表头与示例行。 */
    public function templateCsv(): string
    {
        return XlsxSpreadsheet::writeCsv([self::HEADERS, $this->exampleRow()]);
    }

    /** @return array<int,string> */
    private function exampleRow(): array
    {
        return [
            '拾光零食铺（示例）', '13800138000', '13800138001,13800138002', '0797-1234567', '赣州职业技术学院',
            '西区二食堂旁 1 号铺', '09:00-12:00,14:00-21:00', '校园零食与饮品', '3000',
            '10', '2', '0.5', '5',
        ];
    }

    /**
     * @param  array{allowed_campus_ids:array<int,int>,default_campus_id:int}|null  $campusScope  代理账号的校区范围；平台管理员传 null
     * @return array{created_count:int,failed_count:int,errors:array<int,array{row:int,message:string}>,items:array<int,array{id:string,name:string,owner_phone:string,manager_count:int}>}
     */
    public function import(UploadedFile $file, int $adminId, ?array $campusScope = null): array
    {
        $rows = XlsxSpreadsheet::read($file);
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => ['表格中没有可导入的数据，请按模板填写后重试。']]);
        }
        $headers = array_keys($rows[0]);
        foreach (['门店名称', '店主手机号'] as $required) {
            if (! in_array($required, $headers, true)) {
                throw ValidationException::withMessages(['file' => ["模板缺少“{$required}”列，请下载最新模板填写。"]]);
            }
        }
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => ['单次最多导入 '.self::MAX_ROWS.' 家门店，请分批导入。']]);
        }

        $items = [];
        $errors = [];
        foreach ($rows as $index => $row) {
            $rowNumber = (int) ($row['_row'] ?? $index + 2);
            try {
                $store = DB::transaction(fn (): Store => $this->createStore($row, $adminId, $campusScope));
                $items[] = [
                    'id' => $store->public_id,
                    'name' => $store->name,
                    'owner_phone' => (string) $store->owner()->value('phone'),
                    'manager_count' => StoreMember::query()
                        ->where('store_id', $store->id)
                        ->where('role', StoreMember::ROLE_MANAGER)
                        ->where('status', 'active')
                        ->count(),
                ];
            } catch (ValidationException $exception) {
                $errors[] = ['row' => $rowNumber, 'message' => (string) (collect($exception->errors())->flatten()->first() ?: '数据校验失败。')];
            } catch (Throwable $exception) {
                report($exception);
                $errors[] = ['row' => $rowNumber, 'message' => '建店失败：'.$exception->getMessage()];
            }
        }

        return [
            'created_count' => count($items),
            'failed_count' => count($errors),
            'errors' => $errors,
            'items' => $items,
        ];
    }

    /** @param array<string,string> $row @param array{allowed_campus_ids:array<int,int>,default_campus_id:int}|null $campusScope */
    private function createStore(array $row, int $adminId, ?array $campusScope): Store
    {
        $name = $this->text($row, ['门店名称']);
        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            throw ValidationException::withMessages(['name' => ['门店名称需为 2-80 个字符。']]);
        }

        $ownerPhone = $this->phone($this->text($row, ['店主手机号']));
        if ($ownerPhone === null || ! preg_match('/^1[3-9]\d{9}$/', $ownerPhone)) {
            throw ValidationException::withMessages(['owner_phone' => ['店主手机号格式不正确。']]);
        }
        $owner = $this->activeUser($ownerPhone);
        if ($owner === null) {
            throw ValidationException::withMessages(['owner_phone' => ["店主手机号 {$ownerPhone} 未找到可用账号，请先让对方注册。"]]);
        }

        $contactPhone = $this->phone($this->text($row, ['联系电话'])) ?? $ownerPhone;
        if (! preg_match('/^1[3-9]\d{9}$|^0\d{2,3}-?\d{7,8}$/', $contactPhone)) {
            throw ValidationException::withMessages(['contact_phone' => ['联系电话格式不正确。']]);
        }

        $campusId = $this->resolveCampusId($this->text($row, ['所属校区']));
        if ($campusScope !== null) {
            if ($campusId === null) {
                $campusId = ((int) ($campusScope['default_campus_id'] ?? 0)) ?: null;
            }
            if ($campusId === null || ! in_array($campusId, $campusScope['allowed_campus_ids'], true)) {
                throw ValidationException::withMessages(['campus' => ['无权在该校区建店，请填写当前账号管理范围内的校区。']]);
            }
        }

        $exists = Store::query()
            ->withoutGlobalScope('campus_context')
            ->where('name', $name)
            ->when($campusId === null, fn ($query) => $query->whereNull('campus_id'), fn ($query) => $query->where('campus_id', $campusId))
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['name' => ["门店“{$name}”已存在，请勿重复导入。"]]);
        }
        $this->storeSettings->assertOwnerCanCreate($owner);

        $businessHours = $this->text($row, ['营业时间']);
        if (mb_strlen($businessHours) > 60) {
            throw ValidationException::withMessages(['business_hours' => ['营业时间不能超过 60 个字符。']]);
        }

        $store = Store::query()->create([
            'owner_user_id' => $owner->id,
            'campus_id' => $campusId,
            'name' => $name,
            'contact_phone' => $contactPhone,
            'address' => $this->nullable($this->text($row, ['门店地址']), 255),
            'business_hours' => $this->nullable($businessHours, 60),
            'description' => $this->nullable($this->text($row, ['门店简介']), 500),
            'status' => Store::STATUS_ACTIVE,
            'business_status' => 'open',
            'commission_rate_bps' => $this->percentBps($row),
            'min_order_amount' => $this->yuanToCents($row, '起送金额(元)', 0, 10000000),
            'shipping_fee_amount' => $this->yuanToCents($row, '配送费(元)', 0, 100000),
            'package_fee_amount' => $this->yuanToCents($row, '餐盒费(元)', 0, 100000),
            'delivery_radius_meters' => $this->radius($row),
            'applied_at' => now(),
            'reviewed_at' => now(),
            'reviewed_by_admin_id' => $adminId,
        ]);

        StoreMember::query()->create([
            'store_id' => $store->id,
            'user_id' => $owner->id,
            'role' => StoreMember::ROLE_OWNER,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        foreach ($this->managerPhones($row) as $managerPhone) {
            if ($managerPhone === $ownerPhone) {
                continue;
            }
            $manager = $this->activeUser($managerPhone);
            if ($manager === null) {
                throw ValidationException::withMessages(['manager_phone' => ["店长手机号 {$managerPhone} 未找到可用账号，请先让对方注册。"]]);
            }
            StoreMember::query()->updateOrCreate(
                ['store_id' => $store->id, 'user_id' => $manager->id],
                ['role' => StoreMember::ROLE_MANAGER, 'status' => 'active', 'joined_at' => now()],
            );
        }

        return $store;
    }

    private function activeUser(string $phone): ?User
    {
        $user = User::query()
            ->withoutGlobalScope('admin_campus')
            ->where('phone_hash', $this->phones->phoneHash($phone))
            ->first();

        return $user !== null && $user->status === 'active' ? $user : null;
    }

    private function resolveCampusId(string $value): ?int
    {
        if ($value === '') {
            return null;
        }
        $campus = Campus::query()->where('public_id', $value)->first();
        if ($campus === null) {
            $matches = Campus::query()->where('name', $value)->limit(2)->get();
            if ($matches->count() > 1) {
                throw ValidationException::withMessages(['campus' => ["校区“{$value}”匹配到多个结果，请改用校区 ID。"]]);
            }
            $campus = $matches->first();
        }
        if ($campus === null) {
            throw ValidationException::withMessages(['campus' => ["未找到校区“{$value}”，请检查名称或改用校区 ID。"]]);
        }
        if ($campus->status !== 'active') {
            throw ValidationException::withMessages(['campus' => ["校区“{$campus->name}”未开通，不能建店。"]]);
        }

        return (int) $campus->id;
    }

    /** @param array<string,string> $row @return array<int,string> */
    private function managerPhones(array $row): array
    {
        $raw = $this->text($row, ['店长手机号']);
        if ($raw === '') {
            return [];
        }
        $phones = [];
        foreach (preg_split('/[,，、;；\s]+/u', $raw) ?: [] as $part) {
            $phone = $this->phone($part);
            if ($phone === null) {
                continue;
            }
            if (! preg_match('/^1[3-9]\d{9}$/', $phone)) {
                throw ValidationException::withMessages(['manager_phone' => ["店长手机号“{$phone}”格式不正确，多个号码请用逗号分隔。"]]);
            }
            $phones[$phone] = $phone;
        }
        if ($phones === []) {
            throw ValidationException::withMessages(['manager_phone' => ['店长手机号格式不正确，多个号码请用逗号分隔。']]);
        }

        return array_values($phones);
    }

    private function phone(string $value): ?string
    {
        $value = trim(str_replace([' ', '　'], '', $value));

        return $value === '' ? null : $value;
    }

    private function radius(array $row): int
    {
        $raw = $this->text($row, ['配送范围(米)']);
        if ($raw === '') {
            return 3000;
        }
        if (! is_numeric($raw)) {
            throw ValidationException::withMessages(['delivery_radius_meters' => ['配送范围需填写数字，0 表示不限。']]);
        }
        $radius = (int) round((float) $raw);

        return max(0, min(50000, $radius));
    }

    private function percentBps(array $row): int
    {
        $raw = $this->text($row, ['平台抽成(%)']);
        if ($raw === '') {
            return 500;
        }
        if (! is_numeric($raw)) {
            throw ValidationException::withMessages(['commission_rate_bps' => ['平台抽成需填写百分比数字，例如 5 表示 5%。']]);
        }
        $bps = (int) round((float) $raw * 100);

        return max(0, min(5000, $bps));
    }

    private function yuanToCents(array $row, string $header, int $min, int $max): int
    {
        $raw = $this->text($row, [$header]);
        if ($raw === '') {
            return 0;
        }
        if (! is_numeric($raw)) {
            throw ValidationException::withMessages(['amount' => ["{$header}需填写数字。"]]);
        }
        $cents = (int) round((float) $raw * 100);

        return max($min, min($max, $cents));
    }

    /** @param array<string,string> $row @param array<int,string> $headers */
    private function text(array $row, array $headers): string
    {
        foreach ($headers as $header) {
            if (array_key_exists($header, $row)) {
                return trim((string) $row[$header]);
            }
        }

        return '';
    }

    private function nullable(string $value, int $max): ?string
    {
        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /** @return array<int,array<int,string>> */
    private function instructions(): array
    {
        return [
            ['门店名称', '必填，2-80 个字符；同一校区内不可重名。'],
            ['店主手机号', '必填，必须是平台已注册且状态正常的用户；该用户会成为门店店主。'],
            ['店长手机号', '可选，必须是已注册且状态正常的用户；多个号码用英文逗号分隔，绑定为店长角色。'],
            ['联系电话', '选填，手机号或座机号；留空时使用店主手机号。'],
            ['所属校区', '选填，填写校区名称或校区 ID；校区/区域代理账号留空时默认当前校区，且只能填写本校管理范围内的校区。'],
            ['门店地址', '选填，最多 255 个字符。'],
            ['营业时间', '选填，最多 60 个字符，支持多时段，例如 09:00-12:00,14:00-21:00。'],
            ['门店简介', '选填，最多 500 个字符。'],
            ['配送范围(米)', '选填，100-50000；填 0 表示不限配送范围；留空默认 3000。'],
            ['起送金额(元)', '选填，单位元，留空默认 0。'],
            ['配送费(元)', '选填，单位元，留空默认 0。'],
            ['餐盒费(元)', '选填，单位元，留空默认 0。'],
            ['平台抽成(%)', '选填，例如 5 表示 5%；留空默认 5%，范围 0-50。'],
            ['导入结果', '每行独立处理；失败行不影响其他行，可按错误提示修正后重新导入失败行。'],
            ['门店状态', '导入成功后门店直接为“营业中”，可在门店列表中继续编辑或暂停。'],
        ];
    }
}
