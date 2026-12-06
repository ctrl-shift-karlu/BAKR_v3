<?php

namespace App\Services;

use App\Models\Scholar;
use App\Models\Scholarship;
use App\Models\ScholarshipApplication;
use App\Models\ScholarshipMatch;
use App\Models\User;

/**
 * Public, aggregate-only statistics for the About page.
 *
 * Every number is read live from the database (fromDatabase()).
 *
 * Privacy rules enforced here, not in the view:
 *  - counts only, never individual rows, names, contact details, grades,
 *    income, documents, or free text;
 *  - shares are exact (they add up to 100); a group with no data has no row.
 */
class PublicAnalyticsService
{
    public const MIN_GROUP_SIZE = 10;

    /** The About page statistics, read live from the database (exact shares that add up to 100). */
    public function summary(): array
    {
        return $this->fromDatabase();
    }

    /**
     * Add stroke-dasharray geometry for a donut drawn on a circle of circumference 100.
     * Every group with data gets its slice.
     */
    public function donut(array $rows): array
    {
        $shown = array_sum(array_map(fn ($r) => $r['count'] ?? 0, $rows));
        $offset = 0.0;
        foreach ($rows as &$r) {
            $len = $shown > 0 && ! $r['hidden'] ? $r['count'] / $shown * 100 : 0;
            $r['dash'] = round(max($len - 0.6, 0), 2);   // small gap between slices
            $r['offset'] = round(-$offset, 2);
            $offset += $len;
        }

        return $rows;
    }

    /** The biggest $n groups plus one "other" group holding the rest, so the shares cover the whole. */
    private function topWithOther(array $counts, int $n, string $otherLabel): array
    {
        $top = array_slice($counts, 0, $n, true);
        $rest = array_sum(array_slice($counts, $n, null, true));

        return $rest > 0 ? $top + [$otherLabel => $rest] : $top;
    }

    /** A round axis step (1, 2, 5 × 10ⁿ) so four gridlines carry whole, readable numbers. */
    private function niceStep(float $raw): int
    {
        $raw = max($raw, 1);
        $mag = 10 ** floor(log10($raw));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($m * $mag >= $raw && fmod($m * $mag, 1) == 0) {
                return (int) ($m * $mag);
            }
        }

        return (int) (10 * $mag);
    }

    /** Points for the trend chart on a 600x220 canvas (padding 40/20/30/20), with a rounded 4-step axis. */
    private function trendGeometry(array $points): array
    {
        $n = count($points);
        $step = $this->niceStep(max(array_column($points, 'value') ?: [0]) / 4);
        $max = $step * 4;   // never 0 (no accounts yet)
        $coords = [];
        foreach ($points as $i => $p) {
            $x = $n > 1 ? 40 + $i * (540 / ($n - 1)) : 310;
            $y = 190 - ($p['value'] / $max) * 160;
            $coords[] = $p + ['x' => round($x, 1), 'y' => round($y, 1)];
        }
        $line = implode(' ', array_map(fn ($c, $i) => ($i ? 'L' : 'M').$c['x'].' '.$c['y'], $coords, array_keys($coords)));
        $area = $coords ? $line.' L'.end($coords)['x'].' 190 L'.$coords[0]['x'].' 190 Z' : '';

        $ticks = [];
        foreach (range(0, 4) as $k) {
            $ticks[] = ['value' => $step * $k, 'y' => 190 - $k * 40];
        }
        $last = $coords ? end($coords)['value'] : 0;
        $prev = $n > 1 ? $coords[$n - 2]['value'] : 0;

        return [
            'points' => $coords, 'line' => $line, 'area' => $area, 'max' => $max, 'ticks' => $ticks,
            'first' => $coords[0]['value'] ?? 0, 'last' => $last, 'added' => max(0, $last - $prev),
        ];
    }

    /**
     * Fixed About-page blocks. Office photo + details from the owner (2026-12-03).
     * The team section was removed from the About page (owner, 2026-12-03).
     */
    public function placeholders(): array
    {
        return [
            'office' => [
                'photo' => 'images/img/scholarship-office.jpg',
                'details' => [   // owner, 2026-12-03 (no contact person or number shown)
                    'Location' => '2nd Floor, Office of the Student Development and Services (OSDS) Building, DNSC Main Campus, New Visayas, Panabo City',
                    'Office hours' => 'Monday – Friday, 8:00 AM – 5:00 PM (standard government office hours; campus gate hours extend to Saturday)',
                ],
            ],
        ];
    }

    /**
     * Live numbers, read from the database on every page load (no cache, so the page
     * follows the data). Answers are encrypted, so campus and program are counted
     * in PHP after decryption; only counts ever leave this method.
     */
    private function fromDatabase(): array
    {
        $students = User::where('role', 'student')->where('status', 'active');

        $accounts = (clone $students)->count();

        // Running total of accounts at the end of each of the last 6 months.
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $end = now()->subMonthsNoOverflow($i)->endOfMonth();
            $trend[$end->format('M')] = (clone $students)->where('created_at', '<=', $end)->count();
        }

        $current = ScholarshipApplication::query()
            ->where('is_current', true)
            ->whereIn('user_id', (clone $students)->select('id'))
            ->get(['id', 'answers']);

        $campus = $program = [];
        foreach ($current as $app) {
            $a = (array) $app->answers;
            if (! empty($a['campus_name'])) {
                $campus[$a['campus_name']] = ($campus[$a['campus_name']] ?? 0) + 1;
            }
            if (! empty($a['program_name'])) {
                $program[$a['program_name']] = ($program[$a['program_name']] ?? 0) + 1;
            }
        }
        arsort($campus);
        arsort($program);

        // Matching results of current profiles against ACTIVE scholarships only. (The "How profiles match
        // scholarships" outcome chart was removed from the About page, owner 2026-12-03.)
        $matches = ScholarshipMatch::query()
            ->whereIn('scholarship_application_id', $current->pluck('id'))
            ->whereHas('scholarship', fn ($q) => $q->where('is_active', true));

        // Scholarships students match most: profiles with an Eligible / Nearly eligible result, per scholarship.
        $perScholarship = (clone $matches)->whereIn('status', ['eligible', 'possible'])
            ->selectRaw('scholarship_id, count(distinct scholarship_application_id) as n')
            ->groupBy('scholarship_id')->orderByDesc('n')->limit(5)
            ->pluck('n', 'scholarship_id');
        $names = Scholarship::whereIn('id', $perScholarship->keys())->get()->keyBy('id');
        $topScholarships = [];
        foreach ($perScholarship as $id => $n) {
            if ($names->has($id)) {
                $topScholarships[$names[$id]->shortName()] = (int) $n;
            }
        }
        $profiles = $current->count();
        $topRows = $this->prepare($topScholarships);
        foreach ($topRows as &$row) {   // share of ALL profiles, not of this top five
            $row['percent'] = ! $profiles ? null : (int) round($row['count'] / $profiles * 100);
        }
        unset($row);

        // Totals (2026-11-21): whole-system counts straight from the tables, so the page follows the data even
        // while every campus or program group is still under the privacy minimum. A total is not a group:
        // it names no campus, program or person.
        $scholarshipsListed = Scholarship::where('is_active', true)->count();
        $scholarsMonitored = Scholar::where('status', '!=', 'terminated')->count();

        return [
            'as_of' => now()->format('M j, Y g:i A'),
            'totals' => [
                ['label' => 'Student accounts', 'value' => $accounts, 'icon' => 'bi-people-fill'],
                ['label' => 'Profiles ready for matching', 'value' => $current->count(), 'icon' => 'bi-journal-check'],
                ['label' => 'Scholarships listed', 'value' => $scholarshipsListed, 'icon' => 'bi-award-fill'],
                ['label' => 'Scholars monitored', 'value' => $scholarsMonitored, 'icon' => 'bi-mortarboard-fill'],
            ],
            'charts' => [
                'trend' => [
                    'title' => 'Student accounts over time',
                    'note' => 'Running total of student accounts at the end of each month.',
                    // Running totals of ALL accounts (the latest equals the headline number), so none is hidden.
                    'geo' => $this->trendGeometry(array_map(fn ($label, $value) => ['label' => $label, 'value' => $value], array_keys($trend), $trend)),
                ],
                'campus' => [
                    'title' => 'Where students study',
                    'note' => 'Share of students by campus.',
                    'rows' => $this->donut($this->prepare($campus)),
                ],
                'top_scholarships' => [
                    'title' => 'Scholarships students match most',
                    'note' => 'Share of profiles that are eligible or nearly eligible for each scholarship.',
                    'rows' => $topRows,
                ],
                'programs' => [
                    'title' => 'Most common programs',
                    'note' => 'Share of all students: the five largest programs, then everything else.',
                    'rows' => $this->prepare($this->topWithOther($program, 5, 'Other programs')),
                ],
            ],
            'min_group' => self::MIN_GROUP_SIZE,
        ];
    }

    /**
     * Turn [label => count] into rows with each group's real share of the whole. The whole-number percentages
     * use the largest-remainder method, so they add up to exactly 100 (no 99 / 101 from rounding). A group with
     * no students has no row at all, so nothing is shown for data that does not exist yet.
     *
     * @param  array<string,int>  $counts
     * @return array<int,array{label:string,count:int,percent:int,hidden:bool}>
     */
    public function prepare(array $counts): array
    {
        $counts = array_filter($counts, fn ($c) => $c > 0);
        $total = array_sum($counts);
        if ($total === 0) {
            return [];
        }

        $exact = $floors = [];
        foreach ($counts as $label => $count) {
            $exact[$label] = $count / $total * 100;
            $floors[$label] = (int) floor($exact[$label]);
        }
        $left = 100 - array_sum($floors);
        $order = array_keys($exact);
        usort($order, fn ($a, $b) => ($exact[$b] - $floors[$b]) <=> ($exact[$a] - $floors[$a]));
        foreach (array_slice($order, 0, $left) as $label) {
            $floors[$label]++;
        }

        $rows = [];
        foreach ($counts as $label => $count) {
            $rows[] = ['label' => $label, 'count' => $count, 'percent' => $floors[$label], 'hidden' => false];
        }

        return $rows;
    }
}
