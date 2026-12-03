<?php

namespace App\Controllers\Admin;

class Notifications extends AdminController
{
    public function index()
    {
        $rows = db_connect()->table('notifications')->where('user_id', auth()->id())
            ->orderBy('id', 'DESC')->limit(100)->get()->getResultArray();

        return $this->render('notifications', ['rows' => $rows]);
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
