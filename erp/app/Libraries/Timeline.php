<?php

namespace App\Libraries;

/**
 * Customer 360: every touchpoint of a lead / customer in one list, newest first —
 * enquiry and ad, follow-ups, WhatsApp chats, emails and WhatsApp updates sent, quotations
 * (sent, opened), status page visits, invoices, payments, project stages, complaints.
 */
class Timeline
{
    /** @return list<array{at:string,icon:string,kind:string,title:string,detail:string,link:string,who:string}> */
    public static function build(array $leadIds, ?int $customerId, array $phones, array $emails, int $limit = 200): array
    {
        $db   = db_connect();
        $out  = [];
        $add  = static function (?string $at, string $icon, string $kind, string $title, string $detail = '', string $link = '', $who = null) use (&$out): void {
            if ($at) {
                $out[] = ['at' => $at, 'icon' => $icon, 'kind' => $kind, 'title' => $title, 'detail' => $detail, 'link' => $link, 'who' => $who ? user_name((int) $who) : ''];
            }
        };
        $leadIds = array_values(array_filter(array_map('intval', $leadIds)));
        $phones  = array_values(array_unique(array_filter(array_map(static fn ($p) => LeadInbox::phone((string) $p), $phones))));
        $emails  = array_values(array_unique(array_filter(array_map(static fn ($e) => strtolower(trim((string) $e)), $emails))));
        $waIds   = array_map(static fn ($p) => '91' . $p, $phones);

        if ($leadIds) {
            foreach ($db->table('leads')->whereIn('id', $leadIds)->get()->getResultArray() as $l) {
                $add($l['created_at'], 'bi-megaphone', 'lead', 'Enquiry from ' . ($l['source'] ?: 'unknown source'), trim(($l['campaign'] ? 'Ad / campaign: ' . $l['campaign'] . "\n" : '') . (string) $l['notes']), 'admin/leads/' . $l['id'], $l['created_by']);
            }
            foreach ($db->table('lead_followups')->whereIn('lead_id', $leadIds)->get()->getResultArray() as $f) {
                $add($f['created_at'], 'bi-telephone', 'followup', 'Follow-up' . ($f['status_after'] ? ' · ' . $f['status_after'] : ''), (string) $f['note'], 'admin/leads/' . $f['lead_id'], $f['created_by']);
            }
        }
        if ($db->tableExists('wa_contacts') && ($leadIds || $waIds)) {
            $b = $db->table('wa_messages m')->select('m.*, c.id AS cid, c.channel')->join('wa_contacts c', 'c.id = m.contact_id')->groupStart();
            $leadIds ? $b->whereIn('c.lead_id', $leadIds) : $b->where('1 = 0', null, false);
            if ($waIds) {
                $b->orWhereIn('c.wa_id', $waIds);
            }
            foreach ($b->groupEnd()->orderBy('m.id', 'DESC')->limit(150)->get()->getResultArray() as $m) {
                $in = $m['direction'] === 'in';
                $ch = ['messenger' => ['bi-messenger', 'Messenger'], 'instagram' => ['bi-instagram', 'Instagram']][$m['channel'] ?? ''] ?? ['bi-whatsapp', 'WhatsApp'];
                $add($m['created_at'], $ch[0], 'chat', $in ? $ch[1] . ' from customer' : ($m['user_id'] ? $ch[1] . ' reply' : $ch[1] . ' auto-reply'), (string) $m['body'] . ($m['media_path'] ? ' [' . $m['type'] . ']' : ''), 'admin/whatsapp?c=' . $m['cid'], $m['user_id']);
            }
        }
        $recips = array_merge($phones, array_map(static fn ($p) => '91' . $p, $phones), $emails);
        if ($recips) {
            foreach ($db->table('message_log')->whereIn('recipient', $recips)->orderBy('id', 'DESC')->limit(100)->get()->getResultArray() as $m) {
                $add($m['created_at'], $m['channel'] === 'email' ? 'bi-envelope' : 'bi-whatsapp', 'message', ucfirst($m['channel']) . ' sent: ' . str_replace('_', ' ', (string) $m['event']), $m['status'] !== 'sent' ? 'Status: ' . $m['status'] : '');
            }
        }
        $q = $db->table('quotations');
        if ($leadIds || $customerId) {
            $q->groupStart();
            $leadIds ? $q->whereIn('lead_id', $leadIds) : $q->where('1 = 0', null, false);
            if ($customerId) {
                $q->orWhere('customer_id', $customerId);
            }
            foreach ($q->groupEnd()->get()->getResultArray() as $r) {
                $link = 'admin/quotations/' . $r['id'];
                $add($r['created_at'], 'bi-file-earmark-text', 'quote', 'Quotation ' . $r['quote_no'] . ' · ' . money($r['total']), (float) $r['capacity_kw'] ? qty($r['capacity_kw']) . ' kW' : '', $link, $r['created_by']);
                $add($r['sent_at'], 'bi-send', 'quote', 'Quotation ' . $r['quote_no'] . ' sent', '', $link);
            }
        }
        $t = $db->table('touchpoints');
        if ($leadIds || $customerId) {
            $t->groupStart();
            $leadIds ? $t->whereIn('lead_id', $leadIds) : $t->where('1 = 0', null, false);
            if ($customerId) {
                $t->orWhere('customer_id', $customerId);
            }
            foreach ($t->groupEnd()->orderBy('id', 'DESC')->limit(100)->get()->getResultArray() as $r) {
                $add($r['created_at'], 'bi-eye', 'opened', (string) $r['detail'], '', $r['kind'] === 'quote_opened' ? 'admin/quotations/' . $r['ref_id'] : ($r['kind'] === 'design_opened' ? 'admin/designs/' . $r['ref_id'] : 'admin/projects/' . $r['ref_id']));
            }
        }
        if (($leadIds || $customerId) && $db->tableExists('checkins')) {
            $k = $db->table('checkins')->groupStart();
            $leadIds ? $k->whereIn('lead_id', $leadIds) : $k->where('1 = 0', null, false);
            if ($customerId) {
                $k->orWhere('customer_id', $customerId);
            }
            $radius = (int) setting('Solar.checkinRadiusM') ?: 300;
            foreach ($k->groupEnd()->orderBy('id', 'DESC')->limit(100)->get()->getResultArray() as $r) {
                $where = $r['distance_m'] === null ? 'site location saved' : ((int) $r['distance_m'] <= $radius ? 'at the site' : 'away from the site (' . round($r['distance_m'] / 1000, 1) . ' km)');
                $add($r['created_at'], 'bi-geo-alt-fill', 'visit', 'Site visit check-in', $where, 'admin/checkins?from=' . substr($r['created_at'], 0, 10), $r['user_id']);
            }
        }
        if ($customerId) {
            foreach ($db->table('invoices')->where('customer_id', $customerId)->get()->getResultArray() as $r) {
                $add($r['created_at'], 'bi-receipt', 'invoice', 'Invoice ' . $r['invoice_no'] . ' · ' . money($r['total']), 'Status: ' . $r['status'], 'admin/invoices/' . $r['id'], $r['created_by']);
            }
            foreach ($db->table('proformas')->where('customer_id', $customerId)->get()->getResultArray() as $r) {
                $add($r['created_at'], 'bi-file-earmark-ruled', 'invoice', 'Proforma ' . $r['proforma_no'] . ' · ' . money($r['total']), 'Status: ' . $r['status'], 'admin/proformas/' . $r['id'], $r['created_by']);
            }
            foreach ($db->table('payments')->where('customer_id', $customerId)->get()->getResultArray() as $r) {
                $add($r['created_at'], 'bi-cash-coin', 'payment', 'Payment received ' . money($r['amount']), strtoupper((string) $r['mode']) . ' · ' . $r['receipt_no'] . ($r['invoice_id'] ? '' : ' · advance on proforma'), $r['invoice_id'] ? 'admin/invoices/' . $r['invoice_id'] : 'admin/proformas/' . $r['proforma_id'], $r['created_by']);
            }
            foreach ($db->table('project_stages s')->select('s.*, p.project_no')->join('projects p', 'p.id = s.project_id')->where('p.customer_id', $customerId)->where('s.status', 'done')->get()->getResultArray() as $r) {
                $add($r['completed_at'], 'bi-check2-circle', 'project', Workflow::stageTitle((string) $r['stage']) . ' done · ' . $r['project_no'], '', 'admin/projects/' . $r['project_id'] . '#stage-' . $r['stage'], $r['completed_by']);
            }
            foreach ($db->table('service_tickets')->where('customer_id', $customerId)->get()->getResultArray() as $r) {
                $add($r['created_at'], 'bi-tools', 'service', 'Complaint ' . $r['ticket_no'] . ' · ' . $r['category'], (string) $r['description'], 'admin/service/' . $r['id'], $r['created_by']);
                $add($r['resolved_at'], 'bi-tools', 'service', 'Complaint ' . $r['ticket_no'] . ' resolved', (string) $r['resolution'], 'admin/service/' . $r['id'], $r['resolved_by']);
            }
        }
        usort($out, static fn ($a, $b) => strcmp($b['at'], $a['at']));

        return array_slice($out, 0, $limit);
    }

    public static function forLead(array $lead): array
    {
        $ids = [(int) $lead['id']];
        $c   = null;
        if ($lead['customer_id']) {
            $c   = db_connect()->table('customers')->select('id, phone, email')->where('id', $lead['customer_id'])->get()->getRowArray();
        }

        return self::build($ids, $c ? (int) $c['id'] : null, [$lead['phone'], $c['phone'] ?? null], [$lead['email'], $c['email'] ?? null]);
    }

    public static function forCustomer(array $c): array
    {
        $db   = db_connect();
        $ids  = array_column($db->table('leads')->select('id')->where('customer_id', $c['id'])->get()->getResultArray(), 'id');
        if ($c['phone'] && ($p = LeadInbox::phone((string) $c['phone'])) !== '') {
            $ids = array_merge($ids, array_column($db->table('leads')->select('id')->where('phone', $p)->where('deleted_at', null)->get()->getResultArray(), 'id'));
        }

        return self::build(array_unique($ids), (int) $c['id'], [$c['phone']], [$c['email'] ?? null]);
    }
}
