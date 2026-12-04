<?php

namespace App\Controllers\Admin;

use App\Libraries\Features;
use App\Libraries\Saas;

/**
 * Administration → Your Plan (multi-company installs): the company's plan, users used,
 * what each plan includes and whom to contact to upgrade. Locked menu items open it.
 */
class Plan extends AdminController
{
    public function index()
    {
        $this->requirePermission('settings.manage');
        $c = Saas::current();
        if (! $c) {
            return redirect()->to('admin');
        }
        $key  = (string) $this->request->getGet('f');
        $all  = Features::all();
        $want = isset($all[$key]) && ! Features::on($key) ? $key : null;
        $biz  = [];
        try {
            $biz = \App\Libraries\OwnerBilling::biz();
        } catch (\Throwable) {
        }
        $plans = [];
        foreach (Features::plans() as $k => $p) {
            $off = Features::withDependants($p['off']);
            $plans[$k] = $p + ['has' => array_values(array_filter(array_keys($all), static fn ($f) => ! in_array($f, $off, true) && ! str_contains($f, '.b2b')))];
        }

        return $this->render('plan/index', [
            'company' => $c, 'current' => Features::planKey($c['plan'] ?? null), 'plans' => $plans, 'all' => $all,
            'want' => $want, 'wantPlan' => $want ? Features::planFor($want) : null, 'users' => Saas::usage()['users'] ?? null, 'biz' => $biz,
        ]);
    }
}
