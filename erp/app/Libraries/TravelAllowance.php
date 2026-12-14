<?php

namespace App\Libraries;

/**
 * Travel (petrol) allowance from GPS check-ins.
 *
 * Each day of a person: office → check-in 1 → check-in 2 → … → office (the return only when it is switched on).
 * Days tracked with "Start my day" use the km actually driven (GPS track) instead.
 * Straight-line distance between the points × the road factor (roads are longer than a straight line, 1.3 by
 * default) gives the km; km × the person's rate per km gives the amount.
 */
class TravelAllowance
{
    /** Default ₹ per km, the road factor, whether the way back to the office counts, and each person's own rate. */
    public static function config(): array
    {
        $rates = json_decode((string) setting('Solar.travelRates'), true);

        return [
            'rate'   => max(0, (float) (setting('Solar.travelRate') ?? 3.5)),
            'factor' => min(3, max(1, (float) (setting('Solar.travelRoadFactor') ?: 1.3))),
            'return' => (bool) (setting('Solar.travelReturn') ?? true),
            'rates'  => is_array($rates) ? array_map('floatval', $rates) : [],
            'office' => FieldMap::office(),
        ];
    }

    /** Saves the rates (Settings → Travel allowance): rate, factor, return, rates[userId]. */
    public static function saveRates(array $p): void
    {
        $rates = [];
        foreach ((array) ($p['rates'] ?? []) as $uid => $r) {
            if ((int) $uid > 0 && is_numeric($r) && $r !== '') {
                $rates[(int) $uid] = round(max(0, (float) $r), 2);
            }
        }
        setting()->set('Solar.travelRate', (string) round(max(0, (float) ($p['rate'] ?? 0)), 2));
        setting()->set('Solar.travelRoadFactor', (string) min(3, max(1, (float) ($p['factor'] ?? 1.3))));
        setting()->set('Solar.travelReturn', ! empty($p['return']));
        setting()->set('Solar.travelRates', json_encode($rates));
    }

    public static function rateFor(int $userId, ?array $cfg = null): float
    {
        $cfg ??= self::config();

        return (float) ($cfg['rates'][$userId] ?? $cfg['rate']);
    }

    /**
     * Day-by-day travel of one person: [date => [visits, first, last, km, stops => [[time, name, kind, lat, lng, leg_km]]]].
     */
    public static function days(int $userId, string $from, string $to, ?array $cfg = null): array
    {
        $cfg ??= self::config();
        $rows = db_connect()->table('checkins k')->select('k.*, l.name AS lead_name, c.name AS customer_name, fp.name AS place_name')
            ->join('leads l', 'l.id = k.lead_id', 'left')->join('customers c', 'c.id = k.customer_id', 'left')
            ->join('field_places fp', "fp.id = k.ref_id AND k.kind = 'place'", 'left')
            ->where('k.user_id', $userId)->where('k.created_at >=', $from . ' 00:00:00')->where('k.created_at <=', $to . ' 23:59:59')
            ->orderBy('k.created_at')->orderBy('k.id')->get()->getResultArray();
        $byDay = [];
        foreach ($rows as $r) {
            $byDay[substr($r['created_at'], 0, 10)][] = $r;
        }
        $out    = [];
        $radius = (int) setting('Solar.checkinRadiusM') ?: 300;
        foreach ($byDay as $d => $list) {
            $prev  = $cfg['office'];
            $m     = 0;
            $stops = [];
            foreach ($list as $r) {
                $here = [(float) $r['latitude'], (float) $r['longitude']];
                $leg  = $prev ? FieldMap::metres($prev[0], $prev[1], $here[0], $here[1]) : 0;
                $m   += $leg;
                $stops[] = ['time' => substr($r['created_at'], 11, 5), 'name' => (string) ($r['lead_name'] ?: ($r['customer_name'] ?: ($r['place_name'] ?: $r['note']))), 'kind' => $r['kind'],
                    'lat' => $here[0], 'lng' => $here[1], 'leg_km' => round($leg * $cfg['factor'] / 1000, 1),
                    'away' => $r['distance_m'] !== null && (int) $r['distance_m'] > $radius ? (int) $r['distance_m'] : null];
                $prev = $here;
            }
            $back = 0;
            if ($cfg['return'] && $cfg['office'] && $prev) {
                $back = FieldMap::metres($prev[0], $prev[1], $cfg['office'][0], $cfg['office'][1]);
                $m   += $back;
            }
            $out[$d] = ['visits' => count($list), 'first' => substr($list[0]['created_at'], 11, 5), 'last' => substr(end($list)['created_at'], 11, 5),
                'km' => round($m * $cfg['factor'] / 1000, 1), 'back_km' => round($back * $cfg['factor'] / 1000, 1), 'stops' => $stops,
                'away' => count(array_filter($stops, static fn ($x) => $x['away'] !== null)), 'tracked' => false];
        }
        // Days with automatic tracking (Start my day): the km actually driven replaces the check-in estimate.
        try {
            foreach (FieldTrack::kmByDay($userId, $from, $to) as $d => $km) {
                if ($km <= 0) {
                    continue;
                }
                $out[$d] ??= ['visits' => 0, 'first' => '', 'last' => '', 'back_km' => 0, 'stops' => [], 'away' => 0];
                $out[$d]['km']      = round($km, 1);
                $out[$d]['back_km'] = 0;
                $out[$d]['tracked'] = true;
            }
            ksort($out);
        } catch (\Throwable $e) {
            // tracking tables not there yet (database update pending)
        }

        return $out;
    }

    /** One line per person with check-ins (or a claim) in the period. $userId null = everyone. */
    public static function summary(string $from, string $to, ?int $userId = null): array
    {
        $db  = db_connect();
        $cfg = self::config();
        $b   = $db->table('checkins')->distinct()->select('user_id')->where('created_at >=', $from . ' 00:00:00')->where('created_at <=', $to . ' 23:59:59');
        if ($userId) {
            $b->where('user_id', $userId);
        }
        $ids = array_map('intval', array_column($b->get()->getResultArray(), 'user_id'));
        if ($db->tableExists('field_days')) {
            $t = $db->table('field_days')->distinct()->select('user_id')->where('day >=', $from)->where('day <=', $to)->where('km >', 0);
            if ($userId) {
                $t->where('user_id', $userId);
            }
            $ids = array_merge($ids, array_map('intval', array_column($t->get()->getResultArray(), 'user_id')));
        }
        foreach (self::claims($from, $to, $userId) as $c) {
            $ids[] = (int) $c['user_id'];
        }
        $ids = array_values(array_unique($ids));
        if (! $ids) {
            return [];
        }
        $names = array_column($db->table('users')->select('id, username')->whereIn('id', $ids)->get()->getResultArray(), 'username', 'id');
        $out   = [];
        foreach ($ids as $id) {
            $days = self::days($id, $from, $to, $cfg);
            $rate = self::rateFor($id, $cfg);
            $km   = round(array_sum(array_column($days, 'km')), 1);
            $out[] = ['user_id' => $id, 'name' => (string) ($names[$id] ?? '#' . $id), 'days' => count($days), 'visits' => array_sum(array_column($days, 'visits')), 'away' => array_sum(array_column($days, 'away')),
                'km' => $km, 'rate' => $rate, 'amount' => round($km * $rate), 'claim' => self::claimFor($id, $from, $to)];
        }
        usort($out, static fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $out;
    }

    /** Claims overlapping a period. */
    public static function claims(string $from, string $to, ?int $userId = null): array
    {
        $b = db_connect()->table('travel_claims t')->select('t.*, u.username, a.username AS approved_name')
            ->join('users u', 'u.id = t.user_id', 'left')->join('users a', 'a.id = t.approved_by', 'left')
            ->where('t.period_from <=', $to)->where('t.period_to >=', $from);
        if ($userId) {
            $b->where('t.user_id', $userId);
        }

        return $b->orderBy('t.period_from', 'DESC')->orderBy('t.id', 'DESC')->get()->getResultArray();
    }

    public static function claimFor(int $userId, string $from, string $to): ?array
    {
        return self::claims($from, $to, $userId)[0] ?? null;
    }

    /** Approves a person's travel for a period (km can be corrected). Refuses a period that overlaps an earlier claim. */
    public static function approve(int $userId, string $from, string $to, ?float $km, ?float $rate, string $note, int $by): int
    {
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if (self::claimFor($userId, $from, $to)) {
            throw new \RuntimeException('Travel in this period is already approved for this person. Undo that claim first, or choose dates after it.');
        }
        $cfg  = self::config();
        $days = self::days($userId, $from, $to, $cfg);
        $gps  = round(array_sum(array_column($days, 'km')), 1);
        $km   = $km === null ? $gps : round(max(0, $km), 1);
        $rate = $rate === null ? self::rateFor($userId, $cfg) : round(max(0, $rate), 2);
        if ($km <= 0) {
            throw new \RuntimeException('No travel to approve in this period.');
        }
        $db = db_connect();
        $db->table('travel_claims')->insert(['user_id' => $userId, 'period_from' => $from, 'period_to' => $to, 'days' => count($days),
            'visits' => array_sum(array_column($days, 'visits')), 'gps_km' => $gps, 'km' => $km, 'rate' => $rate, 'amount' => round($km * $rate),
            'status' => 'approved', 'note' => $note !== '' ? mb_substr($note, 0, 255) : null, 'approved_by' => $by, 'approved_at' => date('Y-m-d H:i:s')]);

        return (int) $db->insertID();
    }
}
