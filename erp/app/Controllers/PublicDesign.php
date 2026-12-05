<?php

namespace App\Controllers;

use App\Libraries\Features;
use App\Libraries\SolarYield;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * The 3D roof design link sent to the customer (no login): the house, the panels,
 * the sun moving over the day and the expected generation, view only.
 * The long random token is the only key; the link stops working after its date.
 */
class PublicDesign extends BaseController
{
    public function show(string $token)
    {
        $d = $this->find($token);
        helper('app');
        if ($this->expired($d)) {
            return $this->response->setStatusCode(410)->setBody(view('public/design_expired', ['d' => $d]));
        }
        $db = db_connect();
        if (! auth()->loggedIn()) { // staff checking the link do not count
            $db->table('roof_designs')->where('id', $d['id'])->update(['share_views' => (int) $d['share_views'] + 1, 'share_viewed_at' => date('Y-m-d H:i:s')]);
            if ($d['lead_id']) {
                \App\Libraries\HotLead::touch('design_opened', ($d['name'] ?: 'Customer') . ' opened the 3D design ' . $d['design_no'], (int) $d['lead_id'], null, (int) $d['id'],
                    'admin/designs/' . $d['id'], \App\Libraries\HotLead::owners((int) $d['lead_id'], null, [(int) ($d['created_by'] ?? 0)]), 360);
            }
        }
        $lead = $d['lead_id'] ? $db->table('leads')->select('id, name, phone, address, city, required_kw')->where('id', $d['lead_id'])->get()->getRowArray() : null;

        return view('admin/designs/editor', [
            'viewer'    => true,
            'token'     => $token,
            'design'    => $d,
            'photos'    => [],
            'mapsKey'   => '',
            'lead'      => $lead,
            'panels'    => [],
            'canEdit'   => false,
            'leads'     => [],
            'quotation' => null,
        ]);
    }

    /** Solar data for the design's place (same as inside the software). */
    public function yield(string $token)
    {
        $d = $this->find($token);
        if ($this->expired($d)) {
            throw PageNotFoundException::forPageNotFound();
        }
        $g = $this->request->getGet();

        return $this->response->setJSON(SolarYield::get($d['latitude'] !== null ? (float) $d['latitude'] : null, $d['longitude'] !== null ? (float) $d['longitude'] : null,
            (float) ($g['tilt'] ?? 10), (float) ($g['azimuth'] ?? 180)));
    }

    /** The top-view photo under the roof (only photos of this design). */
    public function photo(string $token, $id)
    {
        $d = $this->find($token);
        $ph = db_connect()->table('roof_design_photos')->where(['id' => (int) $id, 'design_id' => $d['id']])->get()->getRowArray();
        $path = $ph ? upload_path() . $ph['path'] : '';
        if ($this->expired($d) || ! $ph || ! is_file($path)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->setHeader('Content-Type', 'image/jpeg')->setHeader('Cache-Control', 'private, max-age=86400')->setBody(file_get_contents($path));
    }

    private function find(string $token): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $token) || ! Features::on('design')) {
            throw PageNotFoundException::forPageNotFound();
        }
        $d = db_connect()->table('roof_designs')->where(['share_token' => $token, 'deleted_at' => null])->get()->getRowArray();
        if (! $d) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $d;
    }

    private function expired(array $d): bool
    {
        return $d['share_expires_on'] && $d['share_expires_on'] < date('Y-m-d');
    }
}
