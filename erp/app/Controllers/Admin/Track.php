<?php

namespace App\Controllers\Admin;

use App\Libraries\FieldTrack;

/** Automatic travel tracking: My Day (start / end), points from the phone, the team today, a day's route report. */
class Track extends AdminController
{
    private function manager(): bool
    {
        return can('map.all');
    }

    private function date(): string
    {
        $d = (string) $this->request->getGet('date');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : date('Y-m-d');
    }

    /** Check-in tab: Start my day / End my day and today's route so far. */
    public function index()
    {
        $this->requirePermission('map.view', 'map.all');
        $day = FieldTrack::today((int) auth()->id());

        return $this->render('track/index', ['day' => $day, 'r' => $day ? FieldTrack::analyse((int) $day['id']) : null, 'stopMin' => FieldTrack::stopMinutes(),
            'v' => FieldTrack::visitSummary((int) auth()->id(), date('Y-m-d')), 'route' => FieldTrack::route((int) auth()->id(), date('Y-m-d'))]);
    }

    public function start()
    {
        $this->requirePermission('map.view', 'map.all');
        $in = $this->request->getJSON(true) ?? $this->request->getPost();
        try {
            FieldTrack::start((int) auth()->id(), (float) ($in['lat'] ?? 0), (float) ($in['lng'] ?? 0), isset($in['acc']) ? (int) $in['acc'] : null);
        } catch (\InvalidArgumentException $e) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => $e->getMessage()]);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function points()
    {
        $this->requirePermission('map.view', 'map.all');
        $in  = $this->request->getJSON(true) ?? [];
        $uid = (int) auth()->id();
        $n   = FieldTrack::addPoints($uid, is_array($in['points'] ?? null) ? $in['points'] : []);
        $day = FieldTrack::today($uid);

        return $this->response->setJSON(['ok' => true, 'saved' => $n, 'on' => $day && $day['status'] === 'on', 'km' => $day ? (float) $day['km'] : 0]);
    }

    public function end()
    {
        $this->requirePermission('map.view', 'map.all');
        $in = $this->request->getJSON(true) ?? $this->request->getPost();
        try {
            $km = FieldTrack::end((int) auth()->id(), isset($in['lat']) ? (float) $in['lat'] : null, isset($in['lng']) ? (float) $in['lng'] : null, isset($in['acc']) ? (int) $in['acc'] : null);
        } catch (\RuntimeException $e) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => $e->getMessage()]);
        }

        return $this->response->setJSON(['ok' => true, 'km' => $km]);
    }

    /** My Team tab: who is out today, where they were last seen, km so far. */
    public function team()
    {
        $this->requirePermission('map.all');
        $date  = $this->date();
        $db    = db_connect();
        $days  = FieldTrack::daysOn($date);
        $users = $db->table('users')->select('id, username')->where('active', 1)->where('deleted_at', null)->orderBy('username')->get()->getResultArray();
        $field = [];
        foreach ($users as $u) {
            $id = (int) $u['id'];
            $u2 = auth()->getProvider()->findById($id);
            if (! isset($days[$id]) && ! ($u2 && ($u2->can('map.view')) && ! $u2->can('map.all'))) {
                continue; // office people who never track are left out
            }
            $d = $days[$id] ?? null;
            $r = $d ? FieldTrack::analyse((int) $d['id']) : null;
            if ($r) {
                $d['km'] = $r['km'];
            }
            $field[] = ['id' => $id, 'name' => $u['username'], 'day' => $d, 'r' => $r, 'v' => FieldTrack::visitSummary($id, $date),
                'rate' => \App\Libraries\TravelAllowance::rateFor($id)];
        }
        usort($field, static fn ($a, $b) => [($a['day']['status'] ?? 'x') !== 'on', $a['day'] === null, $a['name']] <=> [($b['day']['status'] ?? 'x') !== 'on', $b['day'] === null, $b['name']]);

        return $this->render('track/team', ['rows' => $field, 'date' => $date, 'stopMin' => FieldTrack::stopMinutes()]);
    }

    /** One person's day: map with the route and the A → B → C legs with km. */
    public function day()
    {
        $this->requirePermission('map.view', 'map.all');
        $date = $this->date();
        $uid  = $this->manager() ? ((int) $this->request->getGet('user') ?: (int) auth()->id()) : (int) auth()->id();
        $day  = db_connect()->table('field_days')->where(['user_id' => $uid, 'day' => $date])->get()->getRowArray();
        $name = (string) (db_connect()->table('users')->select('username')->where('id', $uid)->get()->getRow()->username ?? '');

        return $this->render('track/day', ['day' => $day, 'r' => $day ? FieldTrack::analyse((int) $day['id']) : null, 'date' => $date, 'uid' => $uid, 'name' => $name,
            'manager' => $this->manager(), 'staff' => $this->manager() ? db_connect()->table('users')->select('id, username')->where('active', 1)->where('deleted_at', null)->orderBy('username')->get()->getResultArray() : []]);
    }

    /** Manager: the stop time (minutes standing still = a stop). */
    public function settings()
    {
        $this->requirePermission('map.all');
        $m = (int) $this->request->getPost('stop_min');
        setting('Solar.trackStopMin', max(3, min(60, $m ?: 10)));

        return redirect()->back()->with('message', 'Saved: ' . FieldTrack::stopMinutes() . ' minutes or more in one place is a stop.');
    }
}
