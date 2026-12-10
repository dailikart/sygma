<?php

namespace App\Libraries;

use RuntimeException;
use Throwable;

/**
 * Automatic travel tracking of field staff.
 *
 * The person taps "Start my day" once (normally at the office). While the day is on, the phone sends its GPS
 * position when it moves and every couple of minutes. From those points:
 *  - a STOP is a place where the person stayed within ~150 m for the stop time or longer (10 minutes by default,
 *    Travel allowance → rates). Traffic signals and short halts are shorter and are not stops.
 *  - a LEG is the travel between two stops: A → B, B → C, … with the km actually driven (sum of the GPS track).
 *    Where the phone sent nothing for a while (screen locked, no signal) the straight line × road factor is
 *    used for that part and the leg is marked "estimated".
 *  - each stop gets a name: the office, a saved place, a check-in, a lead / customer site nearby, or else the
 *    area name from OpenStreetMap (free; looked up once per spot and remembered).
 */
class FieldTrack
{
    public const STOP_RADIUS = 150;   // m: GPS wanders this much while standing still
    public const NAME_RADIUS = 250;   // m: a known site this close names the stop
    public const MAX_SPEED   = 45;    // m/s (162 km/h): faster jumps are GPS errors

    public static function stopMinutes(): int
    {
        return max(3, min(60, (int) (setting('Solar.trackStopMin') ?: 10)));
    }

    /** Today's day row of a person (any status), or null. */
    public static function today(int $userId): ?array
    {
        return db_connect()->table('field_days')->where(['user_id' => $userId, 'day' => date('Y-m-d')])->get()->getRowArray() ?: null;
    }

    /** Is today's tracking on? (Cached per request; false until the database update has run.) */
    public static function isOn(int $userId): bool
    {
        static $cache = [];
        if (! array_key_exists($userId, $cache)) {
            try {
                $d = self::today($userId);
                $cache[$userId] = $d && $d['status'] === 'on';
            } catch (Throwable $e) {
                $cache[$userId] = false;
            }
        }

        return $cache[$userId];
    }

    /** Start (or carry on) today's tracking from the current position. */
    public static function start(int $userId, float $lat, float $lng, ?int $acc): array
    {
        self::checkPoint($lat, $lng);
        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        // An earlier day left on (forgot to end it) ends at its last point.
        $db->table('field_days')->where('user_id', $userId)->where('status', 'on')->where('day <', date('Y-m-d'))
            ->set('status', 'ended')->set('ended_at', 'last_at', false)->update();
        $day = self::today($userId);
        if (! $day) {
            $db->table('field_days')->insert(['user_id' => $userId, 'day' => date('Y-m-d'), 'status' => 'on', 'started_at' => $now]);
            $day = self::today($userId);
        } elseif ($day['status'] !== 'on') {
            $db->table('field_days')->where('id', $day['id'])->update(['status' => 'on', 'ended_at' => null]);
        }
        self::save($day, [['lat' => $lat, 'lng' => $lng, 'acc' => $acc, 't' => time()]]);

        return self::today($userId);
    }

    /** End today's tracking (last position optional). Returns the day's km. */
    public static function end(int $userId, ?float $lat = null, ?float $lng = null, ?int $acc = null): float
    {
        $day = self::today($userId);
        if (! $day || $day['status'] !== 'on') {
            throw new RuntimeException('Your day is not started.');
        }
        if ($lat !== null && $lng !== null && self::validPoint($lat, $lng)) {
            self::save($day, [['lat' => $lat, 'lng' => $lng, 'acc' => $acc, 't' => time()]]);
        }
        try {
            self::autoVisit($userId);
        } catch (Throwable $e) {
        }
        $km = self::analyse((int) $day['id'], false)['km'];
        db_connect()->table('field_days')->where('id', $day['id'])->update(['status' => 'ended', 'ended_at' => date('Y-m-d H:i:s'), 'km' => $km]);

        return $km;
    }

    /**
     * Points from the phone: [{lat, lng, acc, t (unix seconds)}]. Only while today's day is on.
     * Returns how many were saved.
     */
    public static function addPoints(int $userId, array $points): int
    {
        $day = self::today($userId);
        if (! $day || $day['status'] !== 'on') {
            return 0;
        }
        $n = self::save($day, $points);
        if ($n) {
            $r = self::analyse((int) $day['id'], false);
            db_connect()->table('field_days')->where('id', $day['id'])->update(['km' => $r['km']]);
            try {
                self::autoVisit($userId, $r);
            } catch (Throwable $e) {
                log_message('warning', 'Auto visit: ' . $e->getMessage());
            }
        }

        return $n;
    }

    private static function save(array $day, array $points): int
    {
        $from = strtotime($day['day'] . ' 00:00:00');
        $to   = min(time() + 120, strtotime($day['day'] . ' 23:59:59'));
        $rows = [];
        foreach (array_slice($points, 0, 500) as $p) {
            $lat = (float) ($p['lat'] ?? 0);
            $lng = (float) ($p['lng'] ?? 0);
            $t   = (int) ($p['t'] ?? 0);
            if (! self::validPoint($lat, $lng) || $t < $from || $t > $to) {
                continue;
            }
            $acc = isset($p['acc']) && is_numeric($p['acc']) ? (int) min(65000, max(0, $p['acc'])) : null;
            $rows[date('Y-m-d H:i:s', $t)] = ['day_id' => (int) $day['id'], 'lat' => round($lat, 6), 'lng' => round($lng, 6), 'acc' => $acc, 'recorded_at' => date('Y-m-d H:i:s', $t)];
        }
        if (! $rows) {
            return 0;
        }
        $db = db_connect();
        $db->table('gps_points')->ignore(true)->insertBatch(array_values($rows));
        $last = $db->table('gps_points')->where('day_id', $day['id'])->orderBy('recorded_at', 'DESC')->limit(1)->get()->getRowArray();
        $db->table('field_days')->where('id', $day['id'])->update([
            'points' => $db->table('gps_points')->where('day_id', $day['id'])->countAllResults(),
            'last_at' => $last['recorded_at'], 'last_lat' => $last['lat'], 'last_lng' => $last['lng'],
        ]);

        return count($rows);
    }

    private static function validPoint(float $lat, float $lng): bool
    {
        return abs($lat) <= 90 && abs($lng) <= 180 && ! ($lat == 0 && $lng == 0);
    }

    private static function checkPoint(float $lat, float $lng): void
    {
        if (! self::validPoint($lat, $lng)) {
            throw new \InvalidArgumentException('No GPS location received. Turn on Location and try again.');
        }
    }

    /**
     * The day worked out: track, stops (A, B, C …), legs between them and total km.
     *
     * @return array{points: list<array>, stops: list<array>, legs: list<array>, km: float, estimated_km: float, moving_min: int}
     */
    public static function analyse(int $dayId, bool $names = true): array
    {
        $db   = db_connect();
        $day  = $db->table('field_days')->where('id', $dayId)->get()->getRowArray();
        $raw  = $db->table('gps_points')->select('lat, lng, acc, recorded_at')->where('day_id', $dayId)->orderBy('recorded_at')->get()->getResultArray();
        $cfg  = TravelAllowance::config();
        $stopSec = self::stopMinutes() * 60;

        // Clean: drop very inaccurate fixes and impossible jumps.
        $pts = [];
        foreach ($raw as $r) {
            $p = ['lat' => (float) $r['lat'], 'lng' => (float) $r['lng'], 'acc' => $r['acc'] === null ? null : (int) $r['acc'], 't' => strtotime($r['recorded_at'])];
            if ($pts && $p['acc'] !== null && $p['acc'] > 150) {
                continue;
            }
            if ($pts) {
                $q  = end($pts);
                $d  = FieldMap::metres($q['lat'], $q['lng'], $p['lat'], $p['lng']);
                $dt = max(1, $p['t'] - $q['t']);
                if ($d > 500 && $d / $dt > self::MAX_SPEED) {
                    continue;
                }
            }
            $pts[] = $p;
        }
        $n = count($pts);
        if ($n === 0) {
            return ['points' => [], 'stops' => [], 'legs' => [], 'km' => 0.0, 'estimated_km' => 0.0, 'moving_min' => 0, 'day' => $day];
        }

        // Stops: stayed within STOP_RADIUS of where they arrived for the stop time or longer.
        $spans = [];
        for ($i = 0; $i < $n;) {
            $j = $i;
            while ($j + 1 < $n && FieldMap::metres($pts[$i]['lat'], $pts[$i]['lng'], $pts[$j + 1]['lat'], $pts[$j + 1]['lng']) <= self::STOP_RADIUS) {
                $j++;
            }
            if ($pts[$j]['t'] - $pts[$i]['t'] >= $stopSec) {
                $spans[] = [$i, $j];
                $i = $j + 1;
            } else {
                $i++;
            }
        }
        // The start is always A; the last point is the end (or "now" while the day is on).
        if (! $spans || $spans[0][0] > 0) {
            array_unshift($spans, [0, 0]);
        }
        $ongoing = $day && $day['status'] === 'on' && $day['day'] === date('Y-m-d');
        if (end($spans)[1] < $n - 1) {
            $spans[] = [$n - 1, $n - 1, 'last'];
        }

        // Legs between stops; merge stops that are really the same place (a short drift away and back).
        $legs  = [];
        $stops = [];
        $km = $est = 0.0;
        $moving = 0;
        foreach ($spans as $k => $s) {
            $stop = self::stopFrom($pts, $s[0], $s[1]);
            $stop['last'] = isset($s[2]);
            if ($k > 0) {
                [$m, $e, $estimated] = self::legMetres($pts, $spans[$k - 1][1], $s[0], $cfg['factor']);
                $prev = end($stops);
                if ($m < 300 && ! $stop['last'] && FieldMap::metres($prev['lat'], $prev['lng'], $stop['lat'], $stop['lng']) <= self::STOP_RADIUS) {
                    $stops[count($stops) - 1]['leave'] = $stop['leave'];
                    $stops[count($stops) - 1]['minutes'] = (int) round(($stop['leave'] - $prev['arrive']) / 60);
                    continue;
                }
                $legs[] = ['from' => count($stops) - 1, 'to' => count($stops), 'km' => round($m / 1000, 1), 'estimated' => $estimated, 'estimated_km' => round($e / 1000, 1),
                    'start' => $prev['leave'], 'end' => $stop['arrive'], 'minutes' => (int) round(($stop['arrive'] - $prev['leave']) / 60)];
                $km  += $m / 1000;
                $est += $e / 1000;
                $moving += (int) round(($stop['arrive'] - $prev['leave']) / 60);
            }
            $stops[] = $stop;
        }
        foreach ($stops as $i => &$st) {
            $st['letter'] = self::letter($i);
            $st['kind']   = $i === 0 ? 'start' : ($st['last'] ? ($ongoing ? 'now' : 'end') : 'stop');
            if ($i > 0 && $i === count($stops) - 1 && $ongoing && $st['kind'] === 'stop') {
                $st['kind'] = 'here'; // standing at the last stop right now
            }
        }
        unset($st);
        if ($names) {
            self::name($stops, (int) ($day['user_id'] ?? 0), (string) ($day['day'] ?? date('Y-m-d')));
        }

        return ['points' => array_map(static fn ($p) => [$p['lat'], $p['lng']], $pts), 'stops' => $stops, 'legs' => $legs,
            'km' => round($km, 1), 'estimated_km' => round($est, 1), 'moving_min' => $moving, 'day' => $day];
    }

    private static function stopFrom(array $pts, int $i, int $j): array
    {
        $lat = $lng = 0;
        for ($k = $i; $k <= $j; $k++) {
            $lat += $pts[$k]['lat'];
            $lng += $pts[$k]['lng'];
        }
        $c = $j - $i + 1;

        return ['lat' => round($lat / $c, 6), 'lng' => round($lng / $c, 6), 'arrive' => $pts[$i]['t'], 'leave' => $pts[$j]['t'],
            'minutes' => (int) round(($pts[$j]['t'] - $pts[$i]['t']) / 60), 'name' => '', 'area' => '', 'link' => null];
    }

    /** Metres driven from point $a to point $b: [total, of which estimated, estimated?]. */
    private static function legMetres(array $pts, int $a, int $b, float $factor): array
    {
        $m = $e = 0;
        for ($k = $a; $k < $b; $k++) {
            $d  = FieldMap::metres($pts[$k]['lat'], $pts[$k]['lng'], $pts[$k + 1]['lat'], $pts[$k + 1]['lng']);
            $dt = $pts[$k + 1]['t'] - $pts[$k]['t'];
            if ($dt >= 300 && $d > 1000) { // nothing sent for 5+ minutes while moving: straight line × road factor
                $d *= $factor;
                $e += $d;
            }
            $m += $d;
        }

        return [$m, $e, $e > 0];
    }

    public static function letter(int $i): string
    {
        return $i < 26 ? chr(65 + $i) : chr(64 + intdiv($i, 26)) . chr(65 + $i % 26);
    }

    /** Names the stops: office, saved places, the person's check-ins, lead / customer sites, else the area name. */
    private static function name(array &$stops, int $userId, string $date): void
    {
        $db    = db_connect();
        $known = [];
        if ($o = FieldMap::office()) {
            $known[] = ['name' => 'Office', 'lat' => $o[0], 'lng' => $o[1], 'link' => null];
        }
        foreach ($db->table('field_places')->select('id, name, latitude, longitude')->where('active', 1)->where('latitude IS NOT NULL', null, false)->get()->getResultArray() as $p) {
            $known[] = ['name' => $p['name'], 'lat' => (float) $p['latitude'], 'lng' => (float) $p['longitude'], 'link' => null];
        }
        $ck = $db->table('checkins k')->select('k.latitude, k.longitude, k.kind, k.note, k.lead_id, k.customer_id, l.name AS lead_name, c.name AS customer_name, fp.name AS place_name')
            ->join('leads l', 'l.id = k.lead_id', 'left')->join('customers c', 'c.id = k.customer_id', 'left')->join('field_places fp', "fp.id = k.ref_id AND k.kind = 'place'", 'left')
            ->where('k.user_id', $userId)->where('k.created_at >=', $date . ' 00:00:00')->where('k.created_at <=', $date . ' 23:59:59')->get()->getResultArray();
        foreach ($ck as $c) {
            $nm = $c['customer_name'] ?: ($c['lead_name'] ?: ($c['place_name'] ?: $c['note']));
            if ($nm) {
                $known[] = ['name' => $nm, 'lat' => (float) $c['latitude'], 'lng' => (float) $c['longitude'],
                    'link' => $c['customer_id'] ? 'admin/customers/' . $c['customer_id'] : ($c['lead_id'] ? 'admin/leads/' . $c['lead_id'] : null)];
            }
        }
        $lookups = 4; // new OpenStreetMap look-ups allowed per page (they ask for at most one a second)
        foreach ($stops as &$s) {
            $best = null;
            $bd   = self::NAME_RADIUS + 1;
            $near = $known;
            $box  = 0.003; // ~330 m
            foreach (['leads' => 'admin/leads/', 'customers' => 'admin/customers/'] as $t => $url) {
                foreach ($db->table($t)->select('id, name, latitude, longitude')->where('deleted_at', null)
                    ->where('latitude >=', $s['lat'] - $box)->where('latitude <=', $s['lat'] + $box)
                    ->where('longitude >=', $s['lng'] - $box)->where('longitude <=', $s['lng'] + $box)->limit(20)->get()->getResultArray() as $r) {
                    $near[] = ['name' => $r['name'], 'lat' => (float) $r['latitude'], 'lng' => (float) $r['longitude'], 'link' => $url . $r['id']];
                }
            }
            foreach ($near as $k) {
                $d = FieldMap::metres($s['lat'], $s['lng'], $k['lat'], $k['lng']);
                if ($d < $bd) {
                    $bd   = $d;
                    $best = $k;
                }
            }
            if ($best) {
                $s['name'] = $best['name'];
                $s['link'] = $best['link'];
            }
            // Area / street name from OpenStreetMap (free, remembered); a few new look-ups per page at most.
            $s['area'] = self::area($s['lat'], $s['lng'], $lookups);
            if ($s['name'] === '') {
                $s['name'] = $s['area'] !== '' ? $s['area'] : number_format($s['lat'], 4) . ', ' . number_format($s['lng'], 4);
            }
        }
        unset($s);
    }

    /** Area name for a spot (OpenStreetMap Nominatim, cached for good). '' when unknown. */
    public static function area(float $lat, float $lng, int &$budget = 1): string
    {
        $key = 'geo_' . str_replace(['.', '-'], ['_', 'm'], sprintf('%.3f_%.3f', $lat, $lng));
        $hit = cache($key);
        if (is_string($hit)) {
            return $hit;
        }
        if ($budget <= 0 || ENVIRONMENT === 'testing') {
            return '';
        }
        static $lastCall = 0.0;
        if (($wait = 1.05 - (microtime(true) - $lastCall)) > 0) {
            usleep((int) ($wait * 1e6));
        }
        $budget--;
        $lastCall = microtime(true);
        $name = '';
        try {
            $ch = curl_init('https://nominatim.openstreetmap.org/reverse?' . http_build_query(['format' => 'jsonv2', 'lat' => round($lat, 5), 'lon' => round($lng, 5), 'zoom' => 16, 'addressdetails' => 1]));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 5,
                CURLOPT_HTTPHEADER => ['User-Agent: SygmaSolarSuite/1.0 (field travel report)', 'Accept-Language: en']]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($code === 200 && ($j = json_decode((string) $body, true)) && isset($j['address'])) {
                $a     = $j['address'];
                $parts = array_values(array_unique(array_filter([
                    $a['road'] ?? null,
                    $a['suburb'] ?? ($a['neighbourhood'] ?? ($a['village'] ?? ($a['hamlet'] ?? null))),
                    $a['city'] ?? ($a['town'] ?? ($a['municipality'] ?? ($a['county'] ?? null))),
                ])));
                $name = implode(', ', array_slice($parts, 0, 3));
            }
            cache()->save($key, $name, $name === '' ? 3600 : 0);
        } catch (Throwable $e) {
            log_message('warning', 'Area name look-up failed: ' . $e->getMessage());
        }

        return $name;
    }

    /** km per person for a day (for the team list and travel allowance). [user_id => row]. */
    public static function daysOn(string $date): array
    {
        $rows = db_connect()->table('field_days')->where('day', $date)->get()->getResultArray();

        return array_column($rows, null, 'user_id');
    }

    /** Tracked km per date for one person in a period: [date => km]. */
    public static function kmByDay(int $userId, string $from, string $to): array
    {
        $out = [];
        foreach (db_connect()->table('field_days')->select('id, day, km, status')->where('user_id', $userId)->where('day >=', $from)->where('day <=', $to)->get()->getResultArray() as $d) {
            $out[$d['day']] = $d['status'] === 'on' && $d['day'] === date('Y-m-d') ? self::analyse((int) $d['id'], false)['km'] : (float) $d['km'];
        }

        return $out;
    }

    /**
     * A person's field tasks for a day, from what the office assigned (site surveys, deliveries, installations,
     * AMC visits, complaints, lead follow-ups). The person ticks "Go today" on the ones they will do: only those
     * are in the day's navigation and count as planned. Visited = checked in (by hand or automatically).
     * Tasks visited today stay in the list even when no longer open (e.g. the stage was completed).
     *
     * @return list<array> each with kind, ref, what, name, phone, address, lat, lng, url, nav, picked, visited (time or null), auto
     */
    public static function visits(int $userId, string $date): array
    {
        $db   = db_connect();
        $done = [];
        foreach ($db->table('checkins')->select('kind, ref_id, created_at, note')->where('user_id', $userId)->where('ref_id IS NOT NULL', null, false)
            ->where('created_at >=', $date . ' 00:00:00')->where('created_at <=', $date . ' 23:59:59')->orderBy('created_at')->get()->getResultArray() as $c) {
            $done[$c['kind'] . ':' . $c['ref_id']] ??= ['at' => $c['created_at'], 'auto' => str_ends_with((string) $c['note'], '(GPS)')];
        }
        $picks = self::picks($userId, $date);
        $list  = FieldMap::stops($userId, $date);
        $seen  = [];
        foreach ($list as $v) {
            $seen[$v['kind'] . ':' . $v['ref']] = true;
        }
        foreach (array_keys($done + $picks) as $k) { // chosen or visited, but no longer open / due that day
            [$kind, $ref] = explode(':', $k);
            if (isset($seen[$k]) || $kind === 'place' || $kind === 'customer' || ! isset(FieldMap::KINDS[$kind])) {
                continue;
            }
            if ($site = FieldMap::site($kind, (int) $ref)) {
                $list[] = ['kind' => $kind, 'ref' => (int) $ref, 'what' => $kind === 'stage' ? (FieldMap::FIELD_STAGES[$site['stage']] ?? 'Project work') : FieldMap::KINDS[$kind],
                    'name' => (string) $site['name'], 'phone' => null, 'address' => '', 'customer_id' => $site['customer_id'], 'lead_id' => $site['lead_id'],
                    'lat' => $site['latitude'] !== null ? (float) $site['latitude'] : null, 'lng' => $site['longitude'] !== null ? (float) $site['longitude'] : null, 'url' => ''];
            }
        }
        foreach ($list as &$v) {
            $k = $v['kind'] . ':' . $v['ref'];
            $v['key']     = $k;
            $v['visited'] = isset($done[$k]) ? date('h:i A', strtotime($done[$k]['at'])) : null;
            $v['auto']    = isset($done[$k]) && $done[$k]['auto'];
            $v['picked']  = isset($picks[$k]) || isset($done[$k]);
            $v['nav']     = $v['lat'] !== null ? 'https://www.google.com/maps/dir/?api=1&travelmode=driving&destination=' . $v['lat'] . ',' . $v['lng']
                : ($v['address'] !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($v['name'] . ', ' . $v['address']) : null);
        }
        unset($v);

        return $list;
    }

    /** Keys ("kind:ref") of the tasks a person chose for a day. */
    public static function picks(int $userId, string $date): array
    {
        try {
            $rows = db_connect()->table('field_picks')->select('kind, ref_id')->where(['user_id' => $userId, 'day' => $date])->get()->getResultArray();
        } catch (Throwable $e) { // before the database update
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[$r['kind'] . ':' . $r['ref_id']] = true;
        }

        return $out;
    }

    /** Tick / untick "Go today" on a task. Only tasks of the person (or already visited) can be chosen. */
    public static function pick(int $userId, string $date, string $kind, int $ref, bool $on): bool
    {
        $db = db_connect();
        $w  = ['user_id' => $userId, 'day' => $date, 'kind' => $kind, 'ref_id' => $ref];
        if (! $on) {
            $db->table('field_picks')->where($w)->delete();

            return true;
        }
        foreach (FieldMap::stops($userId, $date) as $s) {
            if ($s['kind'] === $kind && $s['ref'] === $ref) {
                $db->table('field_picks')->ignore(true)->insert($w + ['created_at' => date('Y-m-d H:i:s')]);

                return true;
            }
        }

        return false;
    }

    /**
     * Today's route: chosen tasks not yet visited, in a short driving order from where the person is
     * (last GPS point of the day, else the office), with Google Maps links (free, no key).
     *
     * @return array{stops: list<array>, nav: list<string>, from: ?array}
     */
    public static function route(int $userId, string $date, ?array $from = null): array
    {
        if ($from === null && $date === date('Y-m-d') && ($d = self::today($userId)) && $d['last_lat'] !== null && $d['status'] === 'on') {
            $from = [(float) $d['last_lat'], (float) $d['last_lng']];
        }
        $from ??= FieldMap::office();
        $go = FieldMap::order($from, array_values(array_filter(self::visits($userId, $date), static fn ($v) => $v['picked'] && $v['visited'] === null)));

        return ['stops' => $go, 'nav' => \App\Controllers\Admin\FieldMaps::navLinks($from, $go), 'from' => $from];
    }

    /**
     * Marks planned visits as visited by themselves: a stop of the stop time or longer within the check-in
     * radius of the client's site makes a check-in ("… (GPS)"), so the visit shows as done everywhere.
     * Returns how many were marked.
     */
    public static function autoVisit(int $userId, ?array $r = null): int
    {
        $day = self::today($userId);
        if (! $day) {
            return 0;
        }
        $r    ??= self::analyse((int) $day['id'], false);
        $radius = (int) setting('Solar.checkinRadiusM') ?: 300;
        $min    = self::stopMinutes();
        $stops  = array_values(array_filter($r['stops'], static fn ($s) => $s['kind'] !== 'start' && $s['minutes'] >= $min));
        if (! $stops) {
            return 0;
        }
        $n = 0;
        foreach (self::visits($userId, $day['day']) as $v) {
            if ($v['visited'] !== null || $v['lat'] === null) {
                continue;
            }
            foreach ($stops as $s) {
                $d = FieldMap::metres($s['lat'], $s['lng'], $v['lat'], $v['lng']);
                if ($d <= $radius) {
                    try {
                        FieldMap::checkin($userId, $v['kind'], $v['ref'], $s['lat'], $s['lng'], null, 'Visited, stayed ' . $s['minutes'] . ' min (GPS)');
                        // the check-in time is when they arrived, not now
                        $db = db_connect();
                        $db->table('checkins')->where('id', $db->insertID())->update(['created_at' => date('Y-m-d H:i:s', (int) $s['arrive'])]);
                        $n++;
                    } catch (Throwable $e) {
                        log_message('warning', 'Auto visit failed: ' . $e->getMessage());
                    }
                    break;
                }
            }
        }

        return $n;
    }

    /**
     * Chosen / visited / not yet for a person's day. Tasks not chosen are not counted as missed:
     * the person decided to do them another day.
     */
    public static function visitSummary(int $userId, string $date): array
    {
        $v      = self::visits($userId, $date);
        $chosen = array_values(array_filter($v, static fn ($x) => $x['picked']));
        $left   = array_values(array_filter($chosen, static fn ($x) => $x['visited'] === null));

        return ['tasks' => count($v), 'chosen' => count($chosen), 'visited' => count($chosen) - count($left), 'left' => $left,
            'done' => array_values(array_filter($chosen, static fn ($x) => $x['visited'] !== null))];
    }
}
