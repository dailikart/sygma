<?php

namespace App\Controllers\Admin;

use App\Libraries\LeadSeries;
use App\Libraries\UploadLimits;
use App\Libraries\Workflow;

/**
 * Lead message series: set up the messages (day, text, picture), switch the series on, and send
 * today's messages from the staff's own WhatsApp in one tap. Free – no paid WhatsApp API.
 */
class LeadMessages extends AdminController
{
    private const IMG_EXT = ['jpg', 'jpeg', 'png', 'webp'];

    /** Messages to send today: own leads, or everyone's for the sales head (person filter). */
    public function index()
    {
        $this->requirePermission('leads.view');
        $manage = can('leads.manage');
        $who    = (string) ($this->request->getGet('who') ?? ($manage ? 'all' : 'me'));
        $user   = match (true) {
            ! $manage, $who === 'me' => (int) auth()->id(),
            $who === 'none'          => 0,
            (int) $who > 0           => (int) $who,
            default                  => null,
        };

        return $this->render('leads/messages', [
            'rows'   => LeadSeries::due($user),
            'on'     => LeadSeries::since() !== null,
            'steps'  => LeadSeries::steps(),
            'who'    => $manage ? $who : 'me',
            'manage' => $manage,
            'staff'  => staff_can('leads.view'),
        ]);
    }

    /** Set-up page: the messages in the series, on / off. */
    public function setup()
    {
        $this->requirePermission('leads.manage');
        $edit = ($id = (int) $this->request->getGet('edit')) ? $this->findOr404('lead_messages', $id) : null;

        return $this->render('leads/message_setup', [
            'steps' => LeadSeries::steps(false), 'edit' => $edit, 'since' => LeadSeries::since(),
            'sample' => ['name' => 'Karthik Raja', 'required_kw' => 3, 'monthly_bill' => 2500],
        ]);
    }

    public function toggle()
    {
        $this->requirePermission('leads.manage');
        $on = (bool) $this->request->getPost('on');
        setting()->set('Solar.leadSeriesSince', $on ? (LeadSeries::since() ?? date('Y-m-d H:i:s')) : '');
        Workflow::log('settings', 0, 'lead_series', 'Lead message series switched ' . ($on ? 'on' : 'off'));

        return redirect()->to('admin/leads/messages/setup')->with('message', $on
            ? 'Lead message series is on. Leads added from now on get these messages; they show in "Lead messages to send".'
            : 'Lead message series is off.');
    }

    public function save($id = null)
    {
        $this->requirePermission('leads.manage');
        $db  = db_connect();
        $row = $id ? $this->findOr404('lead_messages', $id) : null;
        $p   = $this->request->getPost();
        $title = trim((string) ($p['title'] ?? ''));
        $msg   = trim((string) ($p['message'] ?? ''));
        if ($title === '' || $msg === '') {
            return $this->back('Give the message a title and the text.');
        }
        $day = (int) ($p['day_no'] ?? 0);
        if ($day < 0 || $day > 365) {
            return $this->back('Day must be between 0 and 365.');
        }
        $data = ['day_no' => $day, 'title' => mb_substr($title, 0, 100), 'message' => $msg, 'is_active' => empty($p['is_active']) ? 0 : 1, 'updated_at' => date('Y-m-d H:i:s')];

        $file = $this->request->getFile('image');
        if ($file && $file->getError() !== UPLOAD_ERR_NO_FILE) {
            if ($error = UploadLimits::error($file, 'Picture')) {
                return $this->back($error);
            }
            $ext = UploadLimits::extension($file);
            if (! in_array($ext, self::IMG_EXT, true)) {
                return $this->back('The picture must be a JPG, PNG or WEBP image.');
            }
            if ($file->getSizeByUnit('mb') > 5) {
                return $this->back('The picture is larger than 5 MB.');
            }
            $name = 'msg-' . time() . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
            $file->move(upload_path() . 'lead-messages', $name);
            $this->dropImage($row);
            $data['image_path'] = 'lead-messages/' . $name;
        } elseif ($row && ! empty($p['remove_image'])) {
            $this->dropImage($row);
            $data['image_path'] = null;
        }

        if ($row) {
            $db->table('lead_messages')->where('id', $row['id'])->update($data);
        } else {
            $db->table('lead_messages')->insert($data + ['created_by' => auth()->id(), 'created_at' => date('Y-m-d H:i:s')]);
        }

        return redirect()->to('admin/leads/messages/setup')->with('message', 'Message "' . $data['title'] . '" saved.');
    }

    public function delete($id)
    {
        $this->requirePermission('leads.manage');
        $row = $this->findOr404('lead_messages', $id);
        $this->dropImage($row);
        $db = db_connect();
        $db->table('lead_message_log')->where('message_id', $row['id'])->delete();
        $db->table('lead_messages')->where('id', $row['id'])->delete();

        return redirect()->to('admin/leads/messages/setup')->with('message', 'Message "' . $row['title'] . '" deleted.');
    }

    /** The message picture (for the preview and for sharing it to WhatsApp with the text). */
    public function image($id)
    {
        $this->requirePermission('leads.view');
        $row  = $this->findOr404('lead_messages', $id);
        $path = $row['image_path'] ? upload_path($row['image_path']) : '';
        if ($path === '' || ! is_file($path)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->response->setHeader('Content-Type', mime_content_type($path) ?: 'image/jpeg')
            ->setHeader('Cache-Control', 'private, max-age=86400')
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($path) . '"')
            ->setBody((string) file_get_contents($path));
    }

    /** Sent / skipped for a lead (the button opened WhatsApp). JSON for taps, redirect otherwise. */
    public function mark()
    {
        $this->requirePermission('leads.view');
        $lead = $this->findOr404('leads', $this->request->getPost('lead_id'));
        $step = $this->findOr404('lead_messages', $this->request->getPost('message_id'));
        if (! can('leads.manage') && (int) $lead['assigned_to'] !== (int) auth()->id()) {
            throw new \App\Exceptions\ForbiddenException();
        }
        $status = $this->request->getPost('status') === 'skipped' ? 'skipped' : 'sent';
        LeadSeries::mark((int) $lead['id'], (int) $step['id'], $status, (int) auth()->id());
        $msg = ($status === 'sent' ? 'Sent' : 'Skipped') . ': "' . $step['title'] . '" to ' . $lead['name'] . '.';
        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['ok' => true, 'message' => $msg]);
        }

        return redirect()->back()->with('message', $msg);
    }

    /** Stop (lead said STOP) or restart the series for one lead. */
    public function stop($leadId)
    {
        $this->requirePermission('leads.view');
        $lead = $this->findOr404('leads', $leadId);
        if (! can('leads.manage') && (int) $lead['assigned_to'] !== (int) auth()->id()) {
            throw new \App\Exceptions\ForbiddenException();
        }
        $stop = ! $this->request->getPost('restart');
        LeadSeries::stop((int) $lead['id'], $stop);

        return redirect()->back()->with('message', $stop ? 'No more series messages to ' . $lead['name'] . '.' : 'Series messages to ' . $lead['name'] . ' restarted.');
    }

    private function dropImage(?array $row): void
    {
        if ($row && $row['image_path'] && is_file(upload_path($row['image_path']))) {
            @unlink(upload_path($row['image_path']));
        }
    }
}
