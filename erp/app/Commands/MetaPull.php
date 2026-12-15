<?php

namespace App\Commands;

use App\Libraries\OwnerLeads;
use App\Libraries\Saas;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Cron (multi-company install): php spark meta:pull   — every 15 minutes.
 * Fetches the owner's Facebook / Instagram lead-ad leads straight from Meta, so a lead whose
 * notification did not arrive is still added (no duplicates).
 */
class MetaPull extends BaseCommand
{
    protected $group       = 'Solar';
    protected $name        = 'meta:pull';
    protected $description = 'Fetches missed Meta lead-ad leads into the owner Leads.';

    public function run(array $params)
    {
        helper(['app', 'setting']);
        if (! Saas::enabled()) {
            CLI::write('Only for the multi-company install.');

            return;
        }
        if (OwnerLeads::get('metaPageToken') === '' && ! \App\Libraries\MetaConnect::forCompany(null)) {
            CLI::write('No Page token / connected Page: nothing to fetch.');

            return;
        }
        $r = OwnerLeads::pullMeta(3);
        $m = $r['added'] . ' added, ' . ($r['filled'] ? $r['filled'] . ' filled in, ' : '') . $r['skipped'] . ' already here' . ($r['errors'] ? '. ' . implode(' ', $r['errors']) : '');
        OwnerLeads::set('metaPullLast', date('Y-m-d H:i:s') . ' (automatic) · ' . $m);
        CLI::write($m);
    }
}
