<?php

namespace App\Controllers;

use App\Libraries\FieldTrack;
use CodeIgniter\Shield\Entities\User;

/**
 * API for the Sygma Field Android app (installed from the company's own site, no Play Store).
 * The app logs in once with email + password and keeps a token; then: Start my day, GPS points
 * (also while the phone is locked), End my day. Same data as the Check-in tab in the browser.
 */
class FieldApp extends BaseController
{
    private ?User $user = null;

    private function json(array $d, int $code = 200)
    {
        return $this->response->setStatusCode($code)->setJSON($d);
    }

    /** The user behind the Bearer token, or null. */
    private function who(): ?User
    {
        $h = $this->request->getHeaderLine('Authorization');
        if (! preg_match('/^Bearer\s+(\S+)$/i', $h, $m)) {
            return null;
        }
        $r = auth('tokens')->check(['token' => $m[1]]);
        if (! $r->isOK()) {
            return null;
        }
        $u = $r->extraInfo();
        if (! $u instanceof User || ! $u->active || ! ($u->can('map.view') || $u->can('map.all'))) {
            return null;
        }
        // keep the token alive (Shield expires unused tokens)
        if (($t = $u->getAccessToken($m[1])) !== null) {
            model(\CodeIgniter\Shield\Models\UserIdentityModel::class)->builder()->where('id', $t->id)->update(['last_used_at' => date('Y-m-d H:i:s')]);
        }

        return $this->user = $u;
    }

    private function denied()
    {
        return $this->json(['ok' => false, 'error' => 'Please log in again.', 'login' => true], 401);
    }

    private function in(): array
    {
        $j = $this->request->getJSON(true);

        return is_array($j) ? $j : (array) $this->request->getPost();
    }

    public function login()
    {
        $in = $this->in();
        $r  = auth('session')->check(['email' => trim((string) ($in['email'] ?? '')), 'password' => (string) ($in['password'] ?? '')]);
        if (! $r->isOK()) {
            return $this->json(['ok' => false, 'error' => 'Wrong email or password.'], 401);
        }
        $u = $r->extraInfo();
        if (! $u->active) {
            return $this->json(['ok' => false, 'error' => 'Your login is switched off. Ask your office.'], 403);
        }
        if (! ($u->can('map.view') || $u->can('map.all'))) {
            return $this->json(['ok' => false, 'error' => 'Travel tracking is not allowed for your role. Ask your office to give "Map & routes" access.'], 403);
        }
        $token = $u->generateAccessToken('Sygma Field app ' . mb_substr((string) ($in['device'] ?? 'phone'), 0, 40));

        return $this->json(['ok' => true, 'token' => $token->raw_token, 'name' => $u->username, 'company' => (string) setting('Solar.companyName')] + $this->state((int) $u->id));
    }

    public function logout()
    {
        if ($u = $this->who()) {
            preg_match('/^Bearer\s+(\S+)$/i', $this->request->getHeaderLine('Authorization'), $m);
            $u->revokeAccessToken($m[1]);
        }

        return $this->json(['ok' => true]);
    }

    public function status()
    {
        if (! $u = $this->who()) {
            return $this->denied();
        }

        return $this->json(['ok' => true, 'name' => $u->username, 'company' => (string) setting('Solar.companyName')] + $this->state((int) $u->id));
    }

    public function start()
    {
        if (! $u = $this->who()) {
            return $this->denied();
        }
        $in = $this->in();
        try {
            FieldTrack::start((int) $u->id, (float) ($in['lat'] ?? 0), (float) ($in['lng'] ?? 0), isset($in['acc']) ? (int) $in['acc'] : null);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        return $this->json(['ok' => true] + $this->state((int) $u->id));
    }

    public function points()
    {
        if (! $u = $this->who()) {
            return $this->denied();
        }
        $in = $this->in();
        $n  = FieldTrack::addPoints((int) $u->id, is_array($in['points'] ?? null) ? $in['points'] : []);

        return $this->json(['ok' => true, 'saved' => $n] + $this->state((int) $u->id, false));
    }

    public function end()
    {
        if (! $u = $this->who()) {
            return $this->denied();
        }
        $in = $this->in();
        try {
            FieldTrack::end((int) $u->id, isset($in['lat']) ? (float) $in['lat'] : null, isset($in['lng']) ? (float) $in['lng'] : null, isset($in['acc']) ? (int) $in['acc'] : null);
        } catch (\RuntimeException $e) {
            // already ended (e.g. from the browser): just report the state
        }

        return $this->json(['ok' => true] + $this->state((int) $u->id));
    }

    /** Tick / untick "Go today" on a task: {key: "kind:ref", on: true|false}. */
    public function pick()
    {
        if (! $u = $this->who()) {
            return $this->denied();
        }
        $in = $this->in();
        [$kind, $ref] = array_pad(explode(':', (string) ($in['key'] ?? '')), 2, 0);
        if (! isset(\App\Libraries\FieldMap::KINDS[$kind]) || ! FieldTrack::pick((int) $u->id, date('Y-m-d'), $kind, (int) $ref, ! empty($in['on']))) {
            return $this->json(['ok' => false, 'error' => 'This task is not in your list.'], 422);
        }

        return $this->json(['ok' => true] + $this->state((int) $u->id));
    }

    /** What the app shows: on / off, km, and today's stops in plain words. */
    private function state(int $uid, bool $stops = true): array
    {
        $day = FieldTrack::today($uid);
        $out = ['on' => $day && $day['status'] === 'on', 'started' => $day ? date('h:i A', strtotime((string) $day['started_at'])) : null,
            'ended' => $day && $day['ended_at'] ? date('h:i A', strtotime((string) $day['ended_at'])) : null, 'km' => $day ? (float) $day['km'] : 0.0];
        if ($stops) {
            // Tasks from the office; the chosen ones (Go today) in a short driving order with navigation.
            $uid   = (int) $uid;
            $route = FieldTrack::route($uid, date('Y-m-d'));
            $order = array_flip(array_map(static fn ($v) => $v['key'], $route['stops']));
            $tasks = FieldTrack::visits($uid, date('Y-m-d'));
            usort($tasks, static fn ($a, $b) => [$a['visited'] === null ? 0 : 1, $order[$a['key']] ?? 999] <=> [$b['visited'] === null ? 0 : 1, $order[$b['key']] ?? 999]);
            $out['tasks'] = array_map(static fn ($v) => ['key' => $v['key'], 'what' => $v['what'], 'name' => $v['name'], 'phone' => (string) $v['phone'], 'address' => $v['address'],
                'nav' => $v['nav'], 'picked' => $v['picked'], 'visited' => $v['visited'], 'auto' => $v['auto']], $tasks);
            $out['navAll'] = $route['nav'][0] ?? null;
        }
        if ($stops && $day) {
            $r = FieldTrack::analyse((int) $day['id']);
            $out['km']   = (float) $r['km'];
            $out['legs'] = array_map(static fn ($l) => ['from' => $r['stops'][$l['from']]['name'], 'to' => $r['stops'][$l['to']]['name'], 'km' => $l['km'],
                'time' => date('h:i A', $l['start']) . ' – ' . date('h:i A', $l['end']), 'stayed' => $r['stops'][$l['to']]['kind'] === 'stop' || $r['stops'][$l['to']]['kind'] === 'here' ? $r['stops'][$l['to']]['minutes'] : null], $r['legs']);
        }

        return $out;
    }
}
