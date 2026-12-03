<?php

namespace App\Database\Migrations;

/** WhatsApp inbox (Meta Cloud API): one row per WhatsApp contact, one per message in or out. */
class WhatsAppInbox extends BaseSchema
{
    public function up()
    {
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'wa_id'           => ['type' => 'VARCHAR', 'constraint' => 20],
            'name'            => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'lead_id'         => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'last_in_at'      => ['type' => 'DATETIME', 'null' => true],
            'last_message_at' => ['type' => 'DATETIME', 'null' => true],
            'last_text'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'unread'          => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'menu_state'      => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'away_on'         => ['type' => 'DATE', 'null' => true],
            'ad_headline'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('wa_id');
        $this->forge->addKey('last_message_at');
        $this->forge->createTable('wa_contacts', true);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'contact_id'    => ['type' => 'INT', 'unsigned' => true],
            'direction'     => ['type' => 'VARCHAR', 'constraint' => 3],   // in | out
            'type'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'text'],
            'body'          => ['type' => 'TEXT', 'null' => true],
            'media_path'    => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'media_mime'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'wa_message_id' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'status'        => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => true],   // sent delivered read failed received
            'error'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'user_id'       => ['type' => 'INT', 'unsigned' => true, 'null' => true],      // NULL on "out" = auto-reply
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('contact_id');
        $this->forge->addUniqueKey('wa_message_id');
        $this->forge->createTable('wa_messages', true);
    }

    public function down()
    {
        $this->forge->dropTable('wa_messages', true);
        $this->forge->dropTable('wa_contacts', true);
    }
}
