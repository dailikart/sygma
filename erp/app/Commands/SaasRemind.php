<?php

namespace App\Commands;

use App\Libraries\OwnerBilling;
use App\Libraries\Saas;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Renewal reminders to client companies (and a summary to the owner). Daily cron, e.g. 09:00:
 *   0 9 * * * /usr/bin/php /path/to/erp/spark saas:remind
 * Without it, the reminders go out on the owner's first visit to the panel each day.
 */
class SaasRemind extends BaseCommand
{
    protected $group       = 'Sygma SaaS';
    protected $name        = 'saas:remind';
    protected $description = 'Emails subscription renewal reminders (30, 15, 7, 3, 1 days before, on the day, 3 and 7 days after).';

    public function run(array $params)
    {
        if (! Saas::enabled()) {
            CLI::error('Multi-company mode is off.');

            return 1;
        }
        Saas::install();
        $out = OwnerBilling::runReminders(CLI::getOption('force') !== null);
        CLI::write($out ? implode("\n", $out) : 'Nothing to send today.');

        return 0;
    }
}
