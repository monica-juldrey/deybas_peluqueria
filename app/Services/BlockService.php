<?php

namespace App\Services;

use App\Models\Attention;
use App\Models\AttentionService;
use App\Models\EmployeeBlock;
use Illuminate\Support\Collection;

/**
 * Employee block-outs: ranges of days, optionally narrowed to a time window, in
 * which an employee must not be assigned any service.
 *
 * The conflict predicate is stated once, here, and both directions use it:
 * creating a block checks it against existing attentions, and creating an
 * attention checks it against existing blocks. The rules are:
 *
 *  - PER EMPLOYEE. A block never constrains anyone else.
 *  - Only ACTIVE blocks constrain; a deactivated block is history.
 *  - Only NON-CANCELLED attentions occupy time. This is the same single
 *    occupancy policy SchedulingService applies: cancelled frees a slot, every
 *    other status (reserved, in_progress, closed, paid) holds it.
 *  - DATE overlap is inclusive: date_from <= scheduled_date <= date_to.
 *  - A block with no time window is FULL-DAY and unbounded: it conflicts with
 *    ANY attention on those dates, including one that has no time set.
 *  - A block WITH a time window applies that window to EACH day of the range,
 *    and only ever conflicts with an attention that has a time. A time-less
 *    attention and a time-range block never conflict — there is nothing to
 *    compare.
 *  - Time comparison uses EXCLUSIVE boundaries, identical to
 *    SchedulingService::rangesOverlap: touching at a boundary is NOT a conflict,
 *    so a block from 14:00 can start the minute an appointment ending at 14:00
 *    finishes.
 *  - Windows crossing midnight are refused at validation, never stored, which is
 *    what keeps this minutes-since-midnight comparison correct without any
 *    date-aware arithmetic.
 */
class BlockService
{
    /**
     * Is this employee blocked for the given date, and optionally time window?
     *
     * Called with null times (a date-only attention) it matches ONLY full-day
     * blocks — by the predicate above.
     */
    public function isBlocked(
        int $employeeId,
        string $date,
        ?string $startTime = null,
        ?string $endTime = null
    ): bool {
        return $this->findBlock($employeeId, $date, $startTime, $endTime) !== null;
    }

    /**
     * The blocking block, or null when the employee is free.
     *
     * Returns the block itself so callers can quote its reason back to the admin
     * instead of a generic rejection.
     */
    public function findBlock(
        int $employeeId,
        string $date,
        ?string $startTime = null,
        ?string $endTime = null
    ): ?EmployeeBlock {
        return EmployeeBlock::query()
            ->active()
            ->where('employee_id', $employeeId)
            ->coveringDate($date)
            // Full-day blocks first, then by start time, so the reported reason
            // does not depend on insertion order.
            ->orderByRaw('start_time IS NULL DESC')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get()
            ->first(fn (EmployeeBlock $block) => $this->blockCovers($block, $startTime, $endTime));
    }

    /**
     * Non-cancelled attention services of this employee that fall inside the
     * proposed block — the PREVENT policy: a block is never created over
     * existing work, and nothing is deleted or silently moved.
     *
     * Takes the raw payload (not a model) so it can run during validation,
     * before anything is persisted.
     *
     * @param  array{employee_id: int|string, date_from: string, date_to: string, start_time?: ?string, end_time?: ?string}  $block
     * @return Collection<int, AttentionService>
     */
    public function findConflicts(array $block): Collection
    {
        $startTime = $block['start_time'] ?? null;
        $endTime = $block['end_time'] ?? null;
        $isFullDay = blank($startTime) || blank($endTime);

        $services = AttentionService::query()
            ->with(['attention.client', 'service'])
            ->where('employee_id', $block['employee_id'])
            ->whereHas('attention', function ($query) use ($block) {
                $query->where('status', '!=', Attention::STATUS_CANCELLED)
                    ->whereNotNull('scheduled_date')
                    ->whereDate('scheduled_date', '>=', $block['date_from'])
                    ->whereDate('scheduled_date', '<=', $block['date_to']);
            })
            ->get()
            ->sortBy([
                fn (AttentionService $as) => (string) $as->attention->scheduled_date?->format('Y-m-d'),
                fn (AttentionService $as) => (string) $as->attention->scheduled_time,
                fn (AttentionService $as) => $as->id,
            ])
            ->values();

        if ($isFullDay) {
            // Unbounded: every attention on those dates conflicts, with or
            // without a time of its own.
            return $services;
        }

        $blockStart = SchedulingService::toMinutes($startTime);
        $blockEnd = SchedulingService::toMinutes($endTime);

        return $services->filter(function (AttentionService $as) use ($blockStart, $blockEnd) {
            return $this->timesOverlap(
                $as->attention->scheduled_time,
                $as->attention->scheduled_end_time,
                $blockStart,
                $blockEnd
            );
        })->values();
    }

    /**
     * Does this block cover the given (possibly absent) attention window?
     */
    private function blockCovers(EmployeeBlock $block, ?string $startTime, ?string $endTime): bool
    {
        if ($block->isFullDay()) {
            return true;
        }

        return $this->timesOverlap(
            $startTime,
            $endTime,
            SchedulingService::toMinutes($block->start_time),
            SchedulingService::toMinutes($block->end_time)
        );
    }

    /**
     * Time-window overlap against an already-normalized block window.
     *
     * A time-less attention never overlaps a time-range block. An attention with
     * a start but no end is treated as occupying its starting instant, so it
     * still conflicts when that instant falls inside the block — dropping it
     * would let an appointment of unknown length be booked into a blocked hour.
     */
    private function timesOverlap(
        mixed $attentionStart,
        mixed $attentionEnd,
        ?int $blockStart,
        ?int $blockEnd
    ): bool {
        if ($blockStart === null || $blockEnd === null) {
            return true;
        }

        $start = SchedulingService::toMinutes($attentionStart);

        if ($start === null) {
            return false;
        }

        $end = SchedulingService::toMinutes($attentionEnd);

        if ($end === null) {
            return $start >= $blockStart && $start < $blockEnd;
        }

        return SchedulingService::rangesOverlap($start, $end, $blockStart, $blockEnd);
    }
}
