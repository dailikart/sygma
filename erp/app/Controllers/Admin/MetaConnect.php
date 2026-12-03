<?php

namespace App\Controllers\Admin;

use App\Libraries\MetaConnect as M;
use App\Libraries\Saas;
use CodeIgniter\Exceptions\PageNotFoundException;

/** Company side: Settings → Facebook / Instagram Lead Ads → Connect Facebook / Disconnect. */
class MetaConnect extends AdminController
{
    public function connect()
    {
        $this->requirePermission('settings.manage');
        $c = Saas::current();
        if (! $c || ! M::ready()) {
            throw PageNotFoundException::forPageNotFound();
        }
        $back = site_url('admin/settings');

        return redirect()->to(M::loginUrl(M::state((int) $c['id'], (string) auth()->user()->email, $back)));
    }

    public function disconnect($id)
    {
        $this->requirePermission('settings.manage');
        $c   = Saas::current();
        $row = $c ? Saas::db()->table(M::T_PAGES)->where(['id' => (int) $id, 'company_id' => (int) $c['id']])->get()->getRowArray() : null;
        if (! $row) {
            throw PageNotFoundException::forPageNotFound();
        }
        M::disconnect($row);

        return redirect()->to(site_url('admin/settings') . '#meta-google')->with('message', 'Facebook Page "' . $row['page_name'] . '" disconnected. Its new leads no longer come into Sygma.');
    }
}
