<?php

namespace App\Commands;

use App\Libraries\Saas;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Resets every company marked "Demo company" to the sample data (or --company=code).
 * Optional cron, e.g. every night at 02:00:
 *   0 2 * * * /usr/bin/php /path/to/erp/spark saas:demo-reset
 * Without it the demo resets itself on the first visit after midnight.
 */
class SaasDemoReset extends BaseCommand
{
    protected $group       = 'Sygma SaaS';
    protected $name        = 'saas:demo-reset';
    protected $description = 'Loads the sample data again in every demo company (never touches other companies).';

    public function run(array $params)
    {
        $code = Saas::opt('company');
        $list = array_filter($code ? [Saas::findByCode((string) $code)] : Saas::companies(), static fn ($c) => $c && ! empty($c['is_demo']));
        if (! $list) {
            CLI::write($code ? "{$code} is not a demo company." : 'No demo companies.');

            return 0;
        }
        foreach ($list as $c) {
            try {
                Saas::resetDemo($c);
                CLI::write("{$c['code']}: sample data loaded", 'green');
            } catch (\Throwable $e) {
                CLI::error("{$c['code']}: " . $e->getMessage());
            }
        }

        return 0;
    }
}
