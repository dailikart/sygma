<?php

namespace App\Libraries;

/**
 * "Hot lead" moments: the customer opened the quotation, opened the project status page, replied on
 * WhatsApp … Recorded for the customer timeline and sent at once to the salesperson (pop-up + bell),
 * so they can call while the customer is looking.
 */
class HotLead
{
    /** @param int $throttleMin no second alert for the same thing within this many minutes */
    public static function touch(string $kind, string $detail, ?int $leadId, ?int $customerId, ?int $refId, string $link, array $notify, int $throttleMin = 120): void
    {
        try {
            $db  = db_connect();
            $now = date('Y-m-d H:i:s');
            $recent = $refId !== null && $db->table('touchpoints')->where(['kind' => $kind, 'ref_id' => $refId])
                ->where('created_at >=', date('Y-m-d H:i:s', time() - $throttleMin * 60))->countAllResults() > 0;
            if ($recent) {
                return; // already on the timeline and alerted a moment ago
            }
            $db->table('touchpoints')->insert(['lead_id' => $leadId, 'customer_id' => $customerId, 'kind' => $kind, 'ref_id' => $refId,
                'detail' => mb_substr($detail, 0, 255), 'created_at' => $now]);
            $users = array_values(array_unique(array_filter(array_map('intval', $notify))));
            $title = '🔥 ' . $detail;
            if (Features::on('automation.hot_leads')) { // on the timeline always; the pop-up alert is a plan feature
                $users ? Notifier::users($users, $title, 'Good time to call.', $link) : Notifier::role('marketing', $title, 'Good time to call.', $link);
            }
        } catch (\Throwable $e) {
            log_message('error', 'HotLead: ' . $e->getMessage());
        }
    }

    /** The salesperson for a lead / customer: the lead's assignee, else whoever created it. */
    public static function owners(?int $leadId, ?int $customerId, array $extra = []): array
    {
        $db = db_connect();
        $l  = null;
        if ($leadId) {
            $l = $db->table('leads')->select('assigned_to, created_by')->where('id', $leadId)->get()->getRowArray();
        } elseif ($customerId) {
            $l = $db->table('leads')->select('assigned_to, created_by')->where('customer_id', $customerId)->orderBy('id', 'DESC')->get()->getRowArray();
        }

        return array_merge($extra, $l ? [$l['assigned_to'] ?: $l['created_by']] : []);
    }
}
