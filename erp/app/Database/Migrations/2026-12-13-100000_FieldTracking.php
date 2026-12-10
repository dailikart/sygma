<?php

namespace App\Database\Migrations;

/**
 * Automatic travel tracking of field staff: one row per person per working day (Start day → End day)
 * and the GPS points the phone sends while the day is on. Stops and legs are worked out from the points.
 */
class FieldTracking extends BaseSchema
{
    public function up()
    {
        if (! $this->db->tableExists('field_days')) {
            $this->forge->addField($this->id() + [
                'user_id'    => $this->fk(),
                'day'        => $this->date(false),
                'status'     => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'on'], // on | ended
                'started_at' => $this->datetime(),
                'ended_at'   => $this->datetime(),
                'km'         => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => 0],
                'points'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
                'last_at'    => $this->datetime(),
                'last_lat'   => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
                'last_lng'   => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey(['user_id', 'day']);
            $this->forge->createTable('field_days', true);
        }
        if (! $this->db->tableExists('gps_points')) {
            $this->forge->addField($this->id() + [
                'day_id'      => $this->fk(),
                'lat'         => ['type' => 'DECIMAL', 'constraint' => '9,6'],
                'lng'         => ['type' => 'DECIMAL', 'constraint' => '9,6'],
                'acc'         => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true],
                'recorded_at' => ['type' => 'DATETIME'],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey(['day_id', 'recorded_at']);
            $this->forge->createTable('gps_points', true);
        }
    }

    public function down()
    {
        $this->forge->dropTable('gps_points', true);
        $this->forge->dropTable('field_days', true);
    }
}
