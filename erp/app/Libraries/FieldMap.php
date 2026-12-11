<?php

namespace App\Libraries;

/**
 * Map & routes: points for the map (leads, projects, AMC visits, complaints), the day's stops of a field
 * person in a short driving order, and GPS check-ins.
 */
class FieldMap
{
    /** Project stages field staff check in at. */
    public const FIELD_STAGES = ['survey' => 'Site survey', 'delivery' => 'Delivery', 'installation' => 'Installation'];

    /** Kinds of saved place. */
    public const PLACE_TYPES = ['store' => 'Store / warehouse', 'supplier' => 'Supplier', 'eb' => 'EB office', 'bank' => 'Bank', 'office' => 'Office', 'other' => 'Other'];

    /** What each kind of check-in is called. */
    public const KINDS = ['lead' => 'Lead visit', 'customer' => 'Customer', 'amc_visit' => 'AMC visit', 'ticket' => 'Complaint', 'project' => 'Project',
        'stage' => 'Project work', 'place' => 'Other place'];

    /** Straight-line distance in metres. */
    public static function metres(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $r = 6371000;
        $p = deg2rad($lat2 - $lat1);
        $l = deg2rad($lng2 - $lng1);
        $a = sin($p / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($l / 2) ** 2;

        return (int) round(2 * $r * asin(min(1, sqrt($a))));
    }

    /**
     * Short visiting order: nearest stop first, then 2-opt swaps to remove crossings.
     * Stops without a location are kept at the end in their original order.
     *
     * @param array{0: float, 1: float}|null $start
     * @param list<array>                     $stops each with lat, lng (or null)
     */
    public static function order(?array $start, array $stops): array
    {
        $with = array_values(array_filter($stops, static fn ($s) => $s['lat'] !== null && $s['lng'] !== null));
        $without = array_values(array_filter($stops, static fn ($s) => $s['lat'] === null || $s['lng'] === null));
        if (count($with) < 2) {
            return array_merge($with, $without);
        }
        $pos   = $start ?? [(float) $with[0]['lat'], (float) $with[0]['lng']];
        $route = [];
        $left  = $with;
        while ($left) {
            $best = 0;
            $bd   = PHP_INT_MAX;
            foreach ($left as $i => $s) {
                $d = self::metres($pos[0], $pos[1], (float) $s['lat'], (float) $s['lng']);
                if ($d < $bd) {
                    $bd   = $d;
                    $best = $i;
                }
            }
            $route[] = $left[$best];
            $pos     = [(float) $left[$best]['lat'], (float) $left[$best]['lng']];
            array_splice($left, $best, 1);
        }
        // 2-opt
        $pt = static fn (int $i) => $i < 0 ? ($start ?? [(float) $route[0]['lat'], (float) $route[0]['lng']]) : [(float) $route[$i]['lat'], (float) $route[$i]['lng']];
        $n  = count($route);
        for ($pass = 0, $improved = true; $improved && $pass < 20; $pass++) {
            $improved = false;
            for ($i = 0; $i < $n - 1; $i++) {
                for ($k = $i + 1; $k < $n; $k++) {
                    [$a, $b] = [$pt($i - 1), $pt($i)];
                    [$c] = [$pt($k)];
                    $d   = $k + 1 < $n ? $pt($k + 1) : null;
                    $old = self::metres($a[0], $a[1], $b[0], $b[1]) + ($d ? self::metres($c[0], $c[1], $d[0], $d[1]) : 0);
                    $new = self::metres($a[0], $a[1], $c[0], $c[1]) + ($d ? self::metres($b[0], $b[1], $d[0], $d[1]) : 0);
                    if ($new + 1 < $old) {
                        $route = array_merge(array_slice($route, 0, $i), array_reverse(array_slice($route, $i, $k - $i + 1)), array_slice($route, $k + 1));
                        $improved = true;
                    }
                }
            }
        }

        return array_merge($route, $without);
    }

    /** Office location from Settings → Map & routes, or null. */
    public static function office(): ?array
    {
        $lat = (string) setting('Solar.officeLat');
        $lng = (string) setting('Solar.officeLng');
        if (is_numeric($lat) && is_numeric($lng)) {
            return [(float) $lat, (float) $lng];
        }
        // Not set in Settings: use a saved place of type "Office"
        static $place = false;
        if ($place === false) {
            $place = db_connect()->table('field_places')->select('latitude, longitude')->where(['type' => 'office', 'active' => 1])
                ->where('latitude IS NOT NULL', null, false)->orderBy('id')->get()->getRowArray();
        }

        return $place ? [(float) $place['latitude'], (float) $place['longitude']] : null;
    }

    /** Map points. $userId null = whole team. */
    public static function points(array $layers, ?int $userId, bool $projects): array
    {
        $db  = db_connect();
        $out = [];
        if (in_array('leads', $layers, true) && can('leads.view')) {
            $b = $db->table('leads')->select('id, name, phone, city, status, latitude, longitude, next_followup_date')
                ->where('deleted_at', null)->where('latitude IS NOT NULL', null, false)->whereNotIn('status', ['lost']);
            if ($userId) {
                $b->groupStart()->where('assigned_to', $userId)->orGroupStart()->where('assigned_to', null)->where('created_by', $userId)->groupEnd()->groupEnd();
            }
            foreach ($b->limit(2000)->get()->getResultArray() as $r) {
                $out[] = ['layer' => 'leads', 'lat' => (float) $r['latitude'], 'lng' => (float) $r['longitude'], 'title' => $r['name'],
                    'sub' => trim($r['status'] . ' · ' . $r['city'] . ($r['next_followup_date'] ? ' · follow-up ' . date('d M', strtotime($r['next_followup_date'])) : ''), ' ·'),
                    'phone' => $r['phone'], 'url' => site_url('admin/leads/' . $r['id'])];
            }
        }
        if (in_array('places', $layers, true)) {
            foreach ($db->table('field_places')->where('active', 1)->where('latitude IS NOT NULL', null, false)->get()->getResultArray() as $r) {
                $out[] = ['layer' => 'places', 'lat' => (float) $r['latitude'], 'lng' => (float) $r['longitude'], 'title' => $r['name'],
                    'sub' => trim((self::PLACE_TYPES[$r['type']] ?? $r['type']) . ' · ' . (string) $r['address'], ' ·'), 'phone' => '', 'url' => site_url('admin/places')];
            }
        }
        if (in_array('projects', $layers, true) && $projects) {
            $rows = $db->table('projects p')->select('p.id, p.project_no, p.capacity_kw, p.current_stage, p.status, c.name, c.phone, c.latitude, c.longitude')
                ->join('customers c', 'c.id = p.customer_id')->where('c.latitude IS NOT NULL', null, false)->limit(2000)->get()->getResultArray();
            foreach ($rows as $r) {
                $out[] = ['layer' => 'projects', 'lat' => (float) $r['latitude'], 'lng' => (float) $r['longitude'], 'title' => $r['name'] . ' · ' . $r['project_no'],
                    'sub' => (float) $r['capacity_kw'] . ' kW · ' . ($r['status'] === 'completed' ? 'completed' : (string) $r['current_stage']), 'phone' => $r['phone'],
                    'url' => site_url('admin/projects/' . $r['id']), 'done' => $r['status'] === 'completed'];
            }
        }
        if (in_array('amc', $layers, true) && (can('amc.view') || can('amc.manage'))) {
            $b = $db->table('amc_visits v')->select('v.id, v.due_date, v.visit_no, a.id AS contract_id, a.contract_no, c.name, c.phone, c.latitude, c.longitude')
                ->join('amc_contracts a', 'a.id = v.amc_contract_id')->join('customers c', 'c.id = a.customer_id')
                ->where('v.status !=', 'done')->where('v.due_date <=', date('Y-m-d', strtotime('+30 days')))->where('c.latitude IS NOT NULL', null, false);
            if ($userId) {
                $b->where('v.assigned_to', $userId);
            }
            foreach ($b->limit(1000)->get()->getResultArray() as $r) {
                $out[] = ['layer' => 'amc', 'lat' => (float) $r['latitude'], 'lng' => (float) $r['longitude'], 'title' => $r['name'],
                    'sub' => 'AMC visit ' . $r['visit_no'] . ' · due ' . date('d M', strtotime($r['due_date'])) . ($r['due_date'] < date('Y-m-d') ? ' (overdue)' : ''),
                    'phone' => $r['phone'], 'url' => site_url('admin/amc/contracts/' . $r['contract_id'])];
            }
            $b = $db->table('service_tickets t')->select('t.id, t.ticket_no, t.category, t.priority, t.scheduled_date, c.name, c.phone, c.latitude, c.longitude')
                ->join('customers c', 'c.id = t.customer_id')->whereNotIn('t.status', ['resolved', 'closed'])->where('c.latitude IS NOT NULL', null, false);
            if ($userId) {
                $b->where('t.assigned_to', $userId);
            }
            foreach ($b->limit(1000)->get()->getResultArray() as $r) {
                $out[] = ['layer' => 'service', 'lat' => (float) $r['latitude'], 'lng' => (float) $r['longitude'], 'title' => $r['name'] . ' · ' . $r['ticket_no'],
                    'sub' => trim($r['category'] . ' · ' . $r['priority'] . ($r['scheduled_date'] ? ' · ' . date('d M', strtotime($r['scheduled_date'])) : ''), ' ·'),
                    'phone' => $r['phone'], 'url' => site_url('admin/service/' . $r['id'])];
            }
        }

        return $out;
    }

    /** One person's stops for a day: AMC visits due, complaints scheduled, lead follow-ups. */
    public static function stops(int $userId, string $date): array
    {
        $db    = db_connect();
        $stops = [];
        // What the person's own role covers (also right when a manager or the field app asks for them).
        $who  = auth()->getProvider()->findById($userId);
        $amc  = $who ? ($who->can('amc.view') || $who->can('amc.manage') || $who->can('map.all')) : (can('amc.view') || can('amc.manage') || can('map.all'));
        if ($amc) {
            $rows = $db->table('amc_visits v')->select('v.id, v.visit_no, v.due_date, a.id AS contract_id, c.id AS customer_id, c.name, c.phone, c.address, c.city, c.latitude, c.longitude')
                ->join('amc_contracts a', 'a.id = v.amc_contract_id')->join('customers c', 'c.id = a.customer_id')
                ->where('v.assigned_to', $userId)->where('v.status !=', 'done')->where('v.due_date <=', $date)->where('v.due_date >=', date('Y-m-d', strtotime($date . ' -30 days')))->get()->getResultArray();
            foreach ($rows as $r) {
                $stops[] = ['kind' => 'amc_visit', 'ref' => (int) $r['id'], 'what' => 'AMC visit ' . $r['visit_no'] . ($r['due_date'] < $date ? ' (overdue)' : ''),
                    'name' => $r['name'], 'phone' => $r['phone'], 'address' => trim($r['address'] . ', ' . $r['city'], ', '), 'customer_id' => (int) $r['customer_id'], 'lead_id' => null,
                    'lat' => $r['latitude'] !== null ? (float) $r['latitude'] : null, 'lng' => $r['longitude'] !== null ? (float) $r['longitude'] : null, 'url' => site_url('admin/amc/contracts/' . $r['contract_id'])];
            }
            $rows = $db->table('service_tickets t')->select('t.id, t.ticket_no, t.category, c.id AS customer_id, c.name, c.phone, c.address, c.city, c.latitude, c.longitude')
                ->join('customers c', 'c.id = t.customer_id')->where('t.assigned_to', $userId)->whereNotIn('t.status', ['resolved', 'closed'])
                ->groupStart()->where('t.scheduled_date', $date)->orWhere('t.scheduled_date', null)->groupEnd()->get()->getResultArray();
            foreach ($rows as $r) {
                $stops[] = ['kind' => 'ticket', 'ref' => (int) $r['id'], 'what' => 'Complaint ' . $r['ticket_no'] . ' · ' . $r['category'],
                    'name' => $r['name'], 'phone' => $r['phone'], 'address' => trim($r['address'] . ', ' . $r['city'], ', '), 'customer_id' => (int) $r['customer_id'], 'lead_id' => null,
                    'lat' => $r['latitude'] !== null ? (float) $r['latitude'] : null, 'lng' => $r['longitude'] !== null ? (float) $r['longitude'] : null, 'url' => site_url('admin/service/' . $r['id'])];
            }
        }
        // Site survey, delivery and installation assigned to the person: planned for the day, or open and overdue / without a date.
        $rows = $db->table('project_stages s')->select('s.id, s.stage, s.planned_date, p.id AS project_id, p.project_no, p.site_address, c.id AS customer_id, c.name, c.phone, c.address, c.city, c.latitude, c.longitude')
            ->join('projects p', 'p.id = s.project_id')->join('customers c', 'c.id = p.customer_id')
            ->where('s.assigned_to', $userId)->whereIn('s.stage', array_keys(self::FIELD_STAGES))->where('p.status', 'active')->whereIn('s.status', ['pending', 'active'])
            ->groupStart()->where('s.planned_date', $date)->orGroupStart()->where('s.status', 'active')->groupStart()->where('s.planned_date', null)->orWhere('s.planned_date <', $date)->groupEnd()->groupEnd()->groupEnd()
            ->get()->getResultArray();
        foreach ($rows as $r) {
            $stops[] = ['kind' => 'stage', 'ref' => (int) $r['id'], 'what' => self::FIELD_STAGES[$r['stage']] . ' · ' . $r['project_no'] . ($r['planned_date'] && $r['planned_date'] < $date ? ' (overdue)' : ''),
                'name' => $r['name'], 'phone' => $r['phone'], 'address' => trim((string) ($r['site_address'] ?: trim($r['address'] . ', ' . $r['city'], ', '))), 'customer_id' => (int) $r['customer_id'], 'lead_id' => null,
                'lat' => $r['latitude'] !== null ? (float) $r['latitude'] : null, 'lng' => $r['longitude'] !== null ? (float) $r['longitude'] : null, 'url' => site_url('admin/projects/' . $r['project_id'] . '#stage-' . $r['stage'])];
        }
        $rows = $db->table('leads')->select('id, name, phone, address, city, latitude, longitude')->where('deleted_at', null)->whereNotIn('status', ['lost', 'confirmed'])
            ->where('next_followup_date', $date)->groupStart()->where('assigned_to', $userId)->orGroupStart()->where('assigned_to', null)->where('created_by', $userId)->groupEnd()->groupEnd()
            ->where('latitude IS NOT NULL', null, false)->get()->getResultArray();
        foreach ($rows as $r) {
            $stops[] = ['kind' => 'lead', 'ref' => (int) $r['id'], 'what' => 'Lead visit', 'name' => $r['name'], 'phone' => $r['phone'],
                'address' => trim($r['address'] . ', ' . $r['city'], ', '), 'customer_id' => null, 'lead_id' => (int) $r['id'],
                'lat' => (float) $r['latitude'], 'lng' => (float) $r['longitude'], 'url' => site_url('admin/leads/' . $r['id'])];
        }

        return $stops;
    }

    /** The site (lead or customer) a check-in belongs to: [lead_id, customer_id, lat, lng, label]. */
    public static function site(string $kind, int $ref): ?array
    {
        $db = db_connect();
        $r  = match ($kind) {
            'lead'      => $db->table('leads')->select('id AS lead_id, NULL AS customer_id, latitude, longitude, name', false)->where('id', $ref)->get()->getRowArray(),
            'customer'  => $db->table('customers')->select('NULL AS lead_id, id AS customer_id, latitude, longitude, name', false)->where('id', $ref)->get()->getRowArray(),
            'amc_visit' => $db->table('amc_visits v')->select('NULL AS lead_id, c.id AS customer_id, c.latitude, c.longitude, c.name', false)
                ->join('amc_contracts a', 'a.id = v.amc_contract_id')->join('customers c', 'c.id = a.customer_id')->where('v.id', $ref)->get()->getRowArray(),
            'ticket'    => $db->table('service_tickets t')->select('NULL AS lead_id, c.id AS customer_id, c.latitude, c.longitude, c.name', false)
                ->join('customers c', 'c.id = t.customer_id')->where('t.id', $ref)->get()->getRowArray(),
            'stage'     => $db->table('project_stages s')->select('NULL AS lead_id, c.id AS customer_id, c.latitude, c.longitude, c.name, s.stage', false)
                ->join('projects p', 'p.id = s.project_id')->join('customers c', 'c.id = p.customer_id')->where('s.id', $ref)->get()->getRowArray(),
            'place'     => $ref ? $db->table('field_places')->select('NULL AS lead_id, NULL AS customer_id, id AS place_id, latitude, longitude, name', false)->where('id', $ref)->get()->getRowArray()
                : ['lead_id' => null, 'customer_id' => null, 'place_id' => null, 'latitude' => null, 'longitude' => null, 'name' => ''],
            'project'   => $db->table('projects p')->select('NULL AS lead_id, c.id AS customer_id, c.latitude, c.longitude, c.name', false)
                ->join('customers c', 'c.id = p.customer_id')->where('p.id', $ref)->get()->getRowArray(),
            default     => null,
        };

        return $r ?: null;
    }

    /** Records a check-in; the first one at a site without a location saves it as the site's location. */
    public static function checkin(int $userId, string $kind, int $ref, float $lat, float $lng, ?int $acc, string $note = ''): array
    {
        $site = self::site($kind, $ref);
        if (! $site) {
            throw new \RuntimeException('Not found.');
        }
        $db    = db_connect();
        $dist  = null;
        $saved = false;
        if ($site['latitude'] !== null && $site['longitude'] !== null) {
            $dist = self::metres($lat, $lng, (float) $site['latitude'], (float) $site['longitude']);
        } elseif (($acc === null || $acc <= 100) && ($site['lead_id'] || $site['customer_id'] || ! empty($site['place_id']))) {
            [$t, $id] = $site['lead_id'] ? ['leads', $site['lead_id']] : ($site['customer_id'] ? ['customers', $site['customer_id']] : ['field_places', $site['place_id']]);
            $db->table($t)->where('id', $id)->update(['latitude' => round($lat, 6), 'longitude' => round($lng, 6)]);
            $saved = true;
        }
        if ($kind === 'stage' && $note === '') {
            $note = self::FIELD_STAGES[$site['stage']] ?? '';
        }
        if ($kind === 'place' && ! $ref && $note === '') {
            throw new \InvalidArgumentException('Type where you are, e.g. Store or Supplier name.');
        }
        $db->table('checkins')->insert(['user_id' => $userId, 'kind' => $kind, 'ref_id' => $ref ?: null, 'lead_id' => $site['lead_id'], 'customer_id' => $site['customer_id'],
            'latitude' => round($lat, 6), 'longitude' => round($lng, 6), 'accuracy_m' => $acc, 'distance_m' => $dist,
            'note' => $note !== '' ? mb_substr($note, 0, 255) : null, 'created_at' => date('Y-m-d H:i:s')]);
        $radius = (int) setting('Solar.checkinRadiusM') ?: 300;

        return ['ok' => true, 'distance' => $dist, 'at_site' => $dist === null ? null : $dist <= $radius, 'saved_location' => $saved, 'name' => $site['name'] ?: $note];
    }

    /**
     * Why this check-in cannot be undone by this person, or null if it can.
     * Own check-ins: the same day only. Managers (map.all): any day.
     * Never once that day's travel allowance is approved or paid.
     */
    public static function undoBlock(array $c, int $userId, bool $manager): ?string
    {
        if (! $manager && ((int) $c['user_id'] !== $userId || substr((string) $c['created_at'], 0, 10) !== date('Y-m-d'))) {
            return $manager || (int) $c['user_id'] === $userId ? 'Only today\'s check-ins can be undone. Ask your manager.' : 'This is not your check-in.';
        }
        $day = substr((string) $c['created_at'], 0, 10);
        static $claimed = [];
        $k = $c['user_id'] . '|' . $day;
        $claimed[$k] ??= (bool) db_connect()->table('travel_claims')->where('user_id', $c['user_id'])->where('period_from <=', $day)->where('period_to >=', $day)->countAllResults();
        if ($claimed[$k]) {
            return 'The travel allowance for this day is already approved, so this check-in cannot be removed.';
        }

        return null;
    }

    /** Remove a check-in. If it was the one that saved the site location, that location is cleared too. */
    public static function undo(int $id, int $userId, bool $manager): string
    {
        $db = db_connect();
        $c  = $db->table('checkins')->where('id', $id)->get()->getRowArray();
        if (! $c) {
            throw new \RuntimeException('Check-in not found.');
        }
        if ($why = self::undoBlock($c, $userId, $manager)) {
            throw new \InvalidArgumentException($why);
        }
        if ($c['distance_m'] === null && ($site = self::site((string) $c['kind'], (int) $c['ref_id']))) {
            [$t, $sid] = $site['lead_id'] ? ['leads', $site['lead_id']] : ($site['customer_id'] ? ['customers', $site['customer_id']] : (! empty($site['place_id']) ? ['field_places', $site['place_id']] : [null, null]));
            if ($t && $site['latitude'] !== null && round((float) $site['latitude'], 6) == round((float) $c['latitude'], 6) && round((float) $site['longitude'], 6) == round((float) $c['longitude'], 6)) {
                $db->table($t)->where('id', $sid)->update(['latitude' => null, 'longitude' => null]);
            }
        }
        $db->table('checkins')->where('id', $id)->delete();

        return 'Check-in removed.';
    }
}
