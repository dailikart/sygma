<?php

namespace App\Database\Migrations;

/** Payment reminders: when the customer was last reminded about an invoice's balance. */
class PaymentReminders extends BaseSchema
{
    public function up()
    {
        $this->forge->addColumn('invoices', [
            'reminded_on'    => ['type' => 'DATE', 'null' => true, 'after' => 'due_date'],
            'reminders_sent' => ['type' => 'INT', 'unsigned' => true, 'default' => 0, 'after' => 'reminded_on'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('invoices', ['reminded_on', 'reminders_sent']);
    }
}
