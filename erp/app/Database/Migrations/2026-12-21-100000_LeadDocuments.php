<?php

namespace App\Database\Migrations;

/**
 * Customer documents collected while still a lead (for the subsidy application,
 * before the order is confirmed). They move to the customer when the lead is converted.
 */
class LeadDocuments extends BaseSchema
{
    public function up()
    {
        if ($this->db->fieldExists('lead_id', 'customer_documents')) {
            return;
        }
        $this->forge->modifyColumn('customer_documents', [
            'customer_id' => ['name' => 'customer_id', 'type' => 'INT', 'unsigned' => true, 'null' => true],
        ]);
        $this->forge->addColumn('customer_documents', [
            'lead_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'customer_id'],
        ]);
        $this->db->query('CREATE INDEX ' . $this->db->escapeIdentifiers($this->db->DBPrefix . 'customer_documents_lead_id') . ' ON ' . $this->db->prefixTable('customer_documents') . ' (lead_id)');
    }

    public function down()
    {
        $this->forge->dropColumn('customer_documents', 'lead_id');
    }
}
