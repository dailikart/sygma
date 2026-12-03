<?php

namespace App\Controllers\Admin;

use App\Libraries\PaymentReminders as PR;

/** Sales → Payments due: balances due this week / overdue, with "Send reminder now". */
class PaymentsDue extends AdminController
{
    public function index()
    {
        $this->requirePermission('invoices.view', 'payments.manage');
        $show = (string) ($this->request->getGet('show') ?: 'week');
        $rows = match ($show) {
            'overdue' => PR::due(date('Y-m-d', strtotime('-1 day'))),
            'month'   => PR::due(date('Y-m-d', strtotime('+30 days'))),
            default   => PR::due(date('Y-m-d', strtotime('+7 days'))),
        };

        return $this->render('payments/due', ['rows' => $rows, 'show' => $show, 'days' => PR::days(), 'on' => (bool) setting('Solar.payReminderEnabled')]);
    }

    public function remind($id)
    {
        $this->requirePermission('invoices.view', 'payments.manage');
        $inv = null;
        foreach (PR::due('9999-12-31') as $r) {
            if ((int) $r['id'] === (int) $id) {
                $inv = $r;
            }
        }
        if (! $inv) {
            return redirect()->back()->with('error', 'This invoice has no balance due.');
        }
        $res = PR::send($inv);

        return redirect()->back()->with('message', 'Reminder for ' . $inv['invoice_no'] . ' sent. ' . $res);
    }
}
