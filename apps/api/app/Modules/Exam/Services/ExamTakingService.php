<?php

namespace App\Modules\Exam\Services;

use App\Models\User;
use App\Modules\Exam\Models\ExamAttempt;
use App\Modules\Exam\Models\ExamMaterial;
use App\Modules\Exam\Models\ExamMaterialProgress;
use App\Modules\Exam\Models\ExamPaper;
use App\Modules\Exam\Models\ExamQualification;
use App\Modules\Exam\Models\ExamQuestion;
use App\Modules\Exam\Models\ExamRequirement;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamTakingService
{
    /** @return array<int, array<string, mixed>> */
    public function requirements(User $user, bool $withHistory = false): array
    {
        $requirements = $this->applicableRequirements($user);

        $history = $withHistory ? ExamAttempt::query()->where('user_id', $user->id)
            ->whereIn('requirement_id', $requirements->pluck('id'))->whereNotNull('submitted_at')
            ->latest('submitted_at')->limit(30)->get()->groupBy('requirement_id') : collect();

        return $requirements->map(function (ExamRequirement $requirement) use ($user, $history, $withHistory): array {
            $card = $this->presentRequirementCard($user, $requirement);
            if ($withHistory) {
                $card['history'] = $history->get($requirement->id, collect())->map(fn ($attempt) => [
                    'id' => $attempt->public_id, 'score' => $attempt->score,
                    'submitted_at' => $attempt->submitted_at->toIso8601String(),
                ])->values();
            }

            return $card;
        })->values()->all();
    }

    /** @return array<string, mixed> */
    public function requirementDetail(User $user, ExamRequirement $requirement): array
    {
        $this->assertApplicable($user, $requirement);
        $requirement->load(['paper', 'materials']);

        $progress = ExamMaterialProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('material_id', $requirement->materials->pluck('id'))
            ->get()
            ->keyBy('material_id');

        $qualification = $this->validQualification($user, $requirement);
        $attempts = ExamAttempt::query()
            ->where('user_id', $user->id)
            ->where('requirement_id', $requirement->id)
            ->latest('id')
            ->get();
        $paper = $requirement->paper;
        $materialTotal = $requirement->materials->count();
        $completed = $requirement->materials->filter(fn (ExamMaterial $material): bool => $progress->get($material->id)?->completed_at !== null)->count();
        $learningDone = ! $requirement->require_materials || $completed >= $materialTotal;
        $attemptsLeft = $this->attemptsLeft($user, $requirement);

        $status = 'not_started';
        if ($qualification !== null) {
            $status = 'passed';
        } elseif (! $learningDone) {
            $status = 'learning';
        } elseif ($attemptsLeft < 1) {
            $status = 'locked';
        } elseif ($attempts->contains(fn (ExamAttempt $attempt): bool => $attempt->status === ExamAttempt::STATUS_FAILED)) {
            $status = 'ready_retry';
        }

        return [
            'id' => $requirement->public_id,
            'category' => $requirement->category,
            'category_label' => ExamAdminService::CATEGORIES[$requirement->category] ?? $requirement->category,
            'title' => $requirement->title,
            'description' => $requirement->description,
            'status' => $status,
            'paper' => [
                'id' => $paper->public_id,
                'title' => $paper->title,
                'pass_score' => $paper->pass_score,
                'question_count' => $paper->questions()->count(),
                'duration_minutes' => $paper->duration_minutes,
                'max_attempts' => $paper->max_attempts,
                'total_score' => $paper->total_score,
            ],
            'materials' => $requirement->materials->map(function (ExamMaterial $material) use ($progress): array {
                $item = $progress->get($material->id);

                return [
                    'id' => $material->public_id,
                    'type' => $material->type,
                    'title' => $material->title,
                    'cover_url' => $material->cover_url,
                    'duration_seconds' => $material->duration_seconds,
                    'completed' => $item?->completed_at !== null,
                    'progress_percent' => $this->materialPercent($material, $item),
                ];
            })->values(),
            'learning' => [
                'required' => (bool) $requirement->require_materials,
                'completed' => $completed,
                'total' => $materialTotal,
                'done' => $learningDone,
            ],
            'qualification' => $qualification === null ? null : [
                'score' => $qualification->score,
                'passed_at' => $qualification->passed_at?->toIso8601String(),
                'expires_at' => $qualification->expires_at?->toIso8601String(),
            ],
            'attempts' => $attempts->map(fn (ExamAttempt $attempt): array => [
                'id' => $attempt->public_id,
                'status' => $attempt->status,
                'score' => $attempt->score,
                'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            ])->values(),
            'attempts_left' => $attemptsLeft,
            'can_start' => $status === 'not_started' || $status === 'ready_retry',
            'start_block_reason' => match ($status) {
                'passed' => '已通过考核，无需重复考试。',
                'learning' => '请先完成全部学习资料后再开始考试。',
                'locked' => '已达到最大考试次数。',
                default => null,
            },
        ];
    }

    /** @return array<string, mixed> */
    public function material(User $user, ExamMaterial $material): array
    {
        $requirement = $material->requirement;
        $this->assertApplicable($user, $requirement);

        $progress = ExamMaterialProgress::query()
            ->where('material_id', $material->id)
            ->where('user_id', $user->id)
            ->first();

        return [
            'id' => $material->public_id,
            'requirement' => ['id' => $requirement->public_id, 'title' => $requirement->title],
            'type' => $material->type,
            'title' => $material->title,
            'content' => $material->content,
            'media_url' => $material->media_url,
            'cover_url' => $material->cover_url,
            'duration_seconds' => $material->duration_seconds,
            'progress' => [
                'position_seconds' => $progress?->position_seconds ?? 0,
                'scroll_percent' => $progress?->scroll_percent ?? 0,
                'dwell_seconds' => $progress?->dwell_seconds ?? 0,
                'completed' => $progress?->completed_at !== null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveProgress(User $user, ExamMaterial $material, array $data): array
    {
        $requirement = $material->requirement;
        $this->assertApplicable($user, $requirement);

        $position = max(0, (int) ($data['position_seconds'] ?? 0));
        $duration = max(0, (int) ($data['duration_seconds'] ?? $material->duration_seconds));
        $scroll = min(100, max(0, (int) ($data['scroll_percent'] ?? 0)));
        $dwell = max(0, (int) ($data['dwell_seconds'] ?? 0));
        $isVideo = trim((string) $material->media_url) !== '';
        $completed = $isVideo
            ? $duration > 0 && $position >= (int) floor($duration * 0.9)
            : $scroll >= 95 && $dwell >= 15;

        return DB::transaction(function () use ($user, $material, $position, $duration, $scroll, $dwell, $completed): array {
            $progress = ExamMaterialProgress::query()->firstOrNew([
                'material_id' => $material->id,
                'user_id' => $user->id,
            ]);
            $progress->position_seconds = max($progress->position_seconds ?? 0, min($position, $duration > 0 ? $duration : $position));
            $progress->duration_seconds = max($progress->duration_seconds ?? 0, $duration);
            $progress->scroll_percent = max($progress->scroll_percent ?? 0, $scroll);
            $progress->dwell_seconds = max($progress->dwell_seconds ?? 0, $dwell);
            if ($completed && $progress->completed_at === null) {
                $progress->completed_at = now();
            }
            $progress->save();

            $requirement = $material->requirement;
            $total = $requirement->materials()->count();
            $done = ExamMaterialProgress::query()
                ->where('user_id', $user->id)
                ->whereIn('material_id', $requirement->materials()->select('id'))
                ->whereNotNull('completed_at')
                ->count();

            return [
                'material_id' => $material->public_id,
                'completed' => $progress->completed_at !== null,
                'progress_percent' => $this->materialPercent($material, $progress),
                'requirement_progress' => [
                    'completed' => $done,
                    'total' => $total,
                    'done' => ! $requirement->require_materials || $done >= $total,
                ],
            ];
        });
    }

    /** @return array<string, mixed> */
    public function start(User $user, ExamRequirement $requirement): array
    {
        $this->assertApplicable($user, $requirement);
        $requirement->load('paper');

        if ($this->validQualification($user, $requirement) !== null) {
            throw ValidationException::withMessages(['requirement' => ['已通过考核，无需重复考试。']]);
        }

        $paper = $requirement->paper;
        if ($paper->status !== ExamPaper::STATUS_PUBLISHED) {
            throw ValidationException::withMessages(['requirement' => ['试卷尚未发布。']]);
        }

        if ($requirement->require_materials) {
            $materialIds = $requirement->materials()->pluck('id');
            $total = $materialIds->count();
            $done = ExamMaterialProgress::query()
                ->where('user_id', $user->id)
                ->whereIn('material_id', $materialIds)
                ->whereNotNull('completed_at')
                ->count();
            if ($done < $total) {
                throw ValidationException::withMessages(['materials' => ["请先完成全部学习资料（{$done}/{$total}）。"]]);
            }
        }

        // 同一用户在同一规则下的开考请求串行化，避免弱网重试生成两条进行中答卷。
        try {
            return Cache::lock("exam-start:{$user->id}:{$requirement->id}", 10)->block(5, function () use ($user, $requirement, $paper): array {
                $attempts = ExamAttempt::query()->where('user_id', $user->id)->where('requirement_id', $requirement->id);
                if ($this->attemptsLeft($user, $requirement) < 1) {
                    throw ValidationException::withMessages(['attempts' => ['已达到最大考试次数。']]);
                }

                $existing = (clone $attempts)->where('status', ExamAttempt::STATUS_IN_PROGRESS)->latest('id')->first();
                if ($existing !== null && $existing->expires_at !== null && $existing->expires_at->isFuture()) {
                    return $this->presentAttempt($existing, $paper);
                }
                if ($existing !== null) {
                    $existing->update(['status' => ExamAttempt::STATUS_EXPIRED]);
                }

                $attempt = DB::transaction(fn (): ExamAttempt => ExamAttempt::query()->create([
                    'paper_id' => $paper->id,
                    'requirement_id' => $requirement->id,
                    'user_id' => $user->id,
                    'status' => ExamAttempt::STATUS_IN_PROGRESS,
                    'answers' => [],
                    // 冻结本次考试的题目与答案，试卷后续调整不影响本次判分。
                    'paper_snapshot' => $this->paperSnapshot($paper),
                    // 及格线同样冻结：管理员中途改卷子不能改变已开考答卷的判定标准。
                    'pass_score' => (int) $paper->pass_score,
                    'started_at' => now(),
                    'expires_at' => now()->addMinutes(max(1, $paper->duration_minutes)),
                    'ip' => request()->ip(),
                ]));

                return $this->presentAttempt($attempt, $paper);
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['attempt' => ['开考请求处理中，请勿重复提交。']]);
        }
    }

    /** @return array<string, mixed> */
    public function resume(User $user, ExamAttempt $attempt): array
    {
        $this->assertAttemptOwner($user, $attempt);
        if ($attempt->status !== ExamAttempt::STATUS_IN_PROGRESS) {
            return $this->presentResult($attempt);
        }
        if ($attempt->expires_at !== null && $attempt->expires_at->isPast()) {
            $attempt->update(['status' => ExamAttempt::STATUS_EXPIRED]);

            throw ValidationException::withMessages(['attempt' => ['考试已超时，请重新开始。']]);
        }

        return $this->presentAttempt($attempt, $attempt->paper);
    }

    /**
     * 批量结算已超时但仍停留在进行中的答卷。
     * 考试端只在查询/交卷时才懒更新过期状态，超时未提交的答卷会长期停留在 in_progress，
     * 由 exam:expire-attempts 定时命令调用这里收敛。
     */
    public function expireStaleAttempts(int $limit = 500): int
    {
        $ids = ExamAttempt::query()
            ->where('status', ExamAttempt::STATUS_IN_PROGRESS)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->pluck('id');

        $expired = 0;
        foreach ($ids as $id) {
            // 条件更新：并发交卷成功时不覆盖已落定的成绩与状态。
            $expired += ExamAttempt::query()
                ->whereKey($id)
                ->where('status', ExamAttempt::STATUS_IN_PROGRESS)
                ->update(['status' => ExamAttempt::STATUS_EXPIRED, 'updated_at' => now()]);
        }

        return $expired;
    }

    /**
     * 保存答题草稿：只落在快照内的题目上，且仅进行中、未超时的答卷可写。
     * 交卷时才做正式判分，草稿只用于刷新/换端后续考，不影响成绩。
     *
     * @param  array<string, mixed>  $answers
     * @return array{attempt_id: string, answered: int, saved_at: string}
     */
    public function saveDraft(User $user, ExamAttempt $attempt, array $answers): array
    {
        $this->assertAttemptOwner($user, $attempt);
        if ($attempt->status !== ExamAttempt::STATUS_IN_PROGRESS) {
            throw ValidationException::withMessages(['attempt' => ['该答卷已结束，不能再保存作答。']]);
        }
        if ($attempt->expires_at !== null && $attempt->expires_at->isPast()) {
            throw ValidationException::withMessages(['attempt' => ['考试已超时，请重新开始。']]);
        }

        // 只保留试卷里真实存在的题目，避免客户端写入无关键把 answers 字段撑大。
        $allowed = array_column($this->attemptQuestions($attempt), 'id');
        $allowed = array_map('strval', $allowed);
        $draft = [];
        foreach ($answers as $questionId => $value) {
            $key = (string) $questionId;
            if (! in_array($key, $allowed, true)) {
                continue;
            }
            $picked = is_scalar($value) ? trim((string) $value) : '';
            if ($picked !== '') {
                $draft[$key] = mb_substr($picked, 0, 255);
            }
        }

        $attempt->update(['answers' => $draft]);

        return [
            'attempt_id' => $attempt->public_id,
            'answered' => count($draft),
            'saved_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>
     */
    public function submit(User $user, ExamAttempt $attempt, array $answers): array
    {
        $this->assertAttemptOwner($user, $attempt);

        try {
            return Cache::lock("exam-submit:{$attempt->id}", 30)->block(5, function () use ($user, $attempt, $answers): array {
                // 串行化交卷：拿到锁后重读状态，防止弱网重试/并发双提交覆盖分数与状态。
                $attempt->refresh();
                if ($attempt->status !== ExamAttempt::STATUS_IN_PROGRESS) {
                    return $this->presentResult($attempt);
                }
                if ($attempt->expires_at !== null && $attempt->expires_at->isPast()) {
                    $attempt->update(['status' => ExamAttempt::STATUS_EXPIRED]);

                    throw ValidationException::withMessages(['attempt' => ['考试已超时，本次成绩无效。']]);
                }

                $paper = $attempt->paper;
                // 优先使用开考时的题目快照，保证试卷被修改后本次判分仍然稳定。
                $items = $this->attemptQuestions($attempt);
                $totalPoints = (int) array_sum(array_column($items, 'score'));
                $earned = 0;
                $detail = [];

                foreach ($items as $item) {
                    $picked = $answers[$item['id']] ?? '';
                    $isCorrect = $this->matchesAnswer($item['type'], $item['answer'] ?? [], $picked);
                    $earned += $isCorrect ? (int) $item['score'] : 0;
                    $detail[] = [
                        'question_id' => $item['id'],
                        'type' => $item['type'],
                        'stem' => $item['stem'],
                        'picked' => is_array($picked) ? implode(',', $picked) : (string) $picked,
                        'answer' => $item['answer'] ?? [],
                        'correct' => $isCorrect,
                        'score' => (int) $item['score'],
                        'earned' => $isCorrect ? (int) $item['score'] : 0,
                        'analysis' => $item['analysis'] ?? null,
                    ];
                }

                $score = $totalPoints > 0 ? (int) round($earned / $totalPoints * 100) : 0;
                $passScore = (int) ($attempt->pass_score ?? $paper->pass_score);
                $passed = $totalPoints > 0 && $score >= $passScore;

                $granted = false;
                DB::transaction(function () use ($attempt, $paper, $user, $answers, $detail, $earned, $totalPoints, $score, $passed, &$granted): void {
                    $attempt->update([
                        'status' => $passed ? ExamAttempt::STATUS_PASSED : ExamAttempt::STATUS_FAILED,
                        'score' => $score,
                        'earned_points' => $earned,
                        'total_points' => $totalPoints,
                        'answers' => $answers,
                        'detail' => $detail,
                        'submitted_at' => now(),
                    ]);

                    if (! $passed || $attempt->requirement_id === null) {
                        return;
                    }

                    $requirement = ExamRequirement::query()->find($attempt->requirement_id);
                    // 交卷时二次校验：考试途中规则被停用/删除的，成绩保留但不再发放资格。
                    if ($requirement === null || $requirement->status !== ExamRequirement::STATUS_PUBLISHED) {
                        return;
                    }
                    $expiresAt = $requirement->validity_days ? now()->addDays((int) $requirement->validity_days) : null;
                    ExamQualification::query()->updateOrCreate(
                        ['user_id' => $user->id, 'requirement_id' => $requirement->id],
                        [
                            'paper_id' => $paper->id,
                            'attempt_id' => $attempt->id,
                            'score' => $score,
                            'status' => ExamQualification::STATUS_VALID,
                            'passed_at' => now(),
                            'expires_at' => $expiresAt,
                        ],
                    );
                    $granted = true;
                });

                $attempt = $attempt->fresh();
                $attemptsUsed = ExamAttempt::query()->where('user_id', $user->id)->where('requirement_id', $attempt->requirement_id)->count();

                return [
                    ...$this->presentResult($attempt),
                    'remaining_attempts' => max(0, (int) $paper->max_attempts - $attemptsUsed),
                    'qualification_granted' => $granted,
                    'qualification_note' => $passed && ! $granted ? '该考核规则已停用，本次成绩不发放接单资格。' : null,
                ];
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['attempt' => ['交卷请求处理中，请勿重复提交。']]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function attempts(User $user): array
    {
        return ExamAttempt::query()
            ->with(['paper', 'requirement'])
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (ExamAttempt $attempt): array => [
                'id' => $attempt->public_id,
                'paper' => $attempt->paper?->title,
                'requirement' => $attempt->requirement?->title,
                'category' => $attempt->requirement?->category,
                'status' => $attempt->status,
                'score' => $attempt->score,
                'started_at' => $attempt->started_at?->toIso8601String(),
                'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            ])->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function qualifications(User $user): array
    {
        return ExamQualification::query()
            ->with(['requirement', 'paper'])
            ->where('user_id', $user->id)
            ->latest('passed_at')
            ->get()
            ->map(function (ExamQualification $qualification): array {
                $expired = $qualification->expires_at !== null && $qualification->expires_at->isPast();

                return [
                    'requirement_id' => $qualification->requirement?->public_id,
                    'requirement' => $qualification->requirement?->title,
                    'category' => $qualification->requirement?->category,
                    'paper' => $qualification->paper?->title,
                    'score' => $qualification->score,
                    'status' => $expired ? ExamQualification::STATUS_EXPIRED : $qualification->status,
                    'passed_at' => $qualification->passed_at?->toIso8601String(),
                    'expires_at' => $qualification->expires_at?->toIso8601String(),
                ];
            })->values()->all();
    }

    /** @return array<string, mixed> */
    public function status(User $user, string $category): array
    {
        $requirement = $this->applicableRequirements($user)->firstWhere('category', $category);
        if ($requirement === null) {
            return ['required' => false, 'passed' => true, 'requirement' => null];
        }
        $qualification = $this->validQualification($user, $requirement);

        return [
            'required' => true,
            'passed' => $qualification !== null,
            'requirement' => [
                'id' => $requirement->public_id,
                'title' => $requirement->title,
                'category' => $requirement->category,
                'score' => $qualification?->score,
                'passed_at' => $qualification?->passed_at?->toIso8601String(),
                'expires_at' => $qualification?->expires_at?->toIso8601String(),
            ],
        ];
    }

    /** @return Collection<int, ExamRequirement> */
    private function applicableRequirements(User $user): Collection
    {
        return ExamRequirement::query()
            ->where('status', ExamRequirement::STATUS_PUBLISHED)
            ->where(function ($query) use ($user): void {
                $query->whereNull('campus_id');
                if ($user->campus_id !== null) {
                    $query->orWhere('campus_id', $user->campus_id);
                }
            })
            ->whereHas('paper', fn ($query) => $query->where('status', ExamPaper::STATUS_PUBLISHED))
            ->with(['paper', 'materials'])
            ->orderByRaw('campus_id IS NULL')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->unique('category')
            ->values();
    }

    /** @return array<string, mixed> */
    private function presentRequirementCard(User $user, ExamRequirement $requirement): array
    {
        $qualification = $this->validQualification($user, $requirement);
        $progress = ExamMaterialProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('material_id', $requirement->materials->pluck('id'))
            ->get()
            ->keyBy('material_id');
        $total = $requirement->materials->count();
        $completed = $requirement->materials->filter(fn (ExamMaterial $material): bool => $progress->get($material->id)?->completed_at !== null)->count();
        $attemptsLeft = $this->attemptsLeft($user, $requirement);

        $status = 'not_started';
        if ($qualification !== null) {
            $status = 'passed';
        } elseif ($requirement->require_materials && $completed < $total) {
            $status = 'learning';
        } elseif ($attemptsLeft < 1) {
            $status = 'locked';
        } elseif (ExamAttempt::query()
            ->where('user_id', $user->id)
            ->where('requirement_id', $requirement->id)
            ->where('status', ExamAttempt::STATUS_FAILED)
            ->exists()) {
            $status = 'ready_retry';
        }

        return [
            'id' => $requirement->public_id,
            'category' => $requirement->category,
            'category_label' => ExamAdminService::CATEGORIES[$requirement->category] ?? $requirement->category,
            'title' => $requirement->title,
            'description' => $requirement->description,
            'status' => $status,
            'paper' => [
                'title' => $requirement->paper->title,
                'pass_score' => $requirement->paper->pass_score,
                'duration_minutes' => $requirement->paper->duration_minutes,
                'max_attempts' => $requirement->paper->max_attempts,
                'question_count' => $requirement->paper->questions()->count(),
            ],
            'learning' => ['completed' => $completed, 'total' => $total, 'required' => (bool) $requirement->require_materials],
            'attempts_left' => $attemptsLeft,
            'qualification' => $qualification === null ? null : [
                'score' => $qualification->score,
                'passed_at' => $qualification->passed_at?->toIso8601String(),
                'expires_at' => $qualification->expires_at?->toIso8601String(),
            ],
        ];
    }

    private function materialPercent(ExamMaterial $material, ?ExamMaterialProgress $progress): int
    {
        if ($progress?->completed_at !== null) {
            return 100;
        }
        $isVideo = trim((string) $material->media_url) !== '';
        if ($isVideo) {
            $duration = max($material->duration_seconds, $progress?->duration_seconds ?? 0);

            return $duration > 0 ? min(100, (int) floor(($progress?->position_seconds ?? 0) / $duration * 100)) : 0;
        }

        return min(100, max(0, $progress?->scroll_percent ?? 0));
    }

    /**
     * 剩余考试次数。资格过期/失效后至少保留一次续考机会，
     * 避免「资格已过期 + 考试次数用尽」导致既不能重考又不能接单的死锁。
     */
    private function attemptsLeft(User $user, ExamRequirement $requirement): int
    {
        $attempts = ExamAttempt::query()->where('user_id', $user->id)->where('requirement_id', $requirement->id);
        $left = max(0, (int) $requirement->paper->max_attempts - (clone $attempts)->count());
        if ($left > 0) {
            return $left;
        }

        $qualification = ExamQualification::query()
            ->where('user_id', $user->id)
            ->where('requirement_id', $requirement->id)
            ->first();
        if ($qualification === null || $qualification->attempt_id === null) {
            return 0;
        }
        // 通过之后还没有再考过，说明续考机会尚未使用。
        $retried = (clone $attempts)->where('id', '>', $qualification->attempt_id)->exists();

        return $retried ? 0 : 1;
    }

    private function validQualification(User $user, ExamRequirement $requirement): ?ExamQualification
    {
        $qualification = ExamQualification::query()
            ->where('user_id', $user->id)
            ->where('requirement_id', $requirement->id)
            ->first();
        if ($qualification === null) {
            return null;
        }
        if ($qualification->status !== ExamQualification::STATUS_VALID) {
            return null;
        }
        if ($qualification->expires_at !== null && $qualification->expires_at->isPast()) {
            $qualification->update(['status' => ExamQualification::STATUS_EXPIRED]);

            return null;
        }

        return $qualification;
    }

    private function assertApplicable(User $user, ?ExamRequirement $requirement): void
    {
        if ($requirement === null || $requirement->status !== ExamRequirement::STATUS_PUBLISHED) {
            abort(404, '考核规则不存在。');
        }
        if ($requirement->campus_id !== null && (int) $requirement->campus_id !== (int) $user->campus_id) {
            abort(404, '考核规则不存在。');
        }
    }

    private function assertAttemptOwner(User $user, ExamAttempt $attempt): void
    {
        abort_unless((int) $attempt->user_id === (int) $user->id, 404);
    }

    /** @return array<string, mixed> */
    private function presentAttempt(ExamAttempt $attempt, ExamPaper $paper): array
    {
        $items = $this->attemptQuestions($attempt);

        return [
            'attempt_id' => $attempt->public_id,
            'requirement_id' => $attempt->requirement?->public_id,
            'paper' => [
                'title' => $paper->title,
                'pass_score' => (int) ($attempt->pass_score ?? $paper->pass_score),
                'duration_minutes' => $paper->duration_minutes,
                'total_score' => (int) array_sum(array_column($items, 'score')),
            ],
            'expires_at' => $attempt->expires_at?->toIso8601String(),
            // 断点续考：回传已持久化的作答，刷新页面后不必从零重填。
            'answers' => $attempt->answers ?? [],
            'questions' => array_map(fn (array $item): array => [
                'id' => $item['id'],
                'type' => $item['type'],
                'stem' => $item['stem'],
                'options' => $item['options'] ?? [],
                'score' => (int) $item['score'],
            ], $items),
        ];
    }

    /**
     * 读取本次考试要展示与判分的题目：优先使用开考时快照，历史答卷兜底用当前试卷。
     *
     * @return array<int, array<string, mixed>>
     */
    private function attemptQuestions(ExamAttempt $attempt): array
    {
        $snapshot = $attempt->paper_snapshot;
        if (is_array($snapshot) && $snapshot !== []) {
            return $snapshot;
        }

        $paper = $attempt->paper;
        if ($paper === null) {
            return [];
        }

        return $this->paperSnapshot($paper);
    }

    /**
     * 生成试卷题目快照。
     *
     * @return array<int, array<string, mixed>>
     */
    private function paperSnapshot(ExamPaper $paper): array
    {
        return $paper->questions()->with('question')->orderBy('sort_order')->get()
            ->map(function ($item): ?array {
                $question = $item->question;
                if ($question === null) {
                    return null;
                }

                return [
                    'id' => $question->public_id,
                    'type' => $question->type,
                    'stem' => $question->stem,
                    'options' => $question->options ?? [],
                    'answer' => $question->answer ?? [],
                    'analysis' => $question->analysis,
                    'score' => (int) $item->score,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function presentResult(ExamAttempt $attempt): array
    {
        $paper = $attempt->paper;

        return [
            'attempt_id' => $attempt->public_id,
            'requirement_id' => $attempt->requirement?->public_id,
            'status' => $attempt->status,
            'score' => $attempt->score,
            'passed' => $attempt->status === ExamAttempt::STATUS_PASSED,
            'pass_score' => $attempt->pass_score ?? $paper?->pass_score,
            'earned_points' => $attempt->earned_points,
            'total_points' => $attempt->total_points,
            'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'detail' => $attempt->detail ?? [],
            'remaining_attempts' => $paper === null || $attempt->requirement_id === null
                ? null
                : max(0, (int) $paper->max_attempts - ExamAttempt::query()
                    ->where('user_id', $attempt->user_id)
                    ->where('requirement_id', $attempt->requirement_id)
                    ->count()),
        ];
    }

    /**
     * 按快照中的题型与标准答案判分。
     *
     * @param  array<int, string>  $accepted
     */
    private function matchesAnswer(string $type, array $accepted, mixed $picked): bool
    {
        $accepted = array_map(fn ($item): string => (string) $item, $accepted);
        if ($accepted === []) {
            return false;
        }

        if ($type === ExamQuestion::TYPE_FILL) {
            $value = $this->normalizeFill((string) (is_array($picked) ? implode('', $picked) : $picked));

            return $value !== '' && in_array($value, array_map(fn (string $item): string => $this->normalizeFill($item), $accepted), true);
        }

        $value = strtoupper(trim((string) (is_array($picked) ? implode('', $picked) : $picked)));

        return in_array($value, $accepted, true);
    }

    private function normalizeFill(string $value): string
    {
        $value = mb_convert_kana($value, 'asKV', 'UTF-8');
        $value = preg_replace('/\s+/u', '', $value) ?? $value;

        return mb_strtolower(trim($value));
    }
}
