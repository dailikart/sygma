<?php

namespace App\Database\Migrations;

/** Meta leads whose phone, place or EB bill came in a custom question stayed in the notes: copy them into the lead fields. */
class LeadFieldsFromNotes extends BaseSchema
{
    public function up()
    {
        if ($this->db->tableExists('leads')) {
            \App\Libraries\LeadInbox::fillFromNotes();
        }
    }

    public function down()
    {
    }
}
