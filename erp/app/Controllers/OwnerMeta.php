<?php

namespace App\Controllers;

use App\Libraries\MetaConnect as M;
use App\Libraries\Saas;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Facebook login comes back here (owner address, one redirect URI for all companies):
 * read the Pages, let the user pick, subscribe them, return to the company's (or owner's) settings.
 */
class OwnerMeta extends Owner
{
    /** Owner's own Page (owner Leads). */
    public function connect()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        if (! M::ready()) {
            return redirect()->to(site_url('owner/leads/settings'))->with('error', 'Enter the App ID and App secret first.');
        }

        return redirect()->to(M::loginUrl(M::state(0, (string) $this->me['email'], site_url('owner/leads/settings'))));
    }

    public function disconnect($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $row = Saas::db()->table(M::T_PAGES)->where('id', (int) $id)->get()->getRowArray();
        if (! $row) {
            throw PageNotFoundException::forPageNotFound();
        }
        M::disconnect($row);

        return redirect()->to(site_url('owner/leads/settings'))->with('message', 'Disconnected ' . $row['page_name'] . '.');
    }

    public function callback()
    {
        $this->hook();
        $g     = $this->request->getGet();
        $state = M::readState((string) ($g['state'] ?? ''));
        if (! $state) {
            return $this->box('This link has expired or is not valid. Go back to Sygma and click Connect Facebook again.');
        }
        if (! empty($g['error']) || empty($g['code'])) {
            return redirect()->to($this->back($state, 'meta_error', 'Facebook login was cancelled.'));
        }
        try {
            $pages = M::pagesFromCode((string) $g['code']);
        } catch (\Throwable $e) {
            return redirect()->to($this->back($state, 'meta_error', $e->getMessage()));
        }
        if (! $pages) {
            return $this->box('No Facebook Page was shared. Click Connect Facebook again and, on "Choose the Pages", tick the Page your lead ads run from. You must be an admin of the Page.', $state['r']);
        }
        $key = 'metaPick_' . sha1((string) $g['state']);
        cache()->save($key, array_map(static fn ($p) => ['id' => (string) $p['id'], 'name' => (string) $p['name'], 'token' => (string) $p['access_token']], $pages), 1200);
        $company = $state['c'] ? Saas::find((int) $state['c']) : null;

        return view('owner/meta_pick', ['pages' => $pages, 'state' => (string) $g['state'], 'company' => $company, 'return' => $state['r']]);
    }

    public function choose()
    {
        $this->hook();
        $raw   = (string) $this->request->getPost('state');
        $state = M::readState($raw);
        $pages = cache()->get('metaPick_' . sha1($raw));
        if (! $state || ! is_array($pages)) {
            return $this->box('This page has expired. Go back to Sygma and click Connect Facebook again.');
        }
        $pick = array_map('strval', (array) $this->request->getPost('pages'));
        $done = $errors = [];
        foreach ($pages as $p) {
            if (! in_array($p['id'], $pick, true)) {
                continue;
            }
            try {
                M::connect(['id' => $p['id'], 'name' => $p['name'], 'access_token' => $p['token']], $state['c'] ? (int) $state['c'] : null, (string) $state['w']);
                $done[] = $p['name'];
                if (! $state['c']) {
                    $this->dropOldToken((string) $p['id']);
                }
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        cache()->delete('metaPick_' . sha1($raw));
        if (! $done) {
            return redirect()->to($this->back($state, 'meta_error', $errors ? implode(' ', $errors) : 'No Page was selected.'));
        }

        return redirect()->to($this->back($state, 'meta_connected', implode(', ', $done) . ($errors ? ' (not connected: ' . implode(' ', $errors) . ')' : '')));
    }

    /**
     * Your own Page connected by Facebook login keeps a token that does not expire: the Page access
     * token typed in earlier (for the same Page, or one that no longer works) is then not needed.
     */
    private function dropOldToken(string $pageId): void
    {
        $old = \App\Libraries\OwnerLeads::get('metaPageToken');
        if ($old === '') {
            return;
        }
        $me = M::call('GET', 'me', ['fields' => 'id', 'access_token' => $old]);
        if (empty($me['id']) || (string) $me['id'] === $pageId) {
            \App\Libraries\OwnerLeads::set('metaPageToken', '');
        }
    }

    private function back(array $state, string $k, string $msg): string
    {
        $r = (string) $state['r'];

        return $r . (str_contains($r, '?') ? '&' : '?') . $k . '=' . rawurlencode(mb_substr($msg, 0, 300)) . '#meta-google';
    }

    private function box(string $msg, ?string $return = null)
    {
        return $this->response->setStatusCode(400)->setBody(view('owner/meta_pick', ['pages' => [], 'error' => $msg, 'return' => $return, 'state' => '', 'company' => null]));
    }

    private function hook(): void
    {
        if (! Saas::enabled() || ! Saas::isOwnerRequest()) {
            throw PageNotFoundException::forPageNotFound();
        }
        Saas::install();
    }
}
