<?php

namespace App\Modules\CampusAddress\Services;

use App\Models\User;
use App\Modules\Account\Models\UserAddress;
use App\Modules\Campus\Models\Campus;
use App\Modules\CampusAddress\Models\CampusAddressNode;
use App\Modules\CampusAddress\Models\CampusAddressSetting;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CampusAddressService
{
    public function settings(?int $campusId): CampusAddressSetting
    {
        if ($campusId === null) {
            return new CampusAddressSetting([
                'address_mode' => 'default', 'delivery_fee_mode' => 'default', 'runner_fee_mode' => 'default',
            ]);
        }

        return CampusAddressSetting::query()->firstOrNew(['campus_id' => $campusId], [
            'address_mode' => 'default', 'delivery_fee_mode' => 'default', 'runner_fee_mode' => 'default',
        ]);
    }

    public function publicConfig(User $user): array
    {
        $campusId = $user->campus_id !== null ? (int) $user->campus_id : null;
        $campus = $campusId !== null ? Campus::query()->find($campusId) : null;
        $settings = $this->settings($campusId);

        return [
            'campus' => $campus ? [
                'id' => $campus->public_id, 'name' => $campus->name, 'province' => $campus->province,
                'city' => $campus->city, 'district' => $campus->district,
            ] : null,
            'settings' => $this->presentSettings($settings),
            'requires_node' => $this->requiresNode($settings),
            'nodes' => $campusId !== null ? $this->tree($campusId, true) : [],
        ];
    }

    public function presentSettings(CampusAddressSetting $settings): array
    {
        return $settings->only(['address_mode', 'delivery_fee_mode', 'runner_fee_mode']);
    }

    public function tree(int $campusId, bool $activeOnly = false): array
    {
        $nodes = CampusAddressNode::query()->where('campus_id', $campusId)
            ->when($activeOnly, fn ($query) => $query->where('status', 'active')
                ->where(fn ($nested) => $nested->whereNull('parent_id')
                    ->orWhereHas('parent', fn ($parents) => $parents->where('status', 'active'))))
            ->orderBy('sort_order')->orderBy('name')->get();
        $grouped = [];
        foreach ($nodes as $node) {
            $grouped[(int) ($node->parent_id ?? 0)][] = $node;
        }
        $present = function (CampusAddressNode $node) use (&$present, &$grouped): array {
            return [
                ...$this->presentNode($node),
                'children' => array_map($present, $grouped[$node->id] ?? []),
            ];
        };

        return array_map($present, $grouped[0] ?? []);
    }

    public function presentNode(CampusAddressNode $node): array
    {
        return [
            'id' => $node->public_id, 'parent_id' => $node->parent?->public_id,
            'level' => $node->level, 'name' => $node->name, 'path' => $this->pathParts($node),
            'delivery_fee_cents' => $node->delivery_fee_cents, 'runner_fee_cents' => $node->runner_fee_cents,
            'status' => $node->status, 'sort_order' => $node->sort_order,
        ];
    }

    public function pathParts(CampusAddressNode $node): array
    {
        $node->loadMissing(['campus', 'parent']);
        $parts = [$node->campus?->name];
        if ($node->parent !== null) {
            $parts[] = $node->parent->name;
        }
        $parts[] = $node->name;

        return array_values(array_filter($parts, fn ($part) => is_string($part) && trim($part) !== ''));
    }

    public function path(CampusAddressNode $node): string
    {
        return implode(' ', $this->pathParts($node));
    }

    public function prepareAddress(User $user, array $data, ?UserAddress $current = null): array
    {
        $settings = $this->settings($user->campus_id !== null ? (int) $user->campus_id : null);
        $hasNodeInput = array_key_exists('campus_address_node_id', $data);
        $nodePublicId = $hasNodeInput ? $data['campus_address_node_id'] : $current?->campusAddressNode?->public_id;
        $node = $this->nodeForUser($user, $nodePublicId, $this->requiresNode($settings));
        $merged = $current !== null ? [...$current->only(['province', 'city', 'district', 'detail']), ...$data] : $data;

        if ($node !== null) {
            $data['campus_address_node_id'] = $node->id;
            $data['campus_address_path'] = $this->path($node);
            if ($settings->address_mode === 'specific') {
                $campus = $user->campus;
                $data['province'] = (string) ($campus?->province ?? $merged['province'] ?? '');
                $data['city'] = (string) ($campus?->city ?? $merged['city'] ?? '');
                $data['district'] = (string) ($campus?->district ?? $merged['district'] ?? '');
                $data['detail'] = (string) ($merged['detail'] ?? '');
            }
        } else {
            $data['campus_address_node_id'] = null;
            $data['campus_address_path'] = null;
        }

        $merged = [...$merged, ...$data];
        foreach (['province', 'city', 'district', 'detail'] as $field) {
            if (trim((string) ($merged[$field] ?? '')) === '' && ($settings->address_mode === 'default' || $field !== 'detail')) {
                throw ValidationException::withMessages([$field => ['请填写完整的收货地址。']]);
            }
            if (! array_key_exists($field, $data) && array_key_exists($field, $merged)) {
                $data[$field] = $merged[$field];
            }
        }

        return $data;
    }

    public function deliveryQuote(User $user, UserAddress $address): ?array
    {
        $settings = $this->settings($user->campus_id !== null ? (int) $user->campus_id : null);
        if ($settings->delivery_fee_mode !== 'specific') {
            return null;
        }
        $node = $this->nodeForAddress($user, $address);
        if ($node->delivery_fee_cents === null) {
            throw ValidationException::withMessages(['address_id' => ['当前地址尚未配置配送费，请联系校区管理员。']]);
        }

        return [
            'amount' => (int) $node->delivery_fee_cents,
            'groups' => [[
                'template_id' => null, 'template_version' => null, 'charge_type' => 'campus_address_delivery',
                'campus_address_node_id' => $node->public_id, 'campus_address_path' => $this->path($node),
                'base_amount' => (int) $node->delivery_fee_cents, 'remote_surcharge_amount' => 0,
                'free_shipping' => false, 'amount' => (int) $node->delivery_fee_cents,
            ]],
        ];
    }

    public function expressQuote(User $user, array $data): array
    {
        $settings = $this->settings($user->campus_id !== null ? (int) $user->campus_id : null);
        if ($settings->address_mode === 'default' && trim((string) ($data['deliver_building'] ?? '')) === '') {
            throw ValidationException::withMessages(['deliver_building' => ['请填写送达楼栋。']]);
        }
        $node = $this->nodeForUser($user, $data['campus_address_node_id'] ?? null, $this->requiresNode($settings));
        $delivery = 0;
        if ($settings->delivery_fee_mode === 'specific') {
            if ($node?->delivery_fee_cents === null) {
                throw ValidationException::withMessages(['campus_address_node_id' => ['当前地址尚未配置配送费。']]);
            }
            $delivery = (int) $node->delivery_fee_cents;
        }
        if ($settings->runner_fee_mode === 'specific') {
            if ($node?->runner_fee_cents === null) {
                throw ValidationException::withMessages(['campus_address_node_id' => ['当前地址尚未配置跑腿费。']]);
            }
            $runner = (int) $node->runner_fee_cents;
        } else {
            $runner = (int) ($data['reward_cents'] ?? 0);
            if ($runner < 100 || $runner > 10000) {
                throw ValidationException::withMessages(['reward_cents' => ['跑腿费需在 1 至 100 元之间。']]);
            }
        }

        $path = $node !== null ? $this->path($node) : null;
        if ($node !== null && $settings->address_mode === 'specific') {
            $data['deliver_building'] = $node->level === 3 ? $node->parent->name : $node->name;
            $detail = trim((string) ($data['deliver_address'] ?? ''));
            $data['deliver_address'] = $detail;
        }

        return [
            'data' => $data, 'node' => $node, 'path' => $path,
            'delivery_fee_cents' => $delivery, 'runner_fee_cents' => $runner,
            'total_cents' => $delivery + $runner,
            'snapshot' => [
                'node_id' => $node?->public_id, 'path' => $path,
                'address_mode' => $settings->address_mode, 'delivery_fee_mode' => $settings->delivery_fee_mode,
                'runner_fee_mode' => $settings->runner_fee_mode, 'delivery_fee_cents' => $delivery,
                'runner_fee_cents' => $runner,
            ],
        ];
    }

    public function nodeForUser(User $user, ?string $publicId, bool $required = false): ?CampusAddressNode
    {
        $publicId = trim((string) $publicId);
        if ($publicId === '') {
            if ($required) {
                throw ValidationException::withMessages(['campus_address_node_id' => ['请选择校区楼栋或点位。']]);
            }

            return null;
        }
        if ($user->campus_id === null) {
            throw ValidationException::withMessages(['campus' => ['请先绑定学校。']]);
        }
        $node = CampusAddressNode::query()->where('public_id', $publicId)
            ->where('campus_id', $user->campus_id)->where('status', 'active')->first();
        if ($node === null || ($node->parent !== null && $node->parent->status !== 'active')) {
            throw ValidationException::withMessages(['campus_address_node_id' => ['所选地址不存在或已停用。']]);
        }

        return $node;
    }

    private function nodeForAddress(User $user, UserAddress $address): CampusAddressNode
    {
        $node = $address->campusAddressNode;
        if ($node === null || (int) $node->campus_id !== (int) $user->campus_id || $node->status !== 'active'
            || ($node->parent !== null && $node->parent->status !== 'active')) {
            throw ValidationException::withMessages(['address_id' => ['请编辑地址并选择有效的校区楼栋或点位。']]);
        }

        return $node;
    }

    private function requiresNode(CampusAddressSetting $settings): bool
    {
        return in_array('specific', [$settings->address_mode, $settings->delivery_fee_mode, $settings->runner_fee_mode], true);
    }
}
