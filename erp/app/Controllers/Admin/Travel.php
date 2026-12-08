<?php

namespace App\Controllers\Admin;

use App\Libraries\TravelAllowance as T;

/**
 * Travel (petrol) allowance: km per person from GPS check-ins, approval at a rate per km, paid / unpaid.
 * Field staff (map.view) see their own; managers (map.all) see everyone, approve, set rates and mark paid.
 */
class Travel extends AdminController
{
    private function all(): bool
    {
        return can('map.all');
    }

    /** From / to of the chosen period (this week by default). */
    private function period(): array
    {
        $g   = $this->request->getGet();
        $ok  = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
        $pre = (string) ($g['p'] ?? '');
        $mon = strtotime('monday this week');
        [$from, $to] = match ($pre) {
            'lastweek'  => [date('Y-m-d', strtotime('-7 days', $mon)), date('Y-m-d', strtotime('-1 day', $mon))],
            'month'     => [date('Y-m-01'), date('Y-m-d')],
            'lastmonth' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
            default     => [$ok($g['from'] ?? null) ? $g['from'] : date('Y-m-d', $mon), $ok($g['to'] ?? null) ? $g['to'] : date('Y-m-d')],
        };
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    public function index()
    {
        $this->requirePermission('map.view', 'map.all');
        [$from, $to] = $this->period();
        $me   = (int) auth()->id();
        $user = $this->all() ? ((int) $this->request->getGet('user') ?: null) : $me;
        $rows = T::summary($from, $to, $user);

        if ($this->request->getGet('export')) {
            return (new Reports())->initControllerFrom($this)->excelOut('Travel-allowance-' . $from . '-to-' . $to,
                ['Person', 'From', 'To', 'Days', 'Visits', 'GPS km', 'Approved km', 'Rate per km', 'Amount', 'Status'],
                array_map(static fn ($r) => [$r['name'], $from, $to, $r['days'], $r['visits'], (float) $r['km'], (float) ($r['claim']['km'] ?? 0),
                    (float) ($r['claim']['rate'] ?? $r['rate']), (float) ($r['claim']['amount'] ?? $r['amount']), $r['claim'] ? ucfirst($r['claim']['status']) : 'Not approved'], $rows));
        }
        $staff = $this->all() ? db_connect()->table('users')->select('id, username')->where('active', 1)->where('deleted_at', null)->orderBy('username')->get()->getResultArray() : [];

        return $this->render('travel/index', ['rows' => $rows, 'from' => $from, 'to' => $to, 'user' => $user, 'all' => $this->all(), 'staff' => $staff,
            'cfg' => T::config(), 'claims' => T::claims(date('Y-m-d', strtotime('-6 months')), date('Y-m-d'), $this->all() ? null : $me),
            'detail' => $user ? T::days($user, $from, $to) : null]);
    }

    public function approve()
    {
        $this->requirePermission('map.all');
        $p  = $this->request->getPost();
        $ok = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
        if (! $ok($p['from'] ?? null) || ! $ok($p['to'] ?? null) || ! (int) ($p['user'] ?? 0)) {
            return $this->back('Choose the person and the period.');
        }
        try {
            T::approve((int) $p['user'], $p['from'], $p['to'], ($p['km'] ?? '') !== '' ? (float) $p['km'] : null, ($p['rate'] ?? '') !== '' ? (float) $p['rate'] : null, trim((string) ($p['note'] ?? '')), (int) auth()->id());
        } catch (\RuntimeException $e) {
            return $this->back($e->getMessage());
        }

        return redirect()->back()->with('message', 'Travel allowance approved.');
    }

    public function paid($id)
    {
        $this->requirePermission('map.all');
        $c = $this->findOr404('travel_claims', $id);
        $db = db_connect()->table('travel_claims')->where('id', $c['id']);
        if ($c['status'] === 'paid') {
            $db->update(['status' => 'approved', 'paid_at' => null, 'paid_how' => null]);

            return redirect()->back()->with('message', 'Marked as not paid.');
        }
        $db->update(['status' => 'paid', 'paid_at' => date('Y-m-d H:i:s'), 'paid_how' => mb_substr(trim((string) $this->request->getPost('how')), 0, 60) ?: null]);

        return redirect()->back()->with('message', 'Marked as paid.');
    }

    public function delete($id)
    {
        $this->requirePermission('map.all');
        $c = $this->findOr404('travel_claims', $id);
        if ($c['status'] === 'paid') {
            return $this->back('This claim is paid. Mark it as not paid first.');
        }
        db_connect()->table('travel_claims')->where('id', $c['id'])->delete();

        return redirect()->back()->with('message', 'Approval undone.');
    }

    public function rates()
    {
        $this->requirePermission('map.all');
        $p     = $this->request->getPost();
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

        return redirect()->back()->with('message', 'Rates saved.');
    }
}
