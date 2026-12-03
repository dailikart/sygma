<?php

namespace App\Controllers\Admin;

use App\Libraries\DmInbox;
use App\Libraries\MetaConnect;
use App\Libraries\WaCloud;
use App\Libraries\WaInbox;
use App\Libraries\WhatsApp;
use CodeIgniter\Exceptions\PageNotFoundException;

/** Marketing → WhatsApp Inbox (company's own number on Meta Cloud API) + Settings → Connect WhatsApp. */
class WhatsappInbox extends AdminController
{
    public function index()
    {
        $this->requirePermission('leads.view');
        $db = db_connect();
        $q  = trim((string) $this->request->getGet('q'));
        $b  = $db->table('wa_contacts c')->select('c.*, l.name AS lead_name')->join('leads l', 'l.id = c.lead_id', 'left')->where('c.last_message_at IS NOT NULL', null, false);
        if ($q !== '') {
            $b->groupStart()->like('c.name', $q)->orLike('c.wa_id', $q)->orLike('l.name', $q)->groupEnd();
        }
        $ch = (string) $this->request->getGet('ch');
        if (in_array($ch, ['whatsapp', 'messenger', 'instagram'], true)) {
            $b->where('c.channel', $ch);
        }
        $contacts = $b->orderBy('c.last_message_at', 'DESC')->limit(200)->get()->getResultArray();
        $sel = null;
        $msgs = [];
        if ($cid = (int) $this->request->getGet('c')) {
            $sel = $db->table('wa_contacts c')->select('c.*, l.name AS lead_name, l.status AS lead_status')->join('leads l', 'l.id = c.lead_id', 'left')->where('c.id', $cid)->get()->getRowArray();
            if ($sel) {
                $msgs = $db->table('wa_messages m')->select('m.*, u.username')->join('users u', 'u.id = m.user_id', 'left')->where('m.contact_id', $cid)->orderBy('m.id')->limit(500)->get()->getResultArray();
                $db->table('wa_contacts')->where('id', $cid)->update(['unread' => 0]);
            }
        }
        $open = $sel && $sel['last_in_at'] && strtotime($sel['last_in_at']) > time() - 86400;
        $tpl  = $db->table('whatsapp_templates')->where(['event' => 'chat_followup', 'is_active' => 1])->get()->getRowArray();

        return $this->render('whatsapp/inbox', ['contacts' => $contacts, 'ch' => $ch, 'sel' => $sel, 'msgs' => $msgs, 'open' => $open, 'q' => $q,
            'number' => WaCloud::current(), 'followTpl' => $tpl, 'last' => (int) ($db->table('wa_messages')->selectMax('id', 'm')->get()->getRow()->m ?? 0)]);
    }

    /** Small JSON for auto-refresh: id of the newest message. */
    public function poll()
    {
        $this->requirePermission('leads.view');

        return $this->response->setJSON(['last' => (int) (db_connect()->table('wa_messages')->selectMax('id', 'm')->get()->getRow()->m ?? 0),
            'unread' => (int) (db_connect()->table('wa_contacts')->selectSum('unread', 's')->get()->getRow()->s ?? 0)]);
    }

    public function send($id)
    {
        $this->requirePermission('leads.manage');
        [$c, $num] = $this->contact($id);
        $text = trim((string) $this->request->getPost('text'));
        $back = redirect()->to(site_url('admin/whatsapp?c=' . $c['id']));
        if ($this->request->getPost('template')) {
            $tpl = db_connect()->table('whatsapp_templates')->where(['event' => 'chat_followup', 'is_active' => 1])->get()->getRowArray();
            if (! $tpl) {
                return $back->with('error', 'Map an approved template to the event "chat_followup" in WhatsApp Templates first.');
            }
            $r = WhatsApp::sendTemplate($c['wa_id'], $tpl['template_name'], [(string) ($c['name'] ?: 'Sir/Madam')], $tpl['language']);

            return $back->with($r['ok'] ? 'message' : 'error', $r['ok'] ? 'Template sent.' : 'Not sent: ' . ($r['error'] ?? ''));
        }
        if ($text === '') {
            return $back;
        }
        if (! $c['last_in_at'] || strtotime($c['last_in_at']) < time() - 86400) {
            return $back->with('error', $c['channel'] === 'whatsapp' ? 'More than 24 hours since the customer last wrote: WhatsApp allows only an approved template now.'
                : 'More than 24 hours since the customer last wrote: Meta allows a reply only within 24 hours. Call them instead.');
        }
        if ($c['channel'] !== 'whatsapp') {
            $r = $num ? MetaConnect::sendDm($num[0], $num[1], $c['wa_id'], $text) : ['ok' => false, 'error' => 'Facebook Page not connected'];
            WaInbox::recordOutTo((int) $c['id'], 'text', $text, $r['id'] ?? null, (int) auth()->id(), $r['ok'] ? 'sent' : 'failed', $r['ok'] ? null : ($r['error'] ?? ''));

            return $r['ok'] ? $back : $back->with('error', 'Not sent: ' . ($r['error'] ?? ''));
        }
        $r = WaCloud::sendText($num, $c['wa_id'], $text);
        WaInbox::recordOut($c['wa_id'], 'text', $text, $r['id'] ?? null, (int) auth()->id(), $r['ok'] ? 'sent' : 'failed', $r['ok'] ? null : ($r['error'] ?? ''));

        return $r['ok'] ? $back : $back->with('error', 'Not sent: ' . ($r['error'] ?? ''));
    }

    public function media($msgId)
    {
        $this->requirePermission('leads.view');
        $m = db_connect()->table('wa_messages')->where('id', (int) $msgId)->get()->getRowArray();
        if (! $m || ! $m['media_path'] || str_contains($m['media_path'], '..') || ! is_file(upload_path($m['media_path']))) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->setHeader('Content-Type', $m['media_mime'] ?: 'application/octet-stream')
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($m['media_path']) . '"')->setBody(file_get_contents(upload_path($m['media_path'])));
    }

    public function connect()
    {
        $this->requirePermission('settings.manage');
        $c = \App\Libraries\Saas::current();
        if (! $c) {
            throw PageNotFoundException::forPageNotFound();
        }
        $p = $this->request->getPost();
        try {
            $n = WaCloud::connect((int) $c['id'], (string) ($p['wa_phone_id'] ?? ''), (string) ($p['wa_waba_id'] ?? ''), (string) ($p['wa_token'] ?? ''), (string) auth()->user()->email);
        } catch (\RuntimeException $e) {
            return redirect()->to(site_url('admin/settings') . '#whatsapp-cloud')->with('error', $e->getMessage());
        }

        return redirect()->to(site_url('admin/settings') . '#whatsapp-cloud')->with('message', 'WhatsApp connected: ' . $n['display_phone'] . ' (' . $n['verified_name'] . '). Messages to this number now come into Marketing → WhatsApp Inbox.');
    }

    public function disconnect()
    {
        $this->requirePermission('settings.manage');
        if ($n = WaCloud::current()) {
            WaCloud::disconnect($n);
        }

        return redirect()->to(site_url('admin/settings') . '#whatsapp-cloud')->with('message', 'WhatsApp number disconnected.');
    }

    private function contact($id): array
    {
        $c   = db_connect()->table('wa_contacts')->where('id', (int) $id)->get()->getRowArray();
        $num = $c && $c['channel'] !== 'whatsapp' ? DmInbox::route($c) : WaCloud::current();
        if (! $c || (! $num && $c['channel'] === 'whatsapp')) {
            throw PageNotFoundException::forPageNotFound();
        }

        return [$c, $num];
    }
}
