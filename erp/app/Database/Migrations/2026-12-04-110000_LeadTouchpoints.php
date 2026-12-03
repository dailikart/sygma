<?php

namespace App\Database\Migrations;

/** Ad campaign of a lead (for the source report) and touchpoints (quote / status page opened …) for the customer timeline. */
class LeadTouchpoints extends BaseSchema
{
    public function up()
    {
        $this->forge->addColumn('leads', ['campaign' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true, 'after' => 'external_ref']]);
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'lead_id'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'customer_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'kind'        => ['type' => 'VARCHAR', 'constraint' => 30],
            'ref_id'      => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'detail'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('lead_id');
        $this->forge->addKey('customer_id');
        $this->forge->addKey(['kind', 'ref_id', 'created_at']);
        $this->forge->createTable('touchpoints', true);
    }

    public function down()
    {
        $this->forge->dropTable('touchpoints', true);
        $this->forge->dropColumn('leads', 'campaign');
    }
}
