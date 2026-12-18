<?php

namespace Tests\Feature\Management;

use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Management\Models\OperationalClose;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class OperationalCloseSurfaceTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/management/operational-close';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-08-19 15:00:00 UTC'));
    }

    public function test_accountant_can_view_the_all_time_period(): void
    {
        $this->actingAs(User::factory()->withRole(Role::Accountant)->create())
            ->get(self::URL)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/management/operational-close')
            ->where('business_today', '2026-08-19')
            ->where('overview.open_period.since_date', null)
            ->where('overview.open_period.label', 'Desde siempre')
            ->where('overview.open_period.is_all_time', true)
            ->where('overview.active_close_id', null)
            ->where('overview.can_reopen', false)->has('overview.closes', 0));
    }

    public function test_index_requires_finance_view_and_authentication(): void
    {
        $this->get(self::URL)->assertRedirect('/login');
        $this->actingAs(User::factory()->withRole(Role::Kitchen)->create())->get(self::URL)->assertForbidden();
    }

    public function test_owner_and_manager_can_close_without_writing_money(): void
    {
        foreach ([Role::Owner, Role::Manager] as $index => $role) {
            $user = User::factory()->withRole($role)->create();
            $date = '2026-08-'.(18 + $index);
            $this->actingAs($user)->from(self::URL)->post(self::URL, ['cutoff_date' => $date, 'note' => 'Cierre de prueba'])
                ->assertRedirect(self::URL)->assertSessionHasNoErrors()->assertSessionHas('success', 'Período cerrado.');
            $close = OperationalClose::query()->latest('id')->firstOrFail();
            $this->get(self::URL)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('overview.open_period.since_date', $date)
                ->where('overview.open_period.label', 'Desde el '.(18 + $index).'/08/2026')
                ->where('overview.open_period.is_all_time', false)
                ->where('overview.active_close_id', $close->id)->where('overview.can_reopen', true)
                ->where('overview.closes.0.closed_by_name', $user->name)
                ->where('overview.closes.0.note', 'Cierre de prueba')->where('overview.closes.0.is_active', true));
        }
        $this->assertDatabaseCount('operational_closes', 2);
        $this->assertDatabaseCount('financial_transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    public function test_accountant_cannot_close_or_reopen(): void
    {
        $manager = User::factory()->withRole(Role::Manager)->create();
        $this->actingAs($manager)->post(self::URL, ['cutoff_date' => '2026-08-18'])->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->withRole(Role::Accountant)->create());
        $this->post(self::URL, ['cutoff_date' => '2026-08-19'])->assertForbidden();
        $this->post(self::URL.'/reopen')->assertForbidden();
        $this->get(self::URL)->assertInertia(fn (Assert $page) => $page
            ->where('overview.open_period.since_date', '2026-08-18')->has('overview.closes', 1)
            ->where('overview.closes.0.reopened_at', null));
        $this->assertDatabaseCount('operational_closes', 1);
    }

    public function test_manager_can_reopen_latest_then_previous_and_keep_history(): void
    {
        $manager = User::factory()->withRole(Role::Manager)->create();
        $this->actingAs($manager);
        foreach (['2026-08-18', '2026-08-19'] as $date) {
            $this->post(self::URL, ['cutoff_date' => $date])->assertSessionHasNoErrors();
        }
        $this->from(self::URL)->post(self::URL.'/reopen')->assertRedirect(self::URL)
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Período reabierto.');
        $this->get(self::URL)->assertInertia(fn (Assert $page) => $page
            ->where('overview.open_period.since_date', '2026-08-18')->has('overview.closes', 2)
            ->where('overview.closes.0.is_active', false)
            ->where('overview.closes.0.reopened_by_name', $manager->name)
            ->where('overview.closes.0.reopened_at', '2026-08-19T15:00:00+00:00')
            ->where('overview.closes.1.is_active', true));
        $this->post(self::URL.'/reopen')->assertSessionHasNoErrors();
        $this->get(self::URL)->assertInertia(fn (Assert $page) => $page
            ->where('overview.open_period.since_date', null)->where('overview.can_reopen', false)->has('overview.closes', 2));
        $this->post(self::URL.'/reopen')->assertSessionHasErrors(['close' => 'No hay un cierre activo para reabrir.']);
        $this->assertDatabaseCount('operational_closes', 2);
        $this->assertDatabaseCount('financial_transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    public function test_invalid_cutoffs_and_notes_leave_the_period_unchanged(): void
    {
        $this->actingAs(User::factory()->withRole(Role::Owner)->create());
        $this->post(self::URL, ['cutoff_date' => '2026-08-18'])->assertSessionHasNoErrors();
        foreach ([
            [['cutoff_date' => '2026-08-20'], 'cutoff_date'],
            [['cutoff_date' => '19/08/2026'], 'cutoff_date'],
            [[], 'cutoff_date'],
            [['cutoff_date' => '2026-08-18'], 'cutoff_date'],
            [['cutoff_date' => '2026-08-17'], 'cutoff_date'],
            [['cutoff_date' => '2026-08-19', 'note' => str_repeat('a', 501)], 'note'],
        ] as [$payload, $error]) {
            $this->from(self::URL)->post(self::URL, $payload)->assertRedirect(self::URL)->assertSessionHasErrors($error);
            $this->get(self::URL)->assertInertia(fn (Assert $page) => $page
                ->where('overview.open_period.since_date', '2026-08-18')->has('overview.closes', 1));
            $this->assertDatabaseCount('operational_closes', 1);
            $this->assertDatabaseCount('financial_transactions', 0);
            $this->assertDatabaseCount('ledger_entries', 0);
        }
    }
}
