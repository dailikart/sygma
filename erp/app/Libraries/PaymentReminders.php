<?php

namespace App\Libraries;

/**
 * Reminds customers about an invoice balance before and after its due date (WhatsApp template
 * "payment_due" if mapped, and email), and lists what is due for the office.
 */
class PaymentReminders
{
    /** Days relative to the due date on which reminders go: e.g. "3,0,-3,-7" = 3 days before, on the day, 3 and 7 days after. */
    public static function days(): array
    {
        $out = [];
        foreach (explode(',', (string) (setting('Solar.payReminderDays') ?: '3,0,-3,-7')) as $d) {
            if (preg_match('/^\s*-?\d+\s*$/', $d)) {
                $out[] = (int) $d;
            }
        }

        return array_values(array_unique($out));
    }

    /** Open invoices with a balance and a due date up to $until (default: the next 7 days and everything overdue). */
    public static function due(?string $until = null, ?string $from = null): array
    {
        $b = db_connect()->table('invoices i')
            ->select('i.id, i.invoice_no, i.invoice_date, i.due_date, i.total, i.amount_paid, i.status, i.reminded_on, i.reminders_sent, i.customer_id, i.project_id, c.name, c.phone, c.email, p.project_no')
            ->select('(i.total - i.amount_paid) AS balance', false)
            ->join('customers c', 'c.id = i.customer_id')
            ->join('projects p', 'p.id = i.project_id', 'left')
            ->whereNotIn('i.status', ['paid', 'cancelled'])->where('i.due_date IS NOT NULL', null, false)
            ->where('(i.total - i.amount_paid) >', 0.5)
            ->where('i.due_date <=', $until ?? date('Y-m-d', strtotime('+7 days')));
        if ($from) {
            $b->where('i.due_date >=', $from);
        }

        return $b->orderBy('i.due_date')->get()->getResultArray();
    }

    public static function daysLeft(string $due): int
    {
        return (int) floor((strtotime($due) - strtotime(date('Y-m-d'))) / 86400);
    }

    /** Sends one reminder now; returns the result text for the screen. */
    public static function send(array $inv): string
    {
        $dl      = self::daysLeft($inv['due_date']);
        $balance = (float) $inv['balance'];
        $when    = $dl > 0 ? 'is due on ' . fdate($inv['due_date']) : ($dl === 0 ? 'is due today' : 'was due on ' . fdate($inv['due_date']));
        $bank    = trim((string) setting('Solar.invoiceBank'));
        $body    = "Dear {$inv['name']},\n\nThis is a friendly reminder that the balance of ₹" . number_format($balance, 2) . " for invoice {$inv['invoice_no']}"
            . ($inv['project_no'] ? " (project {$inv['project_no']})" : '') . " {$when}.\n"
            . ($bank !== '' ? "\nPayment details:\n{$bank}\n" : '')
            . "\nIf you have already paid, please ignore this message or send us the payment reference. Thank you!";
        $res = Messenger::customer('payment_due', ['name' => $inv['name'], 'phone' => $inv['phone'], 'email' => $inv['email']], [
            'invoice_no' => $inv['invoice_no'], 'balance' => number_format($balance, 2), 'due_date' => fdate($inv['due_date']),
            'project_no' => (string) $inv['project_no'], 'days' => (string) $dl,
        ], 'Payment reminder – invoice ' . $inv['invoice_no'] . ' (₹' . number_format($balance, 2) . ')', $body, (bool) setting('Solar.payReminderEmail'));
        db_connect()->table('invoices')->where('id', $inv['id'])->set('reminded_on', date('Y-m-d'))->set('reminders_sent', 'reminders_sent + 1', false)->update();

        return $res;
    }

    /** Daily run: reminders on the configured days, and a note to accounts about what is due. */
    public static function run(): array
    {
        if (! Features::on('automation')) {
            return ['sent' => 0, 'skipped' => 'Automatic payment reminders are not in your plan. Use Remind now on Payments Due.'];
        }
        if (! setting('Solar.payReminderEnabled')) {
            return ['sent' => 0, 'skipped' => 'Payment reminders are switched off (Settings → Payment reminders).'];
        }
        $days = self::days();
        $sent = 0;
        $list = self::due(date('Y-m-d', strtotime('+' . max([0, ...$days]) . ' days')));
        foreach ($list as $inv) {
            if (in_array(self::daysLeft($inv['due_date']), $days, true) && $inv['reminded_on'] !== date('Y-m-d')) {
                self::send($inv);
                $sent++;
            }
        }
        $week = self::due(date('Y-m-d', strtotime('+7 days')));
        if ($week) {
            $sum = array_sum(array_map(static fn ($r) => (float) $r['balance'], $week));
            Notifier::role('accounts', count($week) . ' payment(s) due this week or overdue – ₹' . number_format($sum), 'Balance to collect, incl. overdue invoices.', 'admin/payments-due');
        }

        return ['sent' => $sent, 'due' => count($week)];
    }
}
