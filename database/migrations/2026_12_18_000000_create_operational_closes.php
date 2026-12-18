<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Operational close ("cierre operario"): an accounting period marker, NOT a money fact.
 *
 * A close records a cutoff business date that becomes the default reporting period start
 * ("desde el último cierre"): sales and ledger movements on or after `cutoff_date` belong
 * to the current open period, earlier ones to a previous (closed) period. The close writes
 * NOTHING to the ledger and never resets wallet balances (balances stay cumulative = real
 * money); it only moves the reporting boundary.
 *
 * The latest close is reopenable (recorded who/when); reopening makes the previous close the
 * active boundary again, or all-time when none remains. Rows are immutable except the reopen
 * fields and are never hard-deleted. Additive only: no existing row is read or rewritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table operational_closes (
                id bigserial primary key,
                restaurant_id bigint not null
                    default nullif(current_setting('app.current_restaurant_id', true), '')::bigint
                    constraint operational_closes_restaurant_id_foreign references restaurants (id) on delete restrict,
                cutoff_date date not null,
                note varchar(500) null,
                closed_by bigint not null
                    constraint operational_closes_closed_by_foreign references users (id) on delete restrict,
                reopened_at timestamp(0) without time zone null,
                reopened_by bigint null
                    constraint operational_closes_reopened_by_foreign references users (id) on delete restrict,
                created_at timestamp(0) without time zone null,
                updated_at timestamp(0) without time zone null,
                constraint operational_closes_reopen_valid check ((reopened_at is null) = (reopened_by is null)),
                constraint operational_closes_note_valid check (note is null or length(btrim(note)) > 0)
            );
            create index operational_closes_restaurant_id_index on operational_closes (restaurant_id);
            create index operational_closes_boundary_index on operational_closes (restaurant_id, cutoff_date);
            create unique index operational_closes_active_cutoff_unique
                on operational_closes (restaurant_id, cutoff_date) where reopened_at is null;

            create or replace function operational_closes_guard_mutation() returns trigger language plpgsql as $$
            begin
                if TG_OP = 'DELETE' then
                    raise exception 'operational_closes rows cannot be deleted; reopen instead' using errcode = '55000';
                end if;
                if NEW.id <> OLD.id
                    or NEW.restaurant_id <> OLD.restaurant_id
                    or NEW.cutoff_date <> OLD.cutoff_date
                    or NEW.closed_by <> OLD.closed_by
                    or NEW.note is distinct from OLD.note
                    or NEW.created_at is distinct from OLD.created_at
                then
                    raise exception 'operational_closes rows are immutable except reopening' using errcode = '55000';
                end if;
                if OLD.reopened_at is not null then
                    raise exception 'an operational close reopen is final' using errcode = '55000';
                end if;
                return NEW;
            end $$;
            create trigger operational_closes_guard before update or delete on operational_closes
                for each row execute function operational_closes_guard_mutation();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('operational_closes')->exists()) {
            throw new RuntimeException('Operational close history exists; migrate forward instead of rolling back.');
        }
        DB::unprepared(<<<'SQL'
            drop table operational_closes;
            drop function operational_closes_guard_mutation();
            SQL);
    }
};
