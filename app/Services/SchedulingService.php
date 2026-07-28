<?php

namespace App\Services;

use App\Models\Attention;
use App\Models\AttentionService;
use Illuminate\Support\Carbon;

class SchedulingService
{
    public function hasOverlap(
        int $employeeId,
        string $date,
        string $startTime,
        string $endTime,
        ?int $excludeAttentionId = null
    ): bool {
        $query = AttentionService::where('employee_id', $employeeId)
            ->whereHas('attention', function ($q) use ($date, $excludeAttentionId) {
                $q->whereDate('scheduled_date', $date)
                    ->whereNotIn('status', ['paid']);
                if ($excludeAttentionId) {
                    $q->where('attentions.id', '!=', $excludeAttentionId);
                }
            })
            ->whereNotNull('duration_minutes');

        $conflicts = $query->get()->filter(function ($as) use ($startTime, $endTime) {
            $existingStart = $as->attention->scheduled_time;
            $existingEnd = $as->attention->scheduled_end_time;

            if (!$existingStart || !$existingEnd) {
                return false;
            }

            return $startTime < $existingEnd && $endTime > $existingStart;
        });

        return $conflicts->isNotEmpty();
    }

    public function calculateEndTime(string $scheduledTime, int $totalDurationMinutes): string
    {
        $start = Carbon::parse($scheduledTime);
        $end = $start->copy()->addMinutes($totalDurationMinutes);
        return $end->format('H:i:s');
    }

    public function getTotalDuration(Attention $attention): int
    {
        return $attention->services->sum('duration_minutes');
    }

    public function recalculateEndTime(Attention $attention): void
    {
        if (!$attention->scheduled_time) {
            return;
        }

        $totalMinutes = $this->getTotalDuration($attention);

        if ($totalMinutes > 0) {
            $attention->scheduled_end_time = $this->calculateEndTime(
                $attention->scheduled_time,
                $totalMinutes
            );
        } else {
            $attention->scheduled_end_time = null;
        }

        $attention->saveQuietly();
    }
}
