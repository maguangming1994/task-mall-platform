<?php

namespace App\Modules\Robot\Services;

use App\Modules\Robot\Exceptions\XpRobotException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class XpRobotClient
{
    public function __construct(private readonly XpRobotSettingsService $settings) {}

    /** @return array{items:array<int,mixed>,total:int,online_count:int} */
    public function devices(?string $status = null): array
    {
        $data = $this->request('GET', '/api/tenant/devices', array_filter([
            'status' => $status,
        ], fn (?string $value): bool => filled($value)));
        $items = $this->listData($data, ['devices']);

        return [
            'items' => $items,
            'total' => (int) ($data['total'] ?? count($items)),
            'online_count' => (int) ($data['online_count'] ?? 0),
        ];
    }

    /** @return array{items:array<int,mixed>} */
    public function accounts(string $deviceId, bool $forceRealtime = false): array
    {
        $data = $this->request('GET', '/api/wx/accounts', array_filter([
            'device_id' => $deviceId,
            'force_realtime' => $forceRealtime ? 'true' : null,
            'timeout' => 30000,
        ], fn (mixed $value): bool => $value !== null));

        return ['items' => $this->listData($data, ['accounts', 'wx_accounts'])];
    }

    /** @return array{items:array<int,mixed>} */
    public function groups(string $deviceId, string $wxid, bool $forceRealtime = false): array
    {
        $data = $this->request('GET', '/api/wx/groups/realtime', [
            'device_id' => $deviceId,
            'wxid' => $wxid,
            'timeout' => 30000,
            'force_realtime' => $forceRealtime ? 'true' : 'false',
        ]);

        return ['items' => $this->listData($data, ['groups'])];
    }

    /** @return array<string, mixed> */
    public function sendGroupText(string $deviceId, string $wxid, string $groupId, string $message): array
    {
        return $this->request('POST', '/api/msg/send-group', body: [
            'device_id' => $deviceId,
            'wxid' => $wxid,
            'group_id' => $groupId,
            'msg_type' => 'text',
            'message' => $message,
            'timeout' => 30000,
        ]);
    }

    /**
     * 发送群图片：XP 无独立上传接口，message 传公网可访问的图片 URL（或设备本地路径）。
     *
     * @return array<string, mixed>
     */
    public function sendGroupImage(string $deviceId, string $wxid, string $groupId, string $imageUrl): array
    {
        return $this->request('POST', '/api/msg/send-group', body: [
            'device_id' => $deviceId,
            'wxid' => $wxid,
            'group_id' => $groupId,
            'msg_type' => 'image',
            'message' => $imageUrl,
            'timeout' => 60000,
        ]);
    }

    /**
     * 发送链接卡片到群（个人微信 / 企业微信 / QQ 通用）。
     *
     * @param  array{link_url:string,title:string,desc?:string|null,image_url?:string|null,conversation_id?:string|null}  $fields
     * @return array<string, mixed>
     */
    public function sendGroupLinkCard(string $deviceId, string $wxid, string $groupId, array $fields): array
    {
        $body = [
            'device_id' => $deviceId,
            'wxid' => $wxid,
            'group_id' => $groupId,
            'link_url' => $fields['link_url'],
            'title' => $fields['title'],
            'timeout' => 30000,
        ];
        foreach (['desc', 'image_url', 'conversation_id'] as $optional) {
            if (filled($fields[$optional] ?? null)) {
                $body[$optional] = $fields[$optional];
            }
        }

        return $this->request('POST', '/api/msg/send-link-card', body: $body);
    }

    /**
     * 发送朋友圈：仅个人微信支持，正文与图片至少提供一项。
     *
     * @param  array<int, string>  $images
     * @return array<string, mixed>
     */
    public function sendMoment(string $wxid, ?string $text, array $images = [], ?string $deviceId = null): array
    {
        $body = ['wxid' => $wxid];
        if (filled($deviceId)) {
            // 同一微信号挂在多台设备时必须显式指定设备，否则 XP 只会取第一个匹配。
            $body['device_id'] = $deviceId;
        }
        $text = trim((string) $text);
        if ($text !== '') {
            $body['text'] = $text;
        }
        $images = collect($images)
            ->map(function (mixed $url): string {
                $url = trim((string) $url);
                $host = parse_url($url, PHP_URL_HOST);
                if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https'
                    && is_string($host)
                    && preg_match('/^[a-z0-9-]+\.cos\.[a-z0-9-]+\.myqcloud\.com$/i', $host) === 1) {
                    // 部分 XP 设备无法与腾讯云 COS 完成 TLS 握手，仅对 COS 发圈图片使用同路径 HTTP。
                    return substr_replace($url, 'http', 0, 5);
                }

                return $url;
            })
            ->filter(fn (string $url): bool => $url !== '')
            ->unique()
            ->take(9)
            ->values()
            ->all();
        if ($images !== []) {
            $body['images'] = $images;
        }

        // 朋友圈包含图片上传，给设备留足回执时间，避免误判为结果未知。
        return $this->request('POST', '/api/wx/moments', body: $body, timeoutSeconds: 90);
    }

    /** @return array<string, mixed> */
    public function momentsMine(string $deviceId, string $wxid, int $limit = 20, int $offset = 0): array
    {
        return $this->request('GET', '/api/wx/moments/mine', [
            'device_id' => $deviceId,
            'wxid' => $wxid,
            'limit' => max(1, min(100, $limit)),
            'offset' => max(0, $offset),
        ]);
    }

    /** @return array<string, mixed> */
    public function deleteMoment(string $deviceId, string $wxid, string $snsId): array
    {
        return $this->request('DELETE', '/api/wx/moments/mine', body: [
            'device_id' => $deviceId,
            'wxid' => $wxid,
            'sns_id' => $snsId,
        ]);
    }

    /** @return array<string, mixed> */
    public function friends(string $deviceId, string $wxid, int $limit = 100, int $offset = 0, ?string $keyword = null): array
    {
        return $this->request('GET', '/api/wx/friends', array_filter([
            'device_id' => $deviceId,
            'wxid' => $wxid,
            'limit' => max(1, min(500, $limit)),
            'offset' => max(0, $offset),
            'keyword' => $keyword,
        ], fn (mixed $value): bool => filled($value)), timeoutSeconds: 60);
    }

    /** @return array<string, mixed> */
    public function friendRequests(string $deviceId, string $wxid, int $limit = 20, int $offset = 0): array
    {
        return $this->request('GET', '/api/wx/friends/requests', [
            'device_id' => $deviceId,
            'wxid' => $wxid,
            'limit' => max(1, min(100, $limit)),
            'offset' => max(0, $offset),
        ], timeoutSeconds: 60);
    }

    /** @return array<string, mixed> */
    public function acceptFriend(string $deviceId, string $wxid, string $encryptTalker): array
    {
        return $this->request('POST', '/api/wx/friends/accept', body: [
            'device_id' => $deviceId,
            'wxid' => $wxid,
            'encrypt_talker' => $encryptTalker,
        ]);
    }

    /** @return array<string, mixed> */
    public function friendFunnels(string $deviceId, string $wxid): array
    {
        return $this->request('GET', '/api/wx/friend-funnels', [
            'device_id' => $deviceId,
            'wxid' => $wxid,
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function createFriendFunnel(array $body): array
    {
        return $this->request('POST', '/api/wx/friend-funnels', body: $body);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function updateFriendFunnel(array $body): array
    {
        return $this->request('PUT', '/api/wx/friend-funnels/update', body: $body);
    }

    /** @return array<string, mixed> */
    public function deleteFriendFunnel(string $id, string $deviceId, string $wxid): array
    {
        return $this->request('DELETE', '/api/wx/friend-funnels/delete', body: [
            'id' => $id,
            'device_id' => $deviceId,
            'wxid' => $wxid,
        ]);
    }

    /** @return array<string, mixed> */
    public function friendFunnelRuns(string $deviceId, string $wxid, ?string $ruleId = null, int $limit = 20, int $offset = 0): array
    {
        return $this->request('GET', '/api/wx/friend-funnels/runs', array_filter([
            'device_id' => $deviceId,
            'wxid' => $wxid,
            'rule_id' => $ruleId,
            'limit' => max(1, min(100, $limit)),
            'offset' => max(0, $offset),
        ], fn (mixed $value): bool => filled($value)));
    }

    /**
     * 私聊文本：group_id 传好友 wxid，也可以用 to_user 指定收件人。
     *
     * @return array<string, mixed>
     */
    public function sendPrivateText(?string $deviceId, string $wxid, string $toUser, string $message): array
    {
        $body = [
            'wxid' => $wxid,
            'to_user' => $toUser,
            'msg_type' => 'text',
            'message' => $message,
            'timeout' => 30000,
        ];
        if (filled($deviceId)) {
            $body['device_id'] = $deviceId;
        }

        return $this->request('POST', '/api/msg/send-group', body: $body);
    }

    /** @return array<string, mixed> */
    public function messageStatus(string $cmdId): array
    {
        return $this->request('GET', '/api/msg/request/status', ['cmd_id' => $cmdId]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $query = [], array $body = [], ?int $timeoutSeconds = null): array
    {
        $apiKey = $this->settings->apiKey();
        $pending = Http::baseUrl(rtrim((string) config('services.xp.base_url'), '/'))
            ->withHeader('X-API-Key', $apiKey)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(max(5, $timeoutSeconds ?? (int) config('services.xp.timeout_seconds', 35)));

        try {
            $response = match ($method) {
                'GET' => $pending->get($path, $query),
                'PUT' => $pending->put($path, $body),
                'DELETE' => $pending->delete($path, $body),
                default => $pending->post($path, $body),
            };
        } catch (ConnectionException $exception) {
            throw new XpRobotException(
                'XP 服务暂时无法连接；如为发送请求，结果可能已受理，请通过本地记录刷新状态。',
                true,
                $exception,
            );
        }

        $payload = $response->json();
        $rejected = $response->failed()
            || ! is_array($payload)
            || (array_key_exists('code', $payload) && (int) $payload['code'] !== 200);
        if ($rejected) {
            $detail = is_array($payload)
                ? trim((string) ($payload['msg'] ?? $payload['message'] ?? ''))
                : '';
            $errorData = is_array($payload) && is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $nativeReason = trim((string) ($errorData['native_fallback_reason'] ?? ''));
            if ($nativeReason !== '') {
                $detail .= ($detail !== '' ? ' / ' : '').$nativeReason;
            }
            $detail = str_replace($apiKey, '***', $detail);
            // 设备已明确返回图片错误，不再把这类 5xx 误标为“结果未知”。
            $indeterminate = $response->serverError()
                && ! str_contains(strtolower($detail), 'image download failed')
                && ! str_contains(strtolower($detail), 'images required');
            $code = is_array($payload) ? ($payload['code'] ?? null) : null;
            $message = $indeterminate
                ? 'XP 服务暂时不可用；如为发送请求，结果可能已受理，请通过本地记录刷新状态。'
                : 'XP 服务请求失败，请检查 API Key、设备、账号与群参数。';
            if ($detail !== '') {
                $message .= '（'.$detail.'）';
            } elseif ($code !== null) {
                $message .= '（错误码 '.$code.'）';
            } elseif ($response->status() >= 400) {
                $message .= '（HTTP '.$response->status().'）';
            }
            throw new XpRobotException($message, $indeterminate);
        }

        $data = $payload['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $keys
     * @return array<int, mixed>
     */
    private function listData(array $data, array $keys): array
    {
        if (array_is_list($data)) {
            return array_values($data);
        }
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                return array_values($data[$key]);
            }
        }

        return [];
    }
}
