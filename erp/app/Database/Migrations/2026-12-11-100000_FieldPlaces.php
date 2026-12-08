<?php

namespace App\Database\Migrations;

/**
 * Saved places for GPS check-ins that are not a customer or lead: the store / warehouse, suppliers,
 * the EB office, banks. The first check-in at a place without a location saves it.
 */
class FieldPlaces extends BaseSchema
{
    public function up()
    {
        // Delivery drivers and the EB / subsidy person check in too (EB office, store, customer sites).
        $saved = setting()->get('AuthGroups.matrix');
        if (is_array($saved)) {
            foreach (['delivery', 'liaison'] as $group) {
                if (isset($saved[$group]) && ! array_intersect(['map.view', 'map.all', 'map.*'], $saved[$group])) {
                    $saved[$group][] = 'map.view';
                }
            }
            setting()->set('AuthGroups.matrix', $saved);
        }
        if ($this->db->tableExists('field_places')) {
            return;
        }
        $this->forge->addField($this->id() + [
            'name'       => $this->str(120, false),
            'type'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'other'],
            'address'    => $this->str(255),
            'latitude'   => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
            'longitude'  => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
            'active'     => $this->bool(1),
            'created_at' => $this->datetime(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('field_places', true);
    }

    public function down()
    {
        $this->forge->dropTable('field_places', true);
    }
}
