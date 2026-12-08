<?php

namespace App\Controllers;

use App\Libraries\Features;
use App\Libraries\LeadInbox;
use App\Libraries\OwnerBilling as B;
use App\Libraries\OwnerLeads as L;
use App\Libraries\Saas;

/**
 * Free trial: a public sign-up page on the owner address (owner/trial).
 *
 * Two ways, chosen in Owner panel → Free trial:
 *  - instant:  the company is created at once (status trial, ends after N days) and the person
 *              signs in straight away. Needs a wildcard subdomain (*.yourdomain.com) with SSL,
 *              so every new <code>.yourdomain.com reaches the ERP without adding it in hPanel.
 *  - approve:  the request becomes a lead ("Free trial signup"); you create the company from
 *              the lead (status, plan, users and end date are filled in) and email the login.
 * Every sign-up is also a lead, so you can follow up during the trial.
 */
class OwnerTrial extends Owner
{
    public const DEFAULTS = ['trialMode' => 'approve', 'trialDays' => '14', 'trialPlan' => 'pro', 'trialUsers' => '5', 'trialThanks' => self::THANKS];

    /** Thank-you message after a sign-up that waits for approval ({company}, {name} are filled in). */
    public const THANKS = "Hi {company}, thank you for your interest in Sygma Solar Suite.\n\n"
        . "Our website: https://sygmasolarsuite.com\n"
        . "Demo: https://demo.sygmasolarsuite.com/login\n"
        . "Username: demo@sygmasolarsuite.com\n"
        . "Password: yourteam\n\n"
        . "Kindly log in to this demo version to explore more about it.";

    /** The thank-you message for one person. */
    public static function thanks(string $company, string $name = ''): string
    {
        $t = trim((string) self::opt('trialThanks')) ?: self::THANKS;

        return strtr($t, ['{company}' => $company !== '' ? $company : ($name !== '' ? $name : 'there'), '{name}' => $name !== '' ? $name : 'there']);
    }

    /** Max sign-ups from one IP address in 24 hours. */
    private const PER_IP = 3;

    public static function opt(string $k): string
    {
        return L::get($k, self::DEFAULTS[$k]);
    }

    /** off | approve | instant (instant falls back to approve without a base domain). */
    public static function mode(): string
    {
        $m = self::opt('trialMode');
        if ($m === 'instant' && (string) env('saas.baseDomain', '') === '') {
            return 'approve';
        }

        return in_array($m, ['off', 'approve', 'instant'], true) ? $m : 'approve';
    }

    public static function plan(): array
    {
        $plans = Features::config()->plans;
        $key   = isset($plans[self::opt('trialPlan')]) ? self::opt('trialPlan') : 'pro';

        return ['key' => $key] + $plans[$key];
    }

    public static function days(): int
    {
        return max(1, min(60, (int) self::opt('trialDays')));
    }

    public static function users(): ?int
    {
        return (int) self::opt('trialUsers') > 0 ? (int) self::opt('trialUsers') : null;
    }

    public function signup()
    {
        $this->ready();
        $mode = self::mode();
        $data = ['mode' => $mode, 'days' => self::days(), 'plan' => self::plan(), 'users' => self::users(), 'biz' => B::biz(),
            'base' => (string) env('saas.baseDomain', ''), 'error' => null, 'done' => null];
        if ($mode === 'off' || $this->request->getMethod() !== 'POST') {
            return view('owner/trial/signup', $data);
        }

        $p = $this->request->getPost();
        if (trim((string) ($p['website'] ?? '')) !== '') { // spam trap
            return view('owner/trial/signup', ['done' => ['kind' => 'approve', 'thanks' => self::thanks('')]] + $data);
        }
        $f = [
            'name'         => mb_substr(trim((string) ($p['name'] ?? '')), 0, 100),
            'company_name' => mb_substr(trim((string) ($p['company'] ?? '')), 0, 120),
            'phone'        => LeadInbox::phone((string) ($p['phone'] ?? '')),
            'email'        => strtolower(trim((string) ($p['email'] ?? ''))),
            'city'         => mb_substr(trim((string) ($p['city'] ?? '')), 0, 80),
            'state'        => mb_substr(trim((string) ($p['state'] ?? '')), 0, 60),
        ];
        $code = strtolower(trim((string) ($p['code'] ?? '')));
        $pass = (string) ($p['password'] ?? '');

        $error = match (true) {
            $f['name'] === '' || $f['company_name'] === '' => 'Please enter your name and your company name.',
            ! preg_match('/^[6-9]\d{9}$/', $f['phone'])     => 'Please enter a valid 10-digit mobile number.',
            ! filter_var($f['email'], FILTER_VALIDATE_EMAIL) => 'Please enter a valid email address.',
            empty($p['agree'])                              => 'Please accept the terms to continue.',
            $mode === 'instant' && strlen($pass) < 8        => 'Choose a password of at least 8 characters.',
            $mode === 'instant' && ! Saas::validCode($code) => 'Your address: 2–12 lower-case letters or digits, starting with a letter.',
            default => null,
        };
        $ip = $this->request->getIPAddress();
        if (! $error && Saas::db()->table(Saas::T_LOG)->where(['action' => 'trial_signup', 'ip' => $ip])->where('created_at >', date('Y-m-d H:i:s', time() - 86400))->countAllResults() >= self::PER_IP) {
            $error = 'Too many sign-ups from this connection today. Please call or WhatsApp us and we will set it up for you.';
        }
        if (! $error && Saas::db()->table(Saas::T_COMPANIES)->groupStart()->where('email', $f['email'])->orWhere('phone', $f['phone'])->groupEnd()->countAllResults()) {
            $error = 'You already have a Sygma Solar Suite account with this email or mobile. Please call or WhatsApp us to extend or upgrade it.';
        }
        if (! $error && $mode === 'instant' && (Saas::findByCode($code) || Saas::findByHost($code . '.' . $data['base']))) {
            $error = "The address {$code}.{$data['base']} is taken. Please choose another one.";
        }
        if ($error) {
            return view('owner/trial/signup', ['error' => $error] + $data);
        }

        $plan  = self::plan();
        $until = date('Y-m-d', strtotime('+' . self::days() . ' days'));
        $note  = 'Free trial sign-up' . ($code !== '' ? " – address wanted: {$code}" : '') . ($f['city'] !== '' ? " – {$f['city']}" : '');
        [, $leadId] = L::add('trial', null, $f + ['interest' => 'Free trial (' . $plan['title'] . ')', 'note' => $note]);

        if ($mode === 'approve') {
            Saas::log('trial_signup', null, "Request: {$f['company_name']} ({$f['email']}) – lead #{$leadId}");

            return $this->thanked($f, $data, (int) $leadId);
        }

        @set_time_limit(300);
        try {
            $c = Saas::createCompany([
                'code' => $code, 'domain' => $code . '.' . $data['base'], 'name' => $f['company_name'], 'status' => 'trial',
                'plan' => $plan['title'], 'max_users' => self::users() ?? '', 'expires_on' => $until,
                'contact_name' => $f['name'], 'phone' => $f['phone'], 'email' => $f['email'], 'state' => $f['state'],
                'notes' => 'Free trial (self sign-up), lead #' . $leadId, 'admin_email' => $f['email'], 'admin_password' => $pass,
                'off' => Features::withDependants($plan['off']),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Trial sign-up: ' . $e->getMessage());
            L::note($leadId, 'trial', 'Instant trial could not be created: ' . $e->getMessage() . ' – please create it by hand.');
            Saas::log('trial_signup', null, "Failed: {$f['company_name']} – " . $e->getMessage());

            return $this->thanked($f, $data, (int) $leadId);
        }
        Saas::db()->table(L::T_LEADS)->where('id', $leadId)->update(['company_id' => $c['id'], 'stage' => 'demo_given',
            'next_followup' => date('Y-m-d', strtotime('+2 days')), 'updated_at' => date('Y-m-d H:i:s')]);
        L::note($leadId, 'trial', "Free trial started: https://{$c['domain']}/ until " . date('d M Y', strtotime($until)) . ' (' . $plan['title'] . ').');
        Saas::log('trial_signup', (int) $c['id'], "Trial: {$c['name']} ({$code}) until {$until}");

        [$subj, $body] = B::welcomeText($c, $f['email'], null);
        $body = str_replace("Your company's account is ready.", "Your free trial is ready. It runs until " . date('d M Y', strtotime($until)) . ' with every ' . $plan['title'] . ' feature.', $body);
        B::mail($f['email'], 'Your Sygma Solar Suite free trial – ' . $c['name'], $body);

        return view('owner/trial/signup', ['done' => ['kind' => 'instant', 'url' => 'https://' . $c['domain'] . '/login', 'email' => $f['email'], 'until' => $until]] + $data);
    }

    /** "Thank you" page for a sign-up that waits for approval; the same message goes to their email. */
    private function thanked(array $f, array $data, int $leadId): string
    {
        $msg  = self::thanks($f['company_name'], $f['name']);
        $sent = B::mail($f['email'], 'Thank you for your interest in Sygma Solar Suite', $msg);
        L::note($leadId, 'email', "Thank-you message shown on the sign-up page" . ($sent['ok'] ? " and emailed to {$f['email']}" : ' (email not sent: ' . ($sent['error'] ?? 'mail error') . ')') . ":\n\n" . $msg);

        return view('owner/trial/signup', ['done' => ['kind' => 'approve', 'thanks' => $msg]] + $data);
    }

    public function settings()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        if ($this->request->getMethod() === 'POST') {
            $p = $this->request->getPost();
            L::set('trialMode', in_array($p['trialMode'] ?? '', ['off', 'approve', 'instant'], true) ? $p['trialMode'] : 'approve');
            L::set('trialDays', (string) max(1, min(60, (int) ($p['trialDays'] ?? 14))));
            L::set('trialPlan', isset(Features::config()->plans[$p['trialPlan'] ?? '']) ? $p['trialPlan'] : 'pro');
            L::set('trialUsers', (string) max(0, (int) ($p['trialUsers'] ?? 0)));
            L::set('trialThanks', mb_substr(str_replace("\r\n", "\n", trim((string) ($p['trialThanks'] ?? ''))), 0, 3000) ?: self::THANKS);
            Saas::log('trial_settings', null, 'mode ' . L::get('trialMode') . ', ' . L::get('trialDays') . ' days, ' . L::get('trialPlan') . ', users ' . (L::get('trialUsers') ?: 'no limit'), (int) $this->me['id']);

            return redirect()->to(site_url('owner/trial/settings'))->with('message', 'Saved.');
        }
        $trials = Saas::db()->table(Saas::T_COMPANIES)->where('status', 'trial')->orderBy('id', 'DESC')->get()->getResultArray();

        return $this->page('owner/trial/settings', ['title' => 'Free trial', 'mode' => self::opt('trialMode'), 'days' => self::days(), 'planKey' => self::plan()['key'],
            'users' => self::users(), 'thanks' => (string) self::opt('trialThanks'), 'plans' => Features::config()->plans, 'link' => site_url('owner/trial'), 'base' => (string) env('saas.baseDomain', ''), 'trials' => $trials]);
    }
}
