<?php

namespace App\Commands;

use App\Libraries\PaymentReminders;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Daily payment reminders to customers. Cron: 30 9 * * * cd /path/to/erp && php spark payments:remind
 * (multi-company: php spark saas:run "payments:remind")
 */
class PaymentsRemind extends BaseCommand
{
    protected $group       = 'Solar';
    protected $name        = 'payments:remind';
    protected $description = 'Reminds customers about invoice balances before / after the due date (WhatsApp + email).';

    public function run(array $params)
    {
        helper(['app', 'setting', 'url']);
        $r = PaymentReminders::run();
        CLI::write(isset($r['skipped']) ? $r['skipped'] : "Reminders sent: {$r['sent']}. Invoices due this week or overdue: {$r['due']}.", 'green');
    }
}
