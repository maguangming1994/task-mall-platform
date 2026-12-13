<?php

namespace App\Modules\ShortDrama\Services;

use App\Modules\ShortDrama\Models\ShortDramaJob;
use App\Modules\ShortDrama\Models\ShortDramaLedger;
use App\Modules\ShortDrama\Models\ShortDramaProject;
use App\Modules\ShortDrama\Models\ShortDramaProvider;
use App\Modules\ShortDrama\Models\ShortDramaReview;
use App\Modules\ShortDrama\Models\ShortDramaTenant;

class ShortDramaPresenter
{
    /** @return array<string, mixed> */
    public function tenant(ShortDramaTenant $tenant): array
    {
        return [
            'id' => $tenant->public_id,
            'public_id' => $tenant->public_id,
            'parent_id' => $tenant->relationLoaded('parent') ? $tenant->parent?->public_id : null,
            'name' => $tenant->name,
            'type' => $tenant->type,
            'status' => $tenant->status,
            'credit_balance' => $tenant->credit_balance,
            'monthly_quota' => $tenant->monthly_quota,
            'monthly_used' => $tenant->monthly_used,
            'revenue_share' => $tenant->revenue_share,
            'region' => $tenant->region,
            'project_count' => (int) ($tenant->projects_count ?? 0),
            'created_at' => $tenant->created_at?->toIso8601String(),
            'updated_at' => $tenant->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function project(ShortDramaProject $project): array
    {
        $data = [
            'id' => $project->public_id,
            'public_id' => $project->public_id,
            'tenant_id' => $project->relationLoaded('tenant') ? $project->tenant?->public_id : null,
            'tenant_name' => $project->relationLoaded('tenant') ? $project->tenant?->name : null,
            'title' => $project->title,
            'story' => $project->story,
            'source_path' => $project->source_path,
            'source_name' => $project->source_name,
            'creation_type' => $project->creation_type,
            'target_platform' => $project->target_platform,
            'style' => $project->style,
            'ratio' => $project->ratio,
            'episodes' => $project->episodes,
            'episode_duration' => $project->episode_duration,
            'voice_mode' => $project->voice_mode,
            'video_model' => $project->video_model,
            'subtitle_mode' => $project->subtitle_mode,
            'status' => $project->status,
            'progress' => $project->progress,
            'estimated_credits' => $project->estimated_credits,
            'actual_credits' => $project->actual_credits,
            'output_url' => $project->output_url,
            'error_message' => $project->error_message,
            'review_note' => $project->review_note,
            'spec' => $project->spec ?? [],
            'submitted_at' => $project->submitted_at?->toIso8601String(),
            'finished_at' => $project->finished_at?->toIso8601String(),
            'reviewed_at' => $project->reviewed_at?->toIso8601String(),
            'created_at' => $project->created_at?->toIso8601String(),
            'updated_at' => $project->updated_at?->toIso8601String(),
        ];
        if ($project->relationLoaded('tenant')) {
            $data['tenant'] = $project->tenant !== null ? $this->tenant($project->tenant) : null;
        }
        if ($project->relationLoaded('jobs')) {
            $data['jobs'] = $project->jobs->map(fn (ShortDramaJob $job) => $this->job($job))->values()->all();
        }
        if ($project->relationLoaded('ledgers')) {
            $data['ledgers'] = $project->ledgers->map(fn (ShortDramaLedger $ledger) => $this->ledger($ledger))->values()->all();
        }
        if ($project->relationLoaded('latestReview')) {
            $data['review'] = $project->latestReview !== null ? $this->review($project->latestReview) : null;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function job(ShortDramaJob $job): array
    {
        $data = [
            'id' => $job->public_id,
            'public_id' => $job->public_id,
            'project_id' => $job->relationLoaded('project') ? $job->project?->public_id : null,
            'project_title' => $job->relationLoaded('project') ? $job->project?->title : null,
            'tenant_id' => $job->relationLoaded('tenant') ? $job->tenant?->public_id : null,
            'tenant_name' => $job->relationLoaded('tenant') ? $job->tenant?->name : null,
            'stage' => $job->stage,
            'status' => $job->status,
            'progress' => $job->progress,
            'attempt' => $job->attempt,
            'max_attempts' => $job->max_attempts,
            'provider' => $job->provider,
            'provider_model' => $job->provider_model,
            'provider_task_id' => $job->provider_task_id,
            'payload' => $job->payload ?? [],
            'result' => $job->result ?? [],
            'error_message' => $job->error_message,
            'deadline_at' => $job->deadline_at?->toIso8601String(),
            'started_at' => $job->started_at?->toIso8601String(),
            'finished_at' => $job->finished_at?->toIso8601String(),
            'created_at' => $job->created_at?->toIso8601String(),
        ];
        if ($job->relationLoaded('project')) {
            $data['project'] = $job->project !== null ? $this->project($job->project) : null;
        }
        if ($job->relationLoaded('ledgers')) {
            $data['ledgers'] = $job->ledgers->map(fn (ShortDramaLedger $ledger) => $this->ledger($ledger))->values()->all();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function ledger(ShortDramaLedger $ledger): array
    {
        return [
            'id' => $ledger->public_id,
            'public_id' => $ledger->public_id,
            'tenant_id' => $ledger->relationLoaded('tenant') ? $ledger->tenant?->public_id : null,
            'tenant_name' => $ledger->relationLoaded('tenant') ? $ledger->tenant?->name : null,
            'project_id' => $ledger->relationLoaded('project') ? $ledger->project?->public_id : null,
            'project_title' => $ledger->relationLoaded('project') ? $ledger->project?->title : null,
            'job_id' => $ledger->relationLoaded('job') ? $ledger->job?->public_id : null,
            'type' => $ledger->type,
            'credits' => $ledger->credits,
            'status' => $ledger->status,
            'note' => $ledger->note,
            'created_at' => $ledger->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function provider(ShortDramaProvider $provider): array
    {
        return [
            'id' => $provider->public_id,
            'public_id' => $provider->public_id,
            'tenant_id' => $provider->relationLoaded('tenant') ? $provider->tenant?->public_id : null,
            'name' => $provider->name,
            'vendor' => $provider->vendor,
            'driver' => $provider->driver,
            'capability' => $provider->capability,
            'model' => $provider->model,
            'status' => $provider->status,
            'priority' => $provider->priority,
            'config' => $this->redactedConfig($provider->config ?? []),
            'created_at' => $provider->created_at?->toIso8601String(),
            'updated_at' => $provider->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function review(ShortDramaReview $review): array
    {
        $data = [
            'id' => $review->public_id,
            'public_id' => $review->public_id,
            'project_id' => $review->relationLoaded('project') ? $review->project?->public_id : null,
            'project_title' => $review->relationLoaded('project') ? $review->project?->title : null,
            'tenant_id' => $review->relationLoaded('tenant') ? $review->tenant?->public_id : null,
            'tenant_name' => $review->relationLoaded('tenant') ? $review->tenant?->name : null,
            'target_type' => $review->target_type,
            'status' => $review->status,
            'risk_level' => $review->risk_level,
            'note' => $review->note,
            'reviewer_admin_id' => $review->reviewer_admin_id,
            'reviewed_at' => $review->reviewed_at?->toIso8601String(),
            'created_at' => $review->created_at?->toIso8601String(),
        ];
        if ($review->relationLoaded('project')) {
            $data['project'] = $review->project !== null ? $this->project($review->project) : null;
        }

        return $data;
    }

    /** @param array<string, mixed> $config */
    private function redactedConfig(array $config): array
    {
        foreach ($config as $key => $value) {
            if (is_array($value)) {
                $config[$key] = $this->redactedConfig($value);
            } elseif (preg_match('/(key|token|secret|password)/i', (string) $key) === 1 && $value !== null && $value !== '') {
                $config[$key] = '********';
            }
        }

        return $config;
    }
}
