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
        return $this->findConflict($employeeId, $date, $startTime, $endTime, $excludeAttentionId) !== null;
    }

    /**
     * Returns the first attention service of the employee whose time range
     * overlaps the given window, or null when the slot is free.
     */
    public function findConflict(
        int $employeeId,
        string $date,
        string $startTime,
        string $endTime,
        ?int $excludeAttentionId = null
    ): ?AttentionService {
        $newStart = self::toMinutes($startTime);
        $newEnd = self::toMinutes($endTime);

        if ($newStart === null || $newEnd === null) {
            return null;
        }

        return AttentionService::with('attention')
            ->where('employee_id', $employeeId)
            ->whereHas('attention', function ($q) use ($date, $excludeAttentionId) {
                $q->whereDate('scheduled_date', $date)
                    ->where('status', '!=', Attention::STATUS_CANCELLED);
                if ($excludeAttentionId) {
                    $q->where('attentions.id', '!=', $excludeAttentionId);
                }
            })
            ->whereNotNull('duration_minutes')
            // S3: with several overlapping windows the reported conflict must
            // not depend on scan order — earliest start wins, ties broken by
            // insertion id, so the conflict message is deterministic.
            ->orderBy(
                Attention::select('scheduled_time')
                    ->whereColumn('attentions.id', 'attention_services.attention_id')
            )
            ->orderBy('id')
            ->get()
            ->first(function (AttentionService $as) use ($newStart, $newEnd) {
                $existingStart = self::toMinutes($as->attention->scheduled_time);
                $existingEnd = self::toMinutes($as->attention->scheduled_end_time);

                if ($existingStart === null || $existingEnd === null) {
                    return false;
                }

                return self::rangesOverlap($newStart, $newEnd, $existingStart, $existingEnd);
            });
    }

    /**
     * Exclusive-boundary overlap rule (design: "conflict iff newStart <
     * existingEnd AND newEnd > existingStart" — a boundary touch is NOT a
     * conflict). Pure so the occupancy semantics are unit-testable without a DB.
     */
    public static function rangesOverlap(int $newStart, int $newEnd, int $existingStart, int $existingEnd): bool
    {
        return $newStart < $existingEnd && $newEnd > $existingStart;
    }

    /**
     * Normalizes a time to minutes since midnight so that raw DB strings
     * ("12:00:00"), request values ("19:30") and Carbon casts all compare alike.
     *
     * Public and static so BlockService compares block windows on exactly the
     * same footing — two independent normalizers would eventually disagree on
     * some edge input and produce conflicts that only reproduce in one of them.
     */
    public static function toMinutes(mixed $time): ?int
    {
        if (blank($time)) {
            return null;
        }

        $formatted = $time instanceof \DateTimeInterface
            ? $time->format('H:i')
            : (string) $time;

        [$hours, $minutes] = array_pad(explode(':', $formatted), 2, 0);

        return ((int) $hours * 60) + (int) $minutes;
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
        if (! $attention->scheduled_time) {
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
