<?php

namespace App\Modules\Notification\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    protected $fillable = ['user_id', 'circle_alerts', 'in_app_enabled', 'wechat_enabled', 'sms_enabled', 'marketing_subscribed', 'quiet_hours_start', 'quiet_hours_end'];

    public const CIRCLE_ALERTS = ['circle', 'announcement', 'task', 'interaction', 'material'];

    public function allowsCircleAlert(string $category, string $scene, array $data): bool
    {
        if ($category !== 'circle' && ! ($category === 'community' && isset($data['circle_id']))) {
            return true;
        }
        $key = match (true) {
            str_starts_with($scene, 'circle_announcement_') => 'announcement',
            str_starts_with($scene, 'circle_task_') => 'task',
            str_starts_with($scene, 'circle_material_') => 'material',
            $category === 'community', str_contains($scene, 'comment'), str_contains($scene, 'reply'),
            str_contains($scene, 'like'), str_contains($scene, 'mention') => 'interaction',
            default => 'circle',
        };

        return (bool) ($this->circle_alerts[$key] ?? true);
    }

    protected function casts(): array
    {
        return ['circle_alerts' => 'array', 'in_app_enabled' => 'boolean', 'wechat_enabled' => 'boolean', 'sms_enabled' => 'boolean', 'marketing_subscribed' => 'boolean'];
    }
}
