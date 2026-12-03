<?php

namespace App\Modules\Community\Services;

use App\Models\User;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Ai\Support\AiScene;
use App\Modules\Auth\Models\UserIdentity;
use App\Modules\Auth\Services\WechatAccessTokenService;
use App\Modules\Community\Models\CommunityComment;
use App\Modules\Community\Models\CommunityContentSecurityLog;
use App\Modules\Community\Models\CommunityPost;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * 社区 UGC 内容安全检测。仅给出判定并记录检测日志，不直接改变业务状态。
 */
class CommunityContentSecurityService
{
    public const PASS = 'pass';

    public const REVIEW = 'review';

    public const BLOCK = 'block';

    public const SKIPPED = 'skipped';

    private const ENDPOINT = 'https://api.weixin.qq.com/wxa/msg_sec_check';

    public function __construct(
        private readonly WechatAccessTokenService $tokens,
        private readonly CommunityContentSecuritySettingsService $settings,
        private readonly AliyunContentSecurityClient $aliyun,
        private readonly AiGateway $ai,
    ) {}

    /**
     * @param  int  $scene  微信场景值：2=评论，3=论坛/社区帖子
     * @param  array<string,mixed>  $context
     * @return array{verdict:string,label:?int,source:string,provider:string,skip_reason:?string,record_id:int}
     */
    public function scanText(User $user, string $content, int $scene, array $context = []): array
    {
        $content = trim($content);
        $configuration = $this->settings->configuration();
        $provider = $configuration['provider'];
        $publicId = (string) Str::ulid();

        if ($content === '') {
            return $this->record($user, $content, $provider, $this->skipped('empty'), $context, $publicId);
        }
        if (! $configuration['enabled']) {
            return $this->record($user, $content, $provider, $this->skipped('disabled'), $context, $publicId);
        }
        if ($provider === 'aliyun') {
            if (! $configuration['configured']) {
                return $this->record($user, $content, $provider, $this->skipped('not-configured'), $context, $publicId);
            }
            try {
                $result = $this->aliyun->scan($configuration, $content, $publicId);
            } catch (Throwable $exception) {
                Log::warning('社区内容安全检测降级：阿里云接口不可用', ['reason' => $exception->getMessage()]);

                return $this->record($user, $content, $provider, $this->skipped('error'), $context, $publicId);
            }

            $result += ['label' => null, 'source' => 'aliyun'];

            return $this->record($user, $content, $provider, $this->applyAiReview($result, $content, $publicId, $user->id), $context, $publicId);
        }

        $result = $this->scanWechat($user, $content, $scene);

        return $this->record($user, $content, 'wechat', $result, $context, $publicId);
    }

    /**
     * 阿里云判定 review 时用 AI 做一次语义复核：
     * 默认只加严（记录 AI 标签、仍转人工）；开启 ai.content_moderation.auto_pass 后才允许直接放行。
     * AI 不可用时保持 review（fail-closed），绝不因复核失败而放行内容。
     *
     * @param  array<string,mixed>  $result
     * @return array<string,mixed>
     */
    private function applyAiReview(array $result, string $content, string $publicId, int $userId): array
    {
        if (($result['verdict'] ?? null) !== self::REVIEW || ! $this->ai->enabled(AiScene::CONTENT_MODERATION)) {
            return $result;
        }

        try {
            $judgement = $this->ai->classify(AiScene::CONTENT_MODERATION, $content, ['safe', 'risky'], [
                'user_id' => $userId,
                'subject_type' => 'community_content_security',
                'subject_id' => $publicId,
                'prompt_version' => 'moderation-v1',
            ]);
        } catch (Throwable $exception) {
            Log::warning('社区内容安全 AI 复核降级：保持人工审核', ['reason' => $exception->getMessage()]);

            return $result;
        }

        $result['risk_labels'] = [...($result['risk_labels'] ?? []), 'ai:'.$judgement['label']];
        $result['source'] = ($result['source'] ?? 'aliyun').'+ai';

        // 只有阿里云本身风险等级为 none/low 且 AI 判定 safe 时才允许自动放行，避免中风险内容被复核放宽。
        $aliyunRiskLevel = strtolower((string) ($result['risk_level'] ?? ''));
        if ($judgement['label'] === 'safe'
            && (bool) config('services.ai.content_moderation.auto_pass', false)
            && in_array($aliyunRiskLevel, ['none', 'low'], true)) {
            $result['verdict'] = self::PASS;
            $result['risk_level'] = 'none';
        }

        return $result;
    }

    /** @param array<int,int> $recordIds */
    public function linkToContent(array $recordIds, CommunityPost|CommunityComment $content, ?int $versionNo = null): void
    {
        if ($recordIds === []) {
            return;
        }
        CommunityContentSecurityLog::query()->whereIn('id', $recordIds)->update([
            'content_id' => $content->getKey(),
            'content_public_id' => $content->public_id,
            'content_version_no' => $versionNo,
        ]);
    }

    /** @return array<string,mixed> */
    private function scanWechat(User $user, string $content, int $scene): array
    {
        // 注意：provider_user_value 在 UserIdentity 模型里 encrypted cast，
        // 必须走模型属性访问（first()?->provider_user_value）才会自动解密；
        // 用 query()->value() 拿到的是加密后的密文，微信会返回 errcode=40003。
        $identity = UserIdentity::query()
            ->where('user_id', $user->id)
            ->where('provider', 'wechat_mini')
            ->orderByDesc('last_login_at')
            ->first();
        $openid = $identity?->provider_user_value;
        if (! is_string($openid) || $openid === '') {
            return $this->skipped('no-openid');
        }

        $startedAt = microtime(true);
        try {
            $response = Http::acceptJson()->timeout(8)
                ->withQueryParameters(['access_token' => $this->tokens->token('mini')])
                ->post(self::ENDPOINT, [
                    'version' => 2,
                    'openid' => $openid,
                    'scene' => $scene,
                    'content' => mb_substr($content, 0, 2500),
                ]);
        } catch (Throwable $exception) {
            Log::warning('社区内容安全检测降级：微信接口不可用', ['reason' => $exception->getMessage()]);

            return $this->skipped('error');
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            return $this->skipped('bad-response');
        }
        $responseTime = (int) round((microtime(true) - $startedAt) * 1000);
        $errcode = (int) ($payload['errcode'] ?? -1);
        $label = isset($payload['result']['label']) ? (int) $payload['result']['label'] : null;
        if ($errcode === 87014) {
            return $this->wechatResult(self::BLOCK, $label, $responseTime);
        }
        if ($errcode !== 0) {
            Log::warning('社区内容安全检测降级：微信返回错误码', [
                'errcode' => $errcode,
                'errmsg' => $payload['errmsg'] ?? null,
            ]);

            return $this->skipped('errcode-'.$errcode) + ['response_time_ms' => $responseTime];
        }

        $suggest = (string) ($payload['result']['suggest'] ?? self::PASS);
        $verdict = match ($suggest) {
            'risky' => self::BLOCK,
            'review' => self::REVIEW,
            default => self::PASS,
        };

        return $this->wechatResult($verdict, $label, $responseTime);
    }

    /** @return array<string,mixed> */
    private function wechatResult(string $verdict, ?int $label, int $responseTime): array
    {
        return [
            'verdict' => $verdict,
            'label' => $label,
            'source' => 'wechat',
            'risk_level' => $this->riskLevel($verdict),
            'risk_labels' => $label === null ? [] : [(string) $label],
            'request_id' => null,
            'response_time_ms' => $responseTime,
        ];
    }

    /** @return array{verdict:string,label:null,source:string,risk_level:null,risk_labels:array<int,string>,skip_reason:string} */
    private function skipped(string $source): array
    {
        return [
            'verdict' => self::SKIPPED,
            'label' => null,
            'source' => $source,
            'risk_level' => null,
            'risk_labels' => [],
            'skip_reason' => $source,
        ];
    }

    /**
     * @param  array<string,mixed>  $result
     * @param  array<string,mixed>  $context
     * @return array{verdict:string,label:?int,source:string,provider:string,skip_reason:?string,record_id:int}
     */
    private function record(User $user, string $content, string $provider, array $result, array $context, string $publicId): array
    {
        $log = CommunityContentSecurityLog::query()->create([
            'public_id' => $publicId,
            'campus_id' => $context['campus_id'] ?? $user->campus_id,
            'user_id' => $user->id,
            'content_type' => $context['content_type'] ?? 'post',
            'content_id' => $context['content_id'] ?? null,
            'content_public_id' => $context['content_public_id'] ?? null,
            'content_version_no' => $context['content_version_no'] ?? null,
            'content_field' => $context['content_field'] ?? 'content',
            'subject_snapshot' => $context['subject_snapshot'] ?? null,
            'content_snapshot' => $content,
            'content_hash' => hash('sha256', $content),
            'provider' => $provider,
            'verdict' => $result['verdict'],
            'risk_level' => $result['risk_level'] ?? $this->riskLevel($result['verdict']),
            'risk_labels' => $result['risk_labels'] ?? [],
            'skip_reason' => $result['skip_reason'] ?? null,
            'request_id' => $result['request_id'] ?? null,
            'response_time_ms' => $result['response_time_ms'] ?? null,
        ]);

        return [
            'verdict' => $result['verdict'],
            'label' => $result['label'] ?? null,
            'source' => $result['source'],
            'provider' => $provider,
            'skip_reason' => $result['skip_reason'] ?? null,
            'record_id' => $log->id,
        ];
    }

    private function riskLevel(string $verdict): ?string
    {
        return match ($verdict) {
            self::PASS => 'none',
            self::REVIEW => 'medium',
            self::BLOCK => 'high',
            default => null,
        };
    }
}
