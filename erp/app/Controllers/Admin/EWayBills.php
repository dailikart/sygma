<?php

namespace App\Controllers\Admin;

use App\Libraries\EWayBill;

/**
 * E-way bill on the invoice page: transport details (Part B), the bulk-upload JSON for
 * ewaybillgst.gov.in, and the e-way bill no. the portal gives back (prints on the invoice).
 */
class EWayBills extends AdminController
{
    public function saveTransport($id)
    {
        $this->requirePermission('invoices.manage');
        $inv = $this->findOr404('invoices', $id);
        if (! EWayBill::ready($inv)) {
            return redirect()->to('admin/maintenance')->with('error', 'E-way bill needs a database update: click Run database updates.');
        }
        $p    = $this->request->getPost();
        $mode = (string) ($p['ewb_mode'] ?? '');
        $km   = trim((string) ($p['ewb_distance'] ?? ''));
        $date = trim((string) ($p['ewb_doc_date'] ?? ''));
        $row  = [
            'ewb_mode'             => isset(EWayBill::MODES[$mode]) ? $mode : null,
            'ewb_vehicle_no'       => EWayBill::vehicle($p['ewb_vehicle_no'] ?? '') ?: null,
            'ewb_vehicle_type'     => ($p['ewb_vehicle_type'] ?? '') === 'O' ? 'O' : 'R',
            'ewb_distance'         => $km === '' ? 0 : max(0, (int) $km),
            'ewb_transporter_id'   => strtoupper(trim((string) ($p['ewb_transporter_id'] ?? ''))) ?: null,
            'ewb_transporter_name' => trim((string) ($p['ewb_transporter_name'] ?? '')) ?: null,
            'ewb_doc_no'           => trim((string) ($p['ewb_doc_no'] ?? '')) ?: null,
            'ewb_doc_date'         => $date !== '' && strtotime($date) ? date('Y-m-d', strtotime($date)) : null,
            'ewb_ship_site'        => empty($p['ewb_ship_site']) ? 0 : 1,
        ];
        db_connect()->table('invoices')->where('id', $inv['id'])->update($row);
        $errors = EWayBill::transportErrors($row + $inv);
        \App\Libraries\Workflow::log('invoice', (int) $inv['id'], 'ewb_transport', 'E-way bill transport details saved' . ($row['ewb_vehicle_no'] ? ' (vehicle ' . $row['ewb_vehicle_no'] . ')' : ''));

        return redirect()->back()->with($errors ? 'error' : 'message', $errors ? 'Saved, but check: ' . implode(' ', $errors) : 'Transport details saved.');
    }

    /** Bulk-upload JSON for ewaybillgst.gov.in (e-Waybill → Generate Bulk). */
    public function download($id)
    {
        $this->requirePermission('invoices.view');
        $inv = $this->findOr404('invoices', $id);
        [$bill, $errors] = EWayBill::build((int) $inv['id']);
        if (! $bill) {
            return $this->back('E-way bill file not made. Fix these first: ' . implode(' ', $errors));
        }
        \App\Libraries\Workflow::log('invoice', (int) $inv['id'], 'ewb_exported', 'E-way bill JSON downloaded');

        return $this->response->setHeader('Content-Type', 'application/json')
            ->setHeader('Content-Disposition', 'attachment; filename="ewaybill-' . str_replace('/', '-', $bill['docNo']) . '.json"')
            ->setBody(EWayBill::encode([$bill]));
    }

    /** Save (or remove) the e-way bill no. from the portal. */
    public function saveNo($id)
    {
        $this->requirePermission('invoices.manage');
        $inv = $this->findOr404('invoices', $id);
        if (! EWayBill::ready($inv)) {
            return redirect()->to('admin/maintenance')->with('error', 'E-way bill needs a database update: click Run database updates.');
        }
        $p = $this->request->getPost();
        if (! empty($p['clear'])) {
            db_connect()->table('invoices')->where('id', $inv['id'])->update(['ewb_no' => null, 'ewb_date' => null, 'ewb_valid_upto' => null]);
            \App\Libraries\Workflow::log('invoice', (int) $inv['id'], 'ewb_removed', 'E-way bill no. removed');

            return redirect()->back()->with('message', 'E-way bill no. removed from the invoice.');
        }
        $no = preg_replace('/\D/', '', (string) ($p['ewb_no'] ?? ''));
        if (strlen($no) !== 12) {
            return $this->back('The e-way bill no. has 12 digits. Copy it from the portal.');
        }
        $dt = trim((string) ($p['ewb_date'] ?? ''));
        $vu = trim((string) ($p['ewb_valid_upto'] ?? ''));
        db_connect()->table('invoices')->where('id', $inv['id'])->update([
            'ewb_no' => $no, 'ewb_date' => $dt && strtotime($dt) ? date('Y-m-d H:i:s', strtotime($dt)) : null, 'ewb_valid_upto' => $vu && strtotime($vu) ? date('Y-m-d H:i:s', strtotime($vu)) : null,
        ]);
        \App\Libraries\Workflow::log('invoice', (int) $inv['id'], 'ewb_saved', 'E-way bill no. ' . $no . ' saved');

        return redirect()->back()->with('message', 'E-way bill no. saved. It now prints on the invoice.');
    }
}
