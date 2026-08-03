<?php

namespace Tests\Unit;

use App\Services\SchedulingService;
use PHPUnit\Framework\TestCase;

/**
 * Pure scheduling primitives — runnable WITHOUT a database (Strict TDD unit layer).
 *
 * The overlap semantics here are the exclusive-boundary rule pinned by the
 * design: conflict iff newStart < existingEnd AND newEnd > existingStart
 * (a boundary touch is NOT a conflict).
 */
class SchedulingServiceTest extends TestCase
{
    public function test_intersecting_windows_overlap(): void
    {
        $this->assertTrue(SchedulingService::rangesOverlap(
            newStart: 630,   // 10:30
            newEnd: 690,     // 11:30
            existingStart: 600, // 10:00
            existingEnd: 660,   // 11:00
        ));
    }

    public function test_exact_same_window_overlaps(): void
    {
        $this->assertTrue(SchedulingService::rangesOverlap(600, 660, 600, 660));
    }

    public function test_window_contained_inside_existing_overlaps(): void
    {
        $this->assertTrue(SchedulingService::rangesOverlap(610, 650, 600, 660));
    }

    public function test_disjoint_windows_do_not_overlap(): void
    {
        $this->assertFalse(SchedulingService::rangesOverlap(660, 720, 600, 660));
    }

    public function test_touching_boundary_is_not_a_conflict(): void
    {
        // 10:00-11:00 then 11:00-12:00: the touch at 11:00 is NOT a conflict.
        $this->assertFalse(SchedulingService::rangesOverlap(660, 720, 600, 660));
    }

    public function test_reversed_edges_do_not_overlap(): void
    {
        // New window strictly BEFORE the existing window.
        $this->assertFalse(SchedulingService::rangesOverlap(540, 600, 600, 660));
    }

    public function test_calculate_end_time_adds_minutes(): void
    {
        $service = new SchedulingService;

        $this->assertSame('10:00:00', $service->calculateEndTime('09:00', 60));
        $this->assertSame('11:30:00', $service->calculateEndTime('09:00', 150));
    }

    public function test_calculate_end_time_wraps_past_midnight(): void
    {
        $service = new SchedulingService;

        // 23:00 + 120 min wraps to 01:00 the next day (the request layer rejects
        // such midnight-crossing windows — the pure helper still computes them).
        $this->assertSame('01:00:00', $service->calculateEndTime('23:00', 120));
    }
}
