<?php

namespace App\Database\Migrations;

/**
 * Field visits a person chose to do on a day ("Go today"). Only these go into the day's navigation
 * and count as planned; other assigned tasks wait for another day.
 */
class FieldPicks extends BaseSchema
{
    public function up()
    {
        if (! $this->db->tableExists('field_picks')) {
            $this->forge->addField($this->id() + [
                'user_id'    => $this->fk(),
                'day'        => $this->date(false),
                'kind'       => ['type' => 'VARCHAR', 'constraint' => 20],
                'ref_id'     => $this->fk(),
                'created_at' => $this->datetime(),
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey(['user_id', 'day', 'kind', 'ref_id']);
            $this->forge->createTable('field_picks', true);
        }
    }

    public function down()
    {
        $this->forge->dropTable('field_picks', true);
    }
}
