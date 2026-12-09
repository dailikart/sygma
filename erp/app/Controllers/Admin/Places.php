<?php

namespace App\Controllers\Admin;

use App\Libraries\FieldMap;

/** Saved places for check-ins that are not a customer: store, suppliers, EB office, bank. */
class Places extends AdminController
{
    public function index()
    {
        $this->requirePermission('map.view', 'map.all');

        return $this->render('map/places', ['rows' => db_connect()->table('field_places')->orderBy('active', 'DESC')->orderBy('name')->get()->getResultArray()]);
    }

    public function save()
    {
        $this->requirePermission('map.all');
        $p    = $this->request->getPost();
        $name = trim((string) ($p['name'] ?? ''));
        if ($name === '') {
            return $this->back('Type the name of the place.');
        }
        $row = ['name' => mb_substr($name, 0, 120), 'type' => isset(FieldMap::PLACE_TYPES[$p['type'] ?? '']) ? $p['type'] : 'other',
            'address' => mb_substr(trim((string) ($p['address'] ?? '')), 0, 255) ?: null, 'active' => empty($p['id']) || ! empty($p['active']) ? 1 : 0];
        foreach (['latitude' => 90, 'longitude' => 180] as $k => $max) {
            $v = trim((string) ($p[$k] ?? ''));
            $row[$k] = is_numeric($v) && abs((float) $v) <= $max ? round((float) $v, 6) : null;
        }
        $db = db_connect()->table('field_places');
        if (! empty($p['id'])) {
            $this->findOr404('field_places', $p['id']);
            $db->where('id', (int) $p['id'])->update($row);
        } else {
            $db->insert($row + ['created_at' => date('Y-m-d H:i:s')]);
        }

        return redirect()->to(site_url('admin/places'))->with('message', 'Place saved.');
    }

    public function delete($id)
    {
        $this->requirePermission('map.all');
        $r = $this->findOr404('field_places', $id);
        if (db_connect()->table('checkins')->where('kind', 'place')->where('ref_id', $r['id'])->countAllResults()) {
            db_connect()->table('field_places')->where('id', $r['id'])->update(['active' => 0]);

            return redirect()->to(site_url('admin/places'))->with('message', 'This place has check-ins, so it is hidden instead of deleted.');
        }
        db_connect()->table('field_places')->where('id', $r['id'])->delete();

        return redirect()->to(site_url('admin/places'))->with('message', 'Place deleted.');
    }
}
