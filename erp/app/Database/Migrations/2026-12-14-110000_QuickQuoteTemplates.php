<?php

namespace App\Database\Migrations;

/**
 * Quick Quote templates: a named set of Quick Quote options (system, panel, inverter, wiring …).
 * Staff pick one, type the customer and the units / kW, and generate. Shared ones are seen by everyone.
 */
class QuickQuoteTemplates extends BaseSchema
{
    public function up()
    {
        if (! $this->db->tableExists('quick_quote_templates')) {
            $this->forge->addField($this->id() + [
                'name'       => $this->str(100, false),
                'options'    => $this->text(),
                'shared'     => $this->bool(0),
                'created_by' => $this->fk(true),
                'created_at' => $this->datetime(),
                'updated_at' => $this->datetime(),
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('created_by');
            $this->forge->createTable('quick_quote_templates', true);
        }
    }

    public function down()
    {
        $this->forge->dropTable('quick_quote_templates', true);
    }
}
