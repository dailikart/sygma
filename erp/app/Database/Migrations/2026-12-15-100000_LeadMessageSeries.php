<?php

namespace App\Database\Migrations;

/**
 * Lead message series: a few WhatsApp messages (text + optional picture) sent to every new lead
 * on day 0, 1, 3, 7… Staff send each one in one tap from "Lead messages to send" (free: their own
 * WhatsApp). The log keeps which lead got which message; leads.messages_stopped = the lead said STOP.
 */
class LeadMessageSeries extends BaseSchema
{
    public function up()
    {
        if (! $this->db->tableExists('lead_messages')) {
            $this->forge->addField($this->id() + [
                'day_no'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
                'title'      => $this->str(100, false),
                'message'    => $this->text(),
                'image_path' => $this->str(255),
                'is_active'  => $this->bool(1),
                'created_by' => $this->fk(true),
                'created_at' => $this->datetime(),
                'updated_at' => $this->datetime(),
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->createTable('lead_messages', true);

            $now = date('Y-m-d H:i:s');
            $stop = "\n\n(Reply STOP if you do not want these messages.)";
            foreach ([
                [0, 'Welcome + subsidy', "Hi {name}, thank you for your interest in rooftop solar with {company} ☀️\n\nUnder the PM Surya Ghar Muft Bijli Yojana, homes get a government subsidy of up to ₹78,000. We take care of everything: application, documents, net meter and the subsidy.\n\nHow much is your EB bill? Reply with the amount and we will tell you the right system size and your savings." . $stop],
                [1, 'Your bill keeps rising', "Hi {name},\n\nHere is something many home owners don't realise: your electricity bill is not just a monthly expense, it usually goes up over time.\n\nThat is why many families choose solar – not only to cut today's bill, but to protect themselves from future price hikes.\n\nCurious how much your home could save? Reply YES and our solar expert will call you."],
                [3, 'What customers save', "Hi {name},\n\nMany of our customers paid ₹4,000 to ₹8,000 every two months for electricity. After a properly designed solar system, a bill of a few hundred rupees is common.\n\nEvery home is different, but this shows what is possible with the right system.\n\nWant to know what your home could look like? Reply YES."],
                [7, 'Easy payment + free quote', "Hi {name},\n\nSolar does not need the full amount up front. Bank loans for rooftop solar are available at low interest, and the subsidy is paid straight into your bank account.\n\nShall we send you a free quotation? Reply QUOTE or call us on {phone}." . $stop],
            ] as [$day, $title, $msg]) {
                $this->db->table('lead_messages')->insert(['day_no' => $day, 'title' => $title, 'message' => $msg, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (! $this->db->tableExists('lead_message_log')) {
            $this->forge->addField($this->id() + [
                'lead_id'    => $this->fk(),
                'message_id' => $this->fk(),
                'status'     => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'sent'], // sent | skipped
                'user_id'    => $this->fk(true),
                'created_at' => $this->datetime(),
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey(['lead_id', 'message_id']);
            $this->forge->createTable('lead_message_log', true);
        }

        if (! $this->db->fieldExists('messages_stopped', 'leads')) {
            $this->forge->addColumn('leads', ['messages_stopped' => ['type' => 'DATETIME', 'null' => true]]);
        }
    }

    public function down()
    {
        $this->forge->dropTable('lead_message_log', true);
        $this->forge->dropTable('lead_messages', true);
        $this->forge->dropColumn('leads', 'messages_stopped');
    }
}
