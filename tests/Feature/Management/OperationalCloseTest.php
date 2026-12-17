<?php

namespace Tests\Feature\Management;

use App\Modules\Identity\Models\User;
use App\Modules\Management\Actions\CreateOperationalClose;
use App\Modules\Management\Actions\ReopenLatestOperationalClose;
use App\Modules\Management\Models\OperationalClose;
use App\Modules\Management\Queries\ResolveActiveClose;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class OperationalCloseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-08-19 15:00:00 UTC'));
    }

    public function test_database_defines_the_operational_close_guard_and_constraints(): void
    {
        $constraints = DB::table('pg_constraint')->whereIn('conname', [
            'operational_closes_reopen_valid',
            'operational_closes_note_valid',
        ])->pluck('conname')->all();
        $this->assertEqualsCanonicalizing([
            'operational_closes_reopen_valid',
            'operational_closes_note_valid',
        ], $constraints);

        $this->assertSame(1, DB::table('pg_trigger')
            ->where('tgname', 'operational_closes_guard')
            ->where('tgisinternal', false)
            ->count());

        $this->assertSame(1, DB::table('pg_indexes')
            ->where('indexname', 'operational_closes_active_cutoff_unique')
            ->count());
    }

    public function test_creating_a_close_sets_the_active_boundary(): void
    {
        $admin = User::factory()->administrator()->create();

        $close = app(CreateOperationalClose::class)->execute(
            CarbonImmutable::parse('2026-08-10'),
            $admin->id,
            '  cierre de julio  ',
            CarbonImmutable::parse('2026-08-19'),
        );

        $this->assertSame('2026-08-10', $close->cutoff_date->toDateString());
        $this->assertSame($admin->id, $close->closed_by);
        $this->assertSame('cierre de julio', $close->note);
        $this->assertNull($close->reopened_at);

        $active = app(ResolveActiveClose::class)->execute();
        $this->assertNotNull($active);
        $this->assertSame($close->id, $active->id);
    }

    public function test_an_empty_note_is_stored_as_null(): void
    {
        $admin = User::factory()->administrator()->create();

        $close = app(CreateOperationalClose::class)->execute(
            CarbonImmutable::parse('2026-08-10'),
            $admin->id,
            '   ',
            CarbonImmutable::parse('2026-08-19'),
        );

        $this->assertNull($close->note);
    }

    public function test_creating_a_close_rejects_a_future_cutoff(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->expectException(ValidationException::class);
        app(CreateOperationalClose::class)->execute(
            CarbonImmutable::parse('2026-08-20'),
            $admin->id,
            null,
            CarbonImmutable::parse('2026-08-19'),
        );
    }

    public function test_creating_a_close_rejects_a_cutoff_not_after_the_active_close(): void
    {
        $admin = User::factory()->administrator()->create();
        $today = CarbonImmutable::parse('2026-08-19');
        app(CreateOperationalClose::class)->execute(CarbonImmutable::parse('2026-08-10'), $admin->id, null, $today);

        foreach (['2026-08-09', '2026-08-10'] as $cutoff) {
            try {
                app(CreateOperationalClose::class)->execute(CarbonImmutable::parse($cutoff), $admin->id, null, $today);
                $this->fail("Expected cutoff {$cutoff} to be rejected.");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(1, OperationalClose::count());
    }

    public function test_reopening_hands_the_boundary_back_to_the_previous_close(): void
    {
        $admin = User::factory()->administrator()->create();
        $today = CarbonImmutable::parse('2026-08-19');
        $first = app(CreateOperationalClose::class)->execute(CarbonImmutable::parse('2026-07-31'), $admin->id, null, $today);
        $second = app(CreateOperationalClose::class)->execute(CarbonImmutable::parse('2026-08-10'), $admin->id, null, $today);

        $reopened = app(ReopenLatestOperationalClose::class)->execute($admin->id, CarbonImmutable::now());
        $this->assertSame($second->id, $reopened->id);
        $this->assertNotNull($reopened->reopened_at);
        $this->assertSame($admin->id, $reopened->reopened_by);

        $this->assertSame($first->id, app(ResolveActiveClose::class)->execute()?->id);

        app(ReopenLatestOperationalClose::class)->execute($admin->id, CarbonImmutable::now());
        $this->assertNull(app(ResolveActiveClose::class)->execute());
    }

    public function test_reopening_without_an_active_close_fails(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->expectException(ValidationException::class);
        app(ReopenLatestOperationalClose::class)->execute($admin->id, CarbonImmutable::now());
    }

    public function test_after_reopening_a_date_can_be_closed_again(): void
    {
        $admin = User::factory()->administrator()->create();
        $today = CarbonImmutable::parse('2026-08-19');
        app(CreateOperationalClose::class)->execute(CarbonImmutable::parse('2026-08-10'), $admin->id, null, $today);
        app(ReopenLatestOperationalClose::class)->execute($admin->id, CarbonImmutable::now());

        $again = app(CreateOperationalClose::class)->execute(CarbonImmutable::parse('2026-08-10'), $admin->id, null, $today);
        $this->assertSame($again->id, app(ResolveActiveClose::class)->execute()?->id);
    }

    public function test_database_rejects_mutation_deletion_and_re_reopening(): void
    {
        $admin = User::factory()->administrator()->create();
        $today = CarbonImmutable::parse('2026-08-19');
        $close = app(CreateOperationalClose::class)->execute(CarbonImmutable::parse('2026-08-10'), $admin->id, null, $today);

        // Each DB-level rejection aborts its (sub)transaction, so wrap every one in its own
        // savepoint to keep the surrounding RefreshDatabase transaction usable.
        try {
            DB::transaction(fn () => DB::table('operational_closes')->where('id', $close->id)->update(['cutoff_date' => '2026-08-11']));
            $this->fail('Expected mutating an immutable field to be rejected.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(fn () => DB::table('operational_closes')->where('id', $close->id)->delete());
            $this->fail('Expected deletion to be rejected.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        app(ReopenLatestOperationalClose::class)->execute($admin->id, CarbonImmutable::now());

        try {
            DB::transaction(fn () => DB::table('operational_closes')->where('id', $close->id)->update([
                'reopened_at' => now(),
                'reopened_by' => $admin->id,
            ]));
            $this->fail('Expected re-reopening to be rejected.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
