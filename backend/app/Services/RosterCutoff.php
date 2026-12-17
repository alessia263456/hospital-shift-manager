<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RosterCutoff
{
    public function closesAt(string $month): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $month.'-01', 'Europe/Bucharest')->addMonth();
    }

    public function isOpen(string $month): bool
    {
        return Carbon::now('Europe/Bucharest')->lt($this->closesAt($month));
    }

    public function lockMonth(string $month): void
    {
        abort_unless($this->isOpen($month), 409, 'Perioada de modificare a registrului s-a încheiat.');
        $date = $month.'-01';
        DB::table('monthly_rosters')->insertOrIgnore(['roster_month' => $date, 'status' => 'empty', 'version' => 0, 'is_stale' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('monthly_rosters')->whereDate('roster_month', $date)->lockForUpdate()->first();
        abort_unless($this->isOpen($month), 409, 'Perioada de modificare a registrului s-a încheiat.');
    }

    public function assertUnpublished(string $month): void
    {
        abort_unless(! DB::table('monthly_rosters')->whereDate('roster_month', $month.'-01')->where('status', 'published')->exists(), 409, 'Un registru publicat poate fi modificat doar prin corectarea atribuirilor.');
    }

    public function bumpVersion(string $month): void
    {
        DB::table('monthly_rosters')->whereDate('roster_month', $month.'-01')->increment('version');
    }

    public function invalidateDraft(string $month): void
    {
        $next = Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m');
        DB::table('monthly_rosters')->whereIn('roster_month', [$month.'-01', $next.'-01'])->orderBy('roster_month')->lockForUpdate()->get();
        DB::table('monthly_rosters')->whereDate('roster_month', $month.'-01')->where('status', 'draft')
            ->update(['is_stale' => true, 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
        DB::table('monthly_rosters')->whereDate('roster_month', $next.'-01')->where('status', 'draft')
            ->update(['is_stale' => true, 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
    }

    public function invalidateFollowingDraft(string $month): void
    {
        $next = Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m');
        DB::table('monthly_rosters')->whereIn('roster_month', [$month.'-01', $next.'-01'])->orderBy('roster_month')->lockForUpdate()->get();
        DB::table('monthly_rosters')->whereDate('roster_month', $next.'-01')->where('status', 'draft')
            ->update(['is_stale' => true, 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
    }
}
