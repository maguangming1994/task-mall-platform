<?php

namespace App\Modules\Distribution\Services;

use Illuminate\Validation\ValidationException;

class DistributionTokenService
{
    private const VERSION = 'D1';

    private const PAYLOAD_LENGTH = 27;

    private const SIGNATURE_LENGTH = 12;

    /** @return array{token:string,expires_at:int} */
    public function issue(int $sharerUserId, string $productType, int $productId, int $campusId): array
    {
        $expiresAt = now()->addDays(7)->timestamp;
        $payload = $this->payload($sharerUserId, $productType, $productId, $campusId, $expiresAt);

        return ['token' => $this->encode($payload), 'expires_at' => $expiresAt];
    }

    /** @return array{sharer_user_id:int,product_type:string,product_id:int,campus_id:int,expires_at:int} */
    public function decode(string $token): array
    {
        try {
            $binary = $this->decodeBase64($token);
            $expectedLength = self::PAYLOAD_LENGTH + self::SIGNATURE_LENGTH;
            if (strlen($binary) !== $expectedLength) {
                $this->invalid();
            }
            $payload = substr($binary, 0, self::PAYLOAD_LENGTH);
            $signature = substr($binary, self::PAYLOAD_LENGTH);
            if (substr($payload, 0, 2) !== self::VERSION || ! hash_equals($this->signature($payload), $signature)) {
                $this->invalid();
            }
            $type = $payload[2];
            if (! in_array($type, ['p', 's'], true)) {
                $this->invalid();
            }
            $data = unpack('Jsharer/Jproduct/Ncampus/Nexpires', substr($payload, 3));
            if (! is_array($data) || (int) $data['expires'] <= now()->timestamp) {
                $this->invalid();
            }

            return [
                'sharer_user_id' => (int) $data['sharer'],
                'product_type' => $type === 'p' ? 'platform' : 'store',
                'product_id' => (int) $data['product'],
                'campus_id' => (int) $data['campus'],
                'expires_at' => (int) $data['expires'],
            ];
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            $this->invalid();
        }
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function payload(int $sharerUserId, string $productType, int $productId, int $campusId, int $expiresAt): string
    {
        return self::VERSION.($productType === 'platform' ? 'p' : 's')
            .pack('J', $sharerUserId).pack('J', $productId)
            .pack('N', max(0, $campusId)).pack('N', $expiresAt);
    }

    private function encode(string $payload): string
    {
        return $this->base64($payload.$this->signature($payload));
    }

    private function signature(string $payload): string
    {
        return substr(hash_hmac('sha256', $payload, (string) config('app.key'), true), 0, self::SIGNATURE_LENGTH);
    }

    private function base64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function decodeBase64(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['share_token' => ['分销分享参数无效或已过期。']]);
    }
}
