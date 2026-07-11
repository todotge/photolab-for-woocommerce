<?php
/**
 * Unit tests for Cleanup_Scheduler scheduling helpers.
 *
 * @package Photolab
 */

namespace Photolab;

use PHPUnit\Framework\TestCase;

class CleanupSchedulerTest extends TestCase {

	public function test_ensure_first_action_completes_without_exception(): void {
		$threw = false;
		try {
			Cleanup_Scheduler::ensure_first_action(
				Cleanup_Scheduler::HOOK,
				DAY_IN_SECONDS
			);
		} catch ( \Throwable $e ) {
			$threw = true;
		}
		$this->assertFalse( $threw );
	}

	public function test_schedule_next_completes_without_exception(): void {
		$threw = false;
		try {
			Cleanup_Scheduler::schedule_next(
				Cleanup_Scheduler::HOOK,
				DAY_IN_SECONDS
			);
		} catch ( \Throwable $e ) {
			$threw = true;
		}
		$this->assertFalse( $threw );
	}

	public function test_ensure_first_daily_action_completes_without_exception(): void {
		$threw = false;
		try {
			Cleanup_Scheduler::ensure_first_daily_action();
		} catch ( \Throwable $e ) {
			$threw = true;
		}
		$this->assertFalse( $threw );
	}
}
