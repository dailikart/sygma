<?php

namespace App\Commands;

use App\Libraries\LeadInbox;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** php spark leads:fill-from-notes : copies a phone, place or EB bill that a Meta form's own questions left in the notes into the lead fields. */
class LeadsFillFromNotes extends BaseCommand
{
    protected $group       = 'Solar';
    protected $name        = 'leads:fill-from-notes';
    protected $description = 'Fills empty lead phone / location / EB bill from the notes of Meta form leads.';

    public function run(array $params)
    {
        helper(['app', 'setting']);
        CLI::write(LeadInbox::fillFromNotes() . ' leads updated.');
    }
}
