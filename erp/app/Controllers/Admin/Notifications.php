<?php

namespace App\Controllers\Admin;

class Notifications extends AdminController
{
    public function index()
    {
        $rows = db_connect()->table('notifications')->where('user_id', auth()->id())
            ->orderBy('id', 'DESC')->limit(100)->get()->getResultArray();

        $devices = db_connect()->tableExists('push_subscriptions')
            ? db_connect()->table('push_subscriptions')->where('user_id', auth()->id())->countAllResults() : 0;

        return $this->render('notifications', ['rows' => $rows, 'devices' => $devices]);
    }

    /** Live pop-up: notifications newer than ?after=<id>. */
    public function poll()
    {
        $db    = db_connect();
        $after = (int) $this->request->getGet('after');
        $max   = (int) ($db->table('notifications')->selectMax('id', 'm')->where('user_id', auth()->id())->get()->getRow()->m ?? 0);
        $new   = $after > 0 ? $db->table('notifications')->select('id, title, message')->where('user_id', auth()->id())->where('id >', $after)->where('read_at', null)->orderBy('id')->limit(5)->get()->getResultArray() : [];
        foreach ($new as &$n) {
            $n['url'] = site_url('admin/notifications/' . $n['id']);
        }

        return $this->response->setJSON(['latest' => $max, 'new' => $new]);
    }

    /** Saves this phone / browser for push notifications (sent by the page after the user allows them). */
    public function pushSubscribe()
    {
        $in   = $this->request->getJSON(true) ?? [];
        $end  = (string) ($in['endpoint'] ?? '');
        $keys = $in['keys'] ?? [];
        if (! preg_match('#^https://[^\s]+$#', $end) || strlen($end) > 2000 || empty($keys['p256dh']) || empty($keys['auth'])) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false]);
        }
        $db  = db_connect();
        $md5 = md5($end);
        $row = ['user_id' => auth()->id(), 'endpoint' => $end, 'endpoint_md5' => $md5,
            'p256dh' => substr((string) $keys['p256dh'], 0, 200), 'auth' => substr((string) $keys['auth'], 0, 100),
            'device' => mb_substr((string) ($in['device'] ?? ''), 0, 120), 'fail_count' => 0];
        if ($db->table('push_subscriptions')->where('endpoint_md5', $md5)->countAllResults()) {
            $db->table('push_subscriptions')->where('endpoint_md5', $md5)->update($row);
        } else {
            $db->table('push_subscriptions')->insert($row + ['created_at' => date('Y-m-d H:i:s')]);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    /** Turns notifications off for this phone / browser. */
    public function pushUnsubscribe()
    {
        $end = (string) (($this->request->getJSON(true) ?? [])['endpoint'] ?? '');
        db_connect()->table('push_subscriptions')->where(['endpoint_md5' => md5($end), 'user_id' => auth()->id()])->delete();

        return $this->response->setJSON(['ok' => true]);
    }

    /** "Send a test" button: a notification to all of this user's phones. */
    public function pushTest()
    {
        \App\Libraries\Notifier::users([(int) auth()->id()], 'Test notification', 'Phone notifications are working.', 'admin/notifications');

        return $this->response->setJSON(['ok' => true, 'devices' => db_connect()->table('push_subscriptions')->where('user_id', auth()->id())->countAllResults()]);
    }

    public function open($id)
    {
        $db  = db_connect();
        $row = $db->table('notifications')->where(['id' => (int) $id, 'user_id' => auth()->id()])->get()->getRowArray();
        if (! $row) {
            return redirect()->to('admin/notifications');
        }
        $db->table('notifications')->where('id', $row['id'])->update(['read_at' => date('Y-m-d H:i:s')]);

        return redirect()->to($row['link'] ? site_url($row['link']) : 'admin/notifications');
    }

    public function readAll()
    {
        db_connect()->table('notifications')->where(['user_id' => auth()->id(), 'read_at' => null])
            ->update(['read_at' => date('Y-m-d H:i:s')]);

        return redirect()->back();
    }
}
