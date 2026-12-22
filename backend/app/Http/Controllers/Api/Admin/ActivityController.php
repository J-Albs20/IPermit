<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\SanitaryOrder;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Administrator only: which account added which documents, and when.
 * A document records its author as an entity no (created_by). An office account is known by its own entity no; an
 * inspector's inspections are recorded under the inspector's entity no in the personnel list, so both count for the account.
 */
class ActivityController extends Controller
{
    /** type key => [table, id column, label]. */
    private const TABLES = [
        'permits' => ['sanitary_permit', 'permit_id', 'Sanitary permit'],
        'health_cards' => ['sanitary_healthcard', 'healthcard_id', 'Health certificate'],
        'inspections' => ['sanitary_inspection', 'inspection_id', 'Inspection'],
        'sanitary_orders' => ['sanitary_orders', 'id', 'Sanitary order'],
    ];

    /** GET /api/admin/activity?from=&to= : every account with what it added in the period. */
    public function index(Request $request)
    {
        [$from, $to] = $this->range($request);
        $owners = $this->owners();

        $perUser = [];
        $unlinked = $this->emptyCounts();
        $series = collect();
        $totals = $this->emptyCounts();

        foreach ($this->rows($from, $to) as $d) {
            $totals[$d['type']]++;
            $series->push($d);
            if (($uid = $owners[$d['by']] ?? null) === null) {
                $unlinked[$d['type']]++;
            } else {
                $perUser[$uid] ??= $this->emptyCounts();
                $perUser[$uid][$d['type']]++;
            }
        }

        $seen = $this->firstAndLast();
        $accounts = User::with('personnel:id,entity_no')->orderBy('name')->get()->map(function (User $u) use ($perUser, $seen) {
            $counts = $perUser[$u->id] ?? $this->emptyCounts();
            $mine = collect($this->entityNos($u))->map(fn ($no) => $seen[$no] ?? null)->filter();

            return [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'is_active' => (bool) $u->is_active,
                'counts' => $counts, 'total' => array_sum($counts),
                'first_at' => $mine->pluck('first')->min(), 'last_at' => $mine->pluck('last')->max(),
            ];
        })->sortByDesc('total')->values();

        return response()->json([
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totals' => $totals + ['all' => array_sum($totals)],
            'accounts' => $accounts,
            'unlinked' => $unlinked + ['total' => array_sum($unlinked)],
            'series' => $this->bucketed($series, $from, $to),
        ]);
    }

    /** GET /api/admin/activity/{user}?from=&to= : one account in detail. */
    public function show(Request $request, User $user)
    {
        [$from, $to] = $this->range($request);
        $rows = $this->rows($from, $to, $this->entityNos($user));

        $counts = $this->emptyCounts();
        $hours = array_fill(0, 24, 0);
        $weekdays = array_fill(0, 7, 0);   // 0 = Monday
        foreach ($rows as $d) {
            $counts[$d['type']]++;
            $hours[$d['at']->hour]++;
            $weekdays[$d['at']->dayOfWeekIso - 1]++;
        }

        return response()->json([
            'account' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'is_active' => (bool) $user->is_active],
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'counts' => $counts + ['all' => array_sum($counts)],
            'series' => $this->bucketed($rows, $from, $to),
            'by_hour' => $hours,
            'by_weekday' => $weekdays,
            'recent' => $this->recent($this->entityNos($user), $from, $to),
        ]);
    }

    // ------------------------------------------------------------------------------------------------

    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : $to->copy()->subDays(29)->startOfDay();

        return [$from, $to];
    }

    private function emptyCounts(): array
    {
        return array_fill_keys(array_keys(self::TABLES), 0);
    }

    /** The entity nos a user's documents may carry. */
    private function entityNos(User $u): array
    {
        return array_values(array_filter(array_unique([$u->entity_no, $u->personnel?->entity_no])));
    }

    /** entity no => user id. */
    private function owners(): array
    {
        $map = [];
        foreach (User::with('personnel:id,entity_no')->get() as $u) {
            foreach ($this->entityNos($u) as $no) {
                $map[$no] ??= $u->id;
            }
        }

        return $map;
    }

    private function hasAuthor(string $table): bool
    {
        return Schema::hasColumn($table, 'created_by');
    }

    /** Documents made in the period: [type, by (entity no), at (Carbon)]. $nos limits it to those authors. */
    private function rows(Carbon $from, Carbon $to, ?array $nos = null): Collection
    {
        $out = collect();
        foreach (self::TABLES as $type => [$table]) {
            if (! $this->hasAuthor($table)) {
                continue;
            }
            $q = DB::table($table)->whereBetween('created_at', [$from, $to]);
            if ($nos !== null) {
                $q->whereIn('created_by', $nos ?: ['-']);
            }
            foreach ($q->get(['created_by', 'created_at']) as $r) {
                $out->push(['type' => $type, 'by' => $r->created_by, 'at' => Carbon::parse($r->created_at)]);
            }
        }

        return $out;
    }

    /** entity no => the first and the last time anything was added under it (all time). */
    private function firstAndLast(): array
    {
        $seen = [];
        foreach (self::TABLES as [$table]) {
            if (! $this->hasAuthor($table)) {
                continue;
            }
            $rows = DB::table($table)->whereNotNull('created_by')->groupBy('created_by')
                ->get(['created_by', DB::raw('min(created_at) as first_at'), DB::raw('max(created_at) as last_at')]);
            foreach ($rows as $r) {
                $s = $seen[$r->created_by] ?? ['first' => null, 'last' => null];
                $seen[$r->created_by] = [
                    'first' => collect([$s['first'], $r->first_at])->filter()->min(),
                    'last' => collect([$s['last'], $r->last_at])->filter()->max(),
                ];
            }
        }

        return $seen;
    }

    /** Counts per day for a short period, per week for a longer one and per month for a long one. */
    private function bucketed(Collection $rows, Carbon $from, Carbon $to): array
    {
        $days = $from->diffInDays($to) + 1;
        $unit = $days <= 31 ? 'day' : ($days <= 120 ? 'week' : 'month');
        $start = fn (Carbon $d) => match ($unit) { 'day' => $d->copy()->startOfDay(), 'week' => $d->copy()->startOfWeek(), default => $d->copy()->startOfMonth() };

        $points = [];
        for ($c = $start($from); $c <= $to; $c = match ($unit) { 'day' => $c->copy()->addDay(), 'week' => $c->copy()->addWeek(), default => $c->copy()->addMonth() }) {
            $points[$c->toDateString()] = ['label' => $unit === 'month' ? $c->format('M Y') : $c->format('M j')] + $this->emptyCounts();
        }
        foreach ($rows as $d) {
            $key = $start($d['at'])->toDateString();
            if (isset($points[$key])) {
                $points[$key][$d['type']]++;
            }
        }

        return ['unit' => $unit, 'points' => array_values($points)];
    }

    /** The latest documents of these authors in the period, with what they are for. */
    private function recent(array $nos, Carbon $from, Carbon $to, int $limit = 40): array
    {
        if (! $nos) {
            return [];
        }
        $between = fn ($q) => $q->whereIn('created_by', $nos)->whereBetween('created_at', [$from, $to])->latest('created_at')->limit($limit);
        $items = collect();

        if ($this->hasAuthor('sanitary_permit')) {
            $between(Permit::query()->with('business'))->get()->each(fn ($p) => $items->push([
                'type' => 'permits', 'label' => self::TABLES['permits'][2], 'number' => $p->permit_id, 'subject' => $p->business?->business_name, 'at' => $p->created_at,
            ]));
        }
        if ($this->hasAuthor('sanitary_healthcard')) {
            // the select leaves out the photo, which is large
            $between(HealthCard::query()->select(['healthcard_id', 'full_name', 'created_by', 'created_at']))->get()->each(fn ($c) => $items->push([
                'type' => 'health_cards', 'label' => self::TABLES['health_cards'][2], 'number' => $c->healthcard_id, 'subject' => $c->full_name, 'at' => $c->created_at,
            ]));
        }
        if ($this->hasAuthor('sanitary_inspection')) {
            $between(Inspection::query()->with('establishment'))->get()->each(fn ($i) => $items->push([
                'type' => 'inspections', 'label' => self::TABLES['inspections'][2], 'number' => $i->inspection_id, 'subject' => $i->establishment?->business_name, 'at' => $i->created_at,
            ]));
        }
        if ($this->hasAuthor('sanitary_orders')) {
            $between(SanitaryOrder::query()->with('establishment:id,business_name'))->get()->each(fn ($o) => $items->push([
                'type' => 'sanitary_orders', 'label' => self::TABLES['sanitary_orders'][2], 'number' => "Order {$o->sequence}", 'subject' => $o->establishment?->business_name, 'at' => $o->created_at,
            ]));
        }

        return $items->filter(fn ($i) => $i['at'])->sortByDesc('at')->take($limit)
            ->map(fn ($i) => ['at' => $i['at']->format('Y-m-d H:i:s')] + Arr::except($i, ['at']))->values()->all();
    }
}
