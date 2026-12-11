<?php

namespace App\Controllers\Admin;

use App\Libraries\FieldMap;
use App\Libraries\FieldTrack;

/** Map & Routes: team map, a person's day route, GPS check-ins. */
class FieldMaps extends AdminController
{
    private function all(): bool
    {
        return can('map.all');
    }

    /** null = everyone (map.all with no filter), else one user's own items. */
    private function scopeUser(): ?int
    {
        if (! $this->all()) {
            return (int) auth()->id();
        }
        $u = (int) $this->request->getGet('user');

        return $u ?: null;
    }

    private function staff(): array
    {
        return $this->all() ? db_connect()->table('users')->select('id, username')->where('active', 1)->where('deleted_at', null)->orderBy('username')->get()->getResultArray() : [];
    }

    public function index()
    {
        $this->requirePermission('map.view', 'map.all');
        $db  = db_connect();
        $own = $this->all() ? null : (int) auth()->id();
        $missing = 0;
        if (can('leads.view')) {
            $b = $db->table('leads')->where('deleted_at', null)->where('latitude', null)->whereNotIn('status', ['lost']);
            if ($own) {
                $b->groupStart()->where('assigned_to', $own)->orGroupStart()->where('assigned_to', null)->where('created_by', $own)->groupEnd()->groupEnd();
            }
            $missing += $b->countAllResults();
        }
        if ($this->all() || can('customers.manage')) {
            $missing += $db->table('customers')->where('deleted_at', null)->where('latitude', null)->countAllResults();
        }
        if ($this->all()) {
            $missing += $db->table('field_places')->where('active', 1)->where('latitude', null)->countAllResults();
        }

        return $this->render('map/index', ['staff' => $this->staff(), 'user' => $this->scopeUser(), 'missing' => $missing,
            'office' => FieldMap::office(), 'mapsKey' => (string) setting('Solar.googleMapsKey'), 'canLocate' => $this->canLocate()]);
    }

    public function data()
    {
        $this->requirePermission('map.view', 'map.all');
        $layers = array_filter(explode(',', (string) ($this->request->getGet('layers') ?: 'leads,projects,amc,places')));
        $pts    = FieldMap::points($layers, $this->scopeUser(), can('projects.view'));
        if (in_array('checkins', $layers, true)) {
            $b = db_connect()->table('checkins k')->select('k.*, u.username')->join('users u', 'u.id = k.user_id', 'left')->where('k.created_at >=', date('Y-m-d 00:00:00'));
            if ($u = $this->scopeUser()) {
                $b->where('k.user_id', $u);
            }
            foreach ($b->orderBy('k.id')->get()->getResultArray() as $k) {
                $pts[] = ['layer' => 'checkins', 'lat' => (float) $k['latitude'], 'lng' => (float) $k['longitude'], 'title' => (string) $k['username'] . ' checked in',
                    'sub' => date('h:i A', strtotime($k['created_at'])) . ($k['distance_m'] !== null ? ' · ' . self::dist((int) $k['distance_m']) . ' from the site' : ''), 'phone' => '', 'url' => site_url('admin/checkins')];
            }
        }

        return $this->response->setJSON(['points' => $pts]);
    }

    private function canLocate(): bool
    {
        return can('leads.manage') || can('customers.manage') || can('map.all');
    }

    /** Leads / customers without a location (for "Find on map" and geocoding). */
    public function missing()
    {
        $this->requirePermission('map.view', 'map.all');
        $db  = db_connect();
        $out = [];
        $own = $this->all() ? null : (int) auth()->id();
        if (can('leads.view')) {
            $b = $db->table('leads')->select('id, name, address, city')->where('deleted_at', null)->where('latitude', null)->whereNotIn('status', ['lost']);
            if ($own) {
                $b->groupStart()->where('assigned_to', $own)->orGroupStart()->where('assigned_to', null)->where('created_by', $own)->groupEnd()->groupEnd();
            }
            foreach ($b->orderBy('id', 'DESC')->limit(200)->get()->getResultArray() as $r) {
                $out[] = ['kind' => 'lead', 'id' => (int) $r['id'], 'name' => $r['name'], 'address' => trim($r['address'] . ', ' . $r['city'], ', ')];
            }
        }
        if ($this->all() || can('customers.manage')) {
            foreach ($db->table('customers')->select('id, name, address, city, state, pincode')->where('deleted_at', null)->where('latitude', null)->orderBy('id', 'DESC')->limit(200)->get()->getResultArray() as $r) {
                $out[] = ['kind' => 'customer', 'id' => (int) $r['id'], 'name' => $r['name'], 'address' => trim(implode(', ', array_filter([$r['address'], $r['city'], $r['state'], $r['pincode']])), ', ')];
            }
        }

        if ($this->all()) {
            foreach ($db->table('field_places')->select('id, name, address')->where('active', 1)->where('latitude', null)->orderBy('name')->get()->getResultArray() as $r) {
                array_unshift($out, ['kind' => 'place', 'id' => (int) $r['id'], 'name' => $r['name'], 'address' => (string) $r['address']]);
            }
        }

        return $this->response->setJSON(['items' => $out]);
    }

    /** Saves a lead's / customer's location (picked on the map or found from the address). */
    public function locate()
    {
        $this->requirePermission('map.view', 'map.all');
        if (! $this->canLocate()) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false]);
        }
        $kind = (string) $this->request->getPost('kind');
        $id   = (int) $this->request->getPost('id');
        $lat  = (float) $this->request->getPost('lat');
        $lng  = (float) $this->request->getPost('lng');
        if ($kind === 'place' && ! $this->all()) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false]);
        }
        if (! in_array($kind, ['lead', 'customer', 'place'], true) || ! $id || abs($lat) > 90 || abs($lng) > 180 || ($lat == 0 && $lng == 0)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Invalid location']);
        }
        db_connect()->table(['lead' => 'leads', 'customer' => 'customers', 'place' => 'field_places'][$kind])->where('id', $id)->update(['latitude' => round($lat, 6), 'longitude' => round($lng, 6)]);

        return $this->response->setJSON(['ok' => true, 'csrf' => csrf_hash()]);
    }

    /**
     * A person's day: the field tasks the office assigned. The person ticks "Go today" on the ones they will do;
     * only those are numbered in a short driving order, shown on the map and in Google Maps navigation.
     */
    public function route()
    {
        $this->requirePermission('map.view', 'map.all');
        $date = (string) ($this->request->getGet('date') ?: date('Y-m-d'));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $uid = $this->all() ? ((int) $this->request->getGet('user') ?: (int) auth()->id()) : (int) auth()->id();
        $lat = $this->request->getGet('lat');
        $lng = $this->request->getGet('lng');
        $here  = is_numeric($lat) && is_numeric($lng) ? [(float) $lat, (float) $lng] : null;
        $route = FieldTrack::route($uid, $date, $here);
        $start = $route['from'];
        $stops = $route['stops'];
        $km    = 0;
        $prev  = $start;
        foreach ($stops as &$s) {
            $s['leg_m'] = $prev && $s['lat'] !== null ? (int) round(FieldMap::metres($prev[0], $prev[1], $s['lat'], $s['lng']) * 1.3) : null; // road ≈ 1.3 × straight line
            $km += ($s['leg_m'] ?? 0) / 1000;
            if ($s['lat'] !== null) {
                $prev = [$s['lat'], $s['lng']];
            }
        }
        unset($s);
        $all  = FieldTrack::visits($uid, $date);
        $done = array_values(array_filter($all, static fn ($v) => $v['visited'] !== null));
        foreach ($done as &$v) {
            $ck = db_connect()->table('checkins')->where(['kind' => $v['kind'], 'ref_id' => $v['ref'], 'user_id' => $uid])->where('created_at >=', $date . ' 00:00:00')->where('created_at <=', $date . ' 23:59:59')->orderBy('id', 'DESC')->get()->getRowArray();
            $v['checkin'] = $ck && ! FieldMap::undoBlock($ck, (int) auth()->id(), $this->all()) ? (int) $ck['id'] : null;
        }
        unset($v);

        return $this->render('map/route', ['stops' => $stops, 'done' => $done, 'rest' => array_values(array_filter($all, static fn ($v) => ! $v['picked'])),
            'date' => $date, 'uid' => $uid, 'staff' => $this->staff(), 'start' => $start, 'mine' => $uid === (int) auth()->id() && $date === date('Y-m-d'),
            'startIsOffice' => $here === null && $start !== null && $start === FieldMap::office(), 'km' => $km, 'nav' => $route['nav']]);
    }

    /** Tick / untick "Go today" on one of my tasks (POST kind:ref, on). */
    public function pick()
    {
        $this->requirePermission('map.view', 'map.all');
        [$kind, $ref] = array_pad(explode(':', (string) $this->request->getPost('key')), 2, 0);
        $ok = isset(FieldMap::KINDS[$kind]) && FieldTrack::pick((int) auth()->id(), date('Y-m-d'), $kind, (int) $ref, (bool) $this->request->getPost('on'));

        return redirect()->to(site_url('admin/map/route'))->with($ok ? 'message' : 'error', $ok ? ((bool) $this->request->getPost('on') ? 'Added to today\'s visits.' : 'Removed from today\'s visits.') : 'This task is not in your list.');
    }

    /** Google Maps directions links (up to 9 stops between start and end per link). */
    public static function navLinks(?array $start, array $stops): array
    {
        $pts = array_values(array_filter($stops, static fn ($s) => $s['lat'] !== null));
        $out = [];
        for ($i = 0; $i < count($pts); $i += 10) {
            $chunk = array_slice($pts, $i, 10);
            $dest  = array_pop($chunk);
            $q = ['api' => 1, 'destination' => $dest['lat'] . ',' . $dest['lng'], 'travelmode' => 'driving'];
            $origin = $i === 0 ? $start : [$pts[$i - 1]['lat'], $pts[$i - 1]['lng']];
            if ($origin) {
                $q['origin'] = $origin[0] . ',' . $origin[1];
            }
            if ($chunk) {
                $q['waypoints'] = implode('|', array_map(static fn ($s) => $s['lat'] . ',' . $s['lng'], $chunk));
            }
            $out[] = 'https://www.google.com/maps/dir/?' . http_build_query($q);
        }

        return $out;
    }

    /** GPS check-in at a lead / AMC visit / complaint / project site (JSON). */
    public function checkin()
    {
        $this->requirePermission('map.view', 'map.all');
        $p = $this->request->getPost();
        $lat = (float) ($p['lat'] ?? 0);
        $lng = (float) ($p['lng'] ?? 0);
        if (! isset(FieldMap::KINDS[$p['kind'] ?? '']) || abs($lat) > 90 || abs($lng) > 180 || ($lat == 0 && $lng == 0)) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'No GPS location received.']);
        }
        try {
            $r = FieldMap::checkin((int) auth()->id(), (string) $p['kind'], (int) ($p['ref'] ?? 0), $lat, $lng, isset($p['acc']) && $p['acc'] !== '' ? (int) $p['acc'] : null, trim((string) ($p['note'] ?? '')));
        } catch (\RuntimeException $e) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\InvalidArgumentException $e) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => $e->getMessage()]);
        }
        $r['message'] = $r['distance'] === null ? ($r['saved_location'] ? 'Checked in. This location is now saved as the ' . ($p['kind'] === 'place' ? 'place' : 'site') . ' location.' : 'Checked in at ' . $r['name'] . '.')
            : 'Checked in, ' . self::dist($r['distance']) . ' from the saved site location' . ($r['at_site'] ? '.' : ' (far from the site).');
        $r['csrf'] = csrf_hash();

        return $this->response->setJSON($r);
    }

    public function checkins()
    {
        $this->requirePermission('map.view', 'map.all');
        $from = (string) ($this->request->getGet('from') ?: date('Y-m-d'));
        $to   = (string) ($this->request->getGet('to') ?: $from);
        $b    = db_connect()->table('checkins k')->select('k.*, u.username, l.name AS lead_name, c.name AS customer_name, fp.name AS place_name, ps.project_id')
            ->join('users u', 'u.id = k.user_id', 'left')->join('leads l', 'l.id = k.lead_id', 'left')->join('customers c', 'c.id = k.customer_id', 'left')
            ->join('field_places fp', "fp.id = k.ref_id AND k.kind = 'place'", 'left')->join('project_stages ps', "ps.id = k.ref_id AND k.kind = 'stage'", 'left')
            ->where('k.created_at >=', $from . ' 00:00:00')->where('k.created_at <=', $to . ' 23:59:59');
        if ($u = $this->scopeUser()) {
            $b->where('k.user_id', $u);
        }

        return $this->render('map/checkins', ['rows' => $b->orderBy('k.id', 'DESC')->limit(1000)->get()->getResultArray(), 'from' => $from, 'to' => $to,
            'staff' => $this->staff(), 'user' => $this->scopeUser(), 'radius' => (int) setting('Solar.checkinRadiusM') ?: 300, 'manager' => $this->all()]);
    }

    /** Undo a check-in made by mistake (POST). */
    public function undo(int $id)
    {
        $this->requirePermission('map.view', 'map.all');
        try {
            $msg = FieldMap::undo($id, (int) auth()->id(), $this->all());
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('message', $msg);
    }

    public static function dist(int $m): string
    {
        return $m >= 1000 ? round($m / 1000, 1) . ' km' : $m . ' m';
    }
}
