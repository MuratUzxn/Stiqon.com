<?php

namespace Stiqon\Shop\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Security\Attempts;

/**
 * The arithmetic of the login brake: how failed logins are counted, when a lock
 * starts and when it ends.
 */
final class AttemptsTest extends TestCase
{
    private const NOW = 1_800_000_000;

    public function test_failures_below_the_limit_do_not_lock(): void
    {
        $state = null;

        for ($i = 0; $i < Attempts::PER_NAME - 1; $i++) {
            $state = Attempts::failed($state, self::NOW + $i, Attempts::PER_NAME);
        }

        $this->assertSame(0, Attempts::lockedFor($state, self::NOW + Attempts::PER_NAME));
        $this->assertCount(Attempts::PER_NAME - 1, $state['failures']);
    }

    public function test_the_failure_that_reaches_the_limit_locks_for_one_window(): void
    {
        $state = null;

        for ($i = 0; $i < Attempts::PER_NAME; $i++) {
            $state = Attempts::failed($state, self::NOW + $i, Attempts::PER_NAME);
        }

        $locked = self::NOW + Attempts::PER_NAME - 1;

        $this->assertSame(Attempts::WINDOW, Attempts::lockedFor($state, $locked));
        $this->assertSame(1, Attempts::lockedFor($state, $locked + Attempts::WINDOW - 1));
        $this->assertSame(0, Attempts::lockedFor($state, $locked + Attempts::WINDOW));
    }

    public function test_trying_on_while_locked_does_not_make_the_lock_longer(): void
    {
        $state = null;

        for ($i = 0; $i < Attempts::PER_NAME; $i++) {
            $state = Attempts::failed($state, self::NOW, Attempts::PER_NAME);
        }

        $again = Attempts::failed($state, self::NOW + 600, Attempts::PER_NAME);

        $this->assertSame($state, $again);
        $this->assertSame(0, Attempts::lockedFor($again, self::NOW + Attempts::WINDOW));
    }

    public function test_after_a_lock_the_count_starts_afresh(): void
    {
        $state = null;

        for ($i = 0; $i < Attempts::PER_NAME; $i++) {
            $state = Attempts::failed($state, self::NOW, Attempts::PER_NAME);
        }

        $after = Attempts::failed($state, self::NOW + Attempts::WINDOW, Attempts::PER_NAME);

        $this->assertSame(0, Attempts::lockedFor($after, self::NOW + Attempts::WINDOW));
        $this->assertSame([self::NOW + Attempts::WINDOW], $after['failures']);
    }

    public function test_failures_older_than_the_window_are_forgotten(): void
    {
        $state = null;

        for ($i = 0; $i < Attempts::PER_NAME - 1; $i++) {
            $state = Attempts::failed($state, self::NOW, Attempts::PER_NAME);
        }

        // One window later the old failures no longer count: this is the first of a new series.
        $state = Attempts::failed($state, self::NOW + Attempts::WINDOW, Attempts::PER_NAME);

        $this->assertSame([self::NOW + Attempts::WINDOW], $state['failures']);
        $this->assertSame(0, Attempts::lockedFor($state, self::NOW + Attempts::WINDOW));
    }

    public function test_the_address_has_a_limit_of_its_own(): void
    {
        $state = null;

        for ($i = 0; $i < Attempts::PER_ADDRESS - 1; $i++) {
            $state = Attempts::failed($state, self::NOW, Attempts::PER_ADDRESS);
        }

        $this->assertSame(0, Attempts::lockedFor($state, self::NOW));
        $this->assertSame(Attempts::WINDOW, Attempts::lockedFor(Attempts::failed($state, self::NOW, Attempts::PER_ADDRESS), self::NOW));
        $this->assertGreaterThan(Attempts::PER_NAME, Attempts::PER_ADDRESS);
    }

    public function test_a_state_is_kept_until_its_lock_and_its_last_failure_are_over(): void
    {
        $this->assertSame(0, Attempts::keepFor(null, self::NOW));
        $this->assertSame(Attempts::WINDOW, Attempts::keepFor(Attempts::failed(null, self::NOW, Attempts::PER_NAME), self::NOW));
        $this->assertSame(Attempts::WINDOW - 60, Attempts::keepFor(Attempts::failed(null, self::NOW, Attempts::PER_NAME), self::NOW + 60));
        $this->assertSame(0, Attempts::keepFor(['failures' => [self::NOW - Attempts::WINDOW], 'until' => 0], self::NOW));
        $this->assertSame(300, Attempts::keepFor(['failures' => [], 'until' => self::NOW + 300], self::NOW));
    }

    public function test_a_connection_counts_each_name_and_all_names_together(): void
    {
        $state = null;

        for ($i = 0; $i < Attempts::PER_NAME; $i++) {
            $state = Attempts::failedWith($state, 'erika', self::NOW + $i);
        }

        $now = self::NOW + Attempts::PER_NAME;

        // The name is locked at this connection; another name is not.
        $this->assertGreaterThan(0, Attempts::waitFor($state, 'erika', $now));
        $this->assertSame(0, Attempts::waitFor($state, 'max', $now));
        $this->assertCount(Attempts::PER_NAME, $state['failures']);

        // Many names: the connection is locked for every name, also one never tried.
        for ($i = 0; $i < Attempts::PER_ADDRESS - Attempts::PER_NAME; $i++) {
            $state = Attempts::failedWith($state, 'name-'.$i, $now);
        }

        $this->assertSame(Attempts::WINDOW, Attempts::waitFor($state, 'jemand', $now));
    }

    public function test_a_login_that_succeeds_forgives_its_name_but_not_the_connection(): void
    {
        $state = null;

        for ($i = 0; $i < Attempts::PER_NAME - 1; $i++) {
            $state = Attempts::failedWith($state, 'erika', self::NOW);
            $state = Attempts::failedWith($state, 'max', self::NOW);
        }

        $state = Attempts::succeededWith($state, 'erika');

        $this->assertArrayNotHasKey('erika', $state['names']);
        $this->assertCount(Attempts::PER_NAME - 1, $state['names']['max']['failures']);
        $this->assertCount(2 * (Attempts::PER_NAME - 1), $state['failures']);
    }

    public function test_names_whose_failures_are_over_are_forgotten_and_the_record_stays_small(): void
    {
        $state = Attempts::failedWith(null, 'alt', self::NOW);
        $state = Attempts::failedWith($state, 'neu', self::NOW + Attempts::WINDOW);

        $this->assertSame(['neu'], array_keys($state['names']));
        $this->assertSame(Attempts::WINDOW, Attempts::keepConnectionFor($state, self::NOW + Attempts::WINDOW));
        $this->assertSame(0, Attempts::keepConnectionFor($state, self::NOW + 2 * Attempts::WINDOW));
    }

    public function test_a_locked_name_keeps_the_record_alive_until_its_lock_is_over(): void
    {
        $state = null;

        for ($i = 0; $i < Attempts::PER_NAME; $i++) {
            $state = Attempts::failedWith($state, 'erika', self::NOW);
        }

        $state['failures'] = [];

        $this->assertSame(Attempts::WINDOW - 60, Attempts::keepConnectionFor($state, self::NOW + 60));
    }

    public function test_anything_that_is_not_a_connection_record_counts_as_none(): void
    {
        $this->assertSame(['failures' => [], 'until' => 0, 'names' => []], Attempts::connection(false));
        $this->assertSame(['failures' => [], 'until' => 0, 'names' => ['ok' => ['failures' => [], 'until' => 0]]], Attempts::connection(['names' => ['ok' => 'garbage', 7 => [], '' => []]]));
        $this->assertSame(0, Attempts::waitFor('garbage', 'erika', self::NOW));
    }

    /**
     * What a transient gives back when there is none, or when something else wrote it.
     */
    #[DataProvider('strangeStates')]
    public function test_anything_that_is_not_a_state_counts_as_no_failures(mixed $state): void
    {
        $this->assertSame(['failures' => [], 'until' => 0], Attempts::normalised($state));
        $this->assertSame(0, Attempts::lockedFor($state, self::NOW));
        $this->assertSame([self::NOW], Attempts::failed($state, self::NOW, Attempts::PER_NAME)['failures']);
    }

    public static function strangeStates(): array
    {
        return [
            'no transient' => [false],
            'nothing' => [null],
            'a string' => ['locked'],
            'wrong types' => [['failures' => 'many', 'until' => '9999999999']],
            'times as strings' => [['failures' => ['1800000000'], 'until' => null]],
        ];
    }
}
