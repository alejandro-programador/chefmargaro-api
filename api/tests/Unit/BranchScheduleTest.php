<?php

namespace Tests\Unit;

use App\Models\Branch;
use App\Support\BranchSchedule;
use Carbon\Carbon;
use Tests\TestCase;

class BranchScheduleTest extends TestCase
{
    private function branch(array $attrs = []): Branch
    {
        return new Branch($attrs + ['opens_at' => '10:00', 'closes_at' => '22:00', 'warning_minutes' => 60]);
    }

    private function at(string $time): Carbon
    {
        return Carbon::parse('2026-12-22 '.$time, 'America/Caracas');
    }

    public function test_open_during_the_day(): void
    {
        $status = BranchSchedule::status($this->branch(), $this->at('15:00'));

        $this->assertSame('open', $status['state']);
        $this->assertTrue($status['can_order']);
    }

    public function test_warns_during_the_last_hour_with_the_closing_time(): void
    {
        $status = BranchSchedule::status($this->branch(), $this->at('21:00'));

        $this->assertSame('closing_soon', $status['state']);
        $this->assertTrue($status['can_order']);
        $this->assertSame(
            '⏰ ¡Nos queda 1 hora! Cerramos cocina a las 10:00 p. m. Pide tus rolls antes de esa hora para que alcancemos a prepararte tu pedido.',
            $status['messages']['closing_soon']
        );
    }

    public function test_closed_from_the_closing_minute_on(): void
    {
        $status = BranchSchedule::status($this->branch(), $this->at('22:01'));

        $this->assertSame('closed', $status['state']);
        $this->assertFalse($status['can_order']);
        $this->assertStringContainsString('cerró a las 10:00 p. m.', $status['messages']['closed_checkout']);
    }

    public function test_closed_before_opening(): void
    {
        $status = BranchSchedule::status($this->branch(), $this->at('08:30'));

        $this->assertSame('closed', $status['state']);
    }

    public function test_manual_pause_wins_over_the_schedule(): void
    {
        $status = BranchSchedule::status($this->branch(['orders_paused' => true]), $this->at('15:00'));

        $this->assertSame('paused', $status['state']);
        $this->assertFalse($status['can_order']);
        $this->assertSame(BranchSchedule::DEFAULT_RESTING, $status['messages']['closed_checkout']);
    }

    public function test_branch_without_schedule_is_always_open(): void
    {
        $status = BranchSchedule::status(new Branch, $this->at('03:00'));

        $this->assertSame('open', $status['state']);
    }

    public function test_custom_message_replaces_the_default(): void
    {
        $branch = $this->branch(['msg_closed_checkout' => 'Cerramos a las {cierre}, vuelve mañana.']);

        $status = BranchSchedule::status($branch, $this->at('23:00'));

        $this->assertSame('Cerramos a las 10:00 p. m., vuelve mañana.', $status['messages']['closed_checkout']);
    }

    public function test_schedule_that_crosses_midnight(): void
    {
        $branch = $this->branch(['opens_at' => '18:00', 'closes_at' => '02:00']);

        $this->assertSame('open', BranchSchedule::status($branch, $this->at('23:00'))['state']);
        $this->assertSame('closed', BranchSchedule::status($branch, $this->at('10:00'))['state']);
    }
}
