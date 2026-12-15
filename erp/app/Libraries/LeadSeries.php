<?php

namespace App\Libraries;

/**
 * Lead message series (Leads → Lead messages): WhatsApp messages for new leads on day 0, 1, 3, 7…
 * Free: staff send each one from their own WhatsApp in one tap; nothing is sent by a paid API.
 * A lead gets the series while it is open (not confirmed / lost), has a phone, did not say STOP,
 * and was added after the series was switched on.
 */
class LeadSeries
{
    public static function since(): ?string
    {
        $s = (string) setting('Solar.leadSeriesSince');

        return $s !== '' ? $s : null;
    }

    /** @return list<array> messages in order (day, then id) */
    public static function steps(bool $activeOnly = true): array
    {
        $b = db_connect()->table('lead_messages');
        if ($activeOnly) {
            $b->where('is_active', 1);
        }

        return $b->orderBy('day_no')->orderBy('id')->get()->getResultArray();
    }

    /** The message with {name} {company} {phone} {kw} {bill} filled in for this lead. */
    public static function text(array $step, array $lead): string
    {
        $first = trim(explode(' ', trim((string) $lead['name']))[0] ?? '');

        return trim(strtr((string) $step['message'], [
            '{name}'    => $first !== '' ? $first : 'there',
            '{company}' => (string) setting('Solar.companyName'),
            '{phone}'   => (string) setting('Solar.companyPhone'),
            '{kw}'      => (float) $lead['required_kw'] > 0 ? rtrim(rtrim(number_format((float) $lead['required_kw'], 2), '0'), '.') . ' kW' : '',
            '{bill}'    => (float) $lead['monthly_bill'] > 0 ? '₹' . number_format((float) $lead['monthly_bill']) : '',
        ]));
    }

    public static function waLink(string $phone, string $text): string
    {
        return 'https://wa.me/' . WhatsApp::normalizePhone($phone) . '?text=' . rawurlencode($text);
    }

    public static function dayOf(array $lead): int
    {
        return (int) floor((strtotime(date('Y-m-d')) - strtotime(substr((string) $lead['created_at'], 0, 10))) / 86400);
    }

    public static function eligible(array $lead): bool
    {
        $since = self::since();

        return $since !== null && empty($lead['deleted_at']) && ! in_array($lead['status'], ['confirmed', 'lost'], true)
            && trim((string) $lead['phone']) !== '' && empty($lead['messages_stopped']) && (string) $lead['created_at'] >= $since;
    }

    /** lead_id => [message_id => log row] */
    private static function logs(array $leadIds): array
    {
        $out = [];
        if ($leadIds) {
            foreach (db_connect()->table('lead_message_log')->whereIn('lead_id', $leadIds)->get()->getResultArray() as $r) {
                $out[(int) $r['lead_id']][(int) $r['message_id']] = $r;
            }
        }

        return $out;
    }

    /**
     * Leads with a message to send today: the first message of the series that is due and not yet
     * sent or skipped. $userId limits to leads assigned to that person (0 = not assigned).
     *
     * @return list<array{lead:array, step:array, due:string, text:string}>
     */
    public static function due(?int $userId = null): array
    {
        $since = self::since();
        $steps = self::steps();
        if ($since === null || ! $steps) {
            return [];
        }
        $maxDay = (int) end($steps)['day_no'];
        $b = db_connect()->table('leads')->where('deleted_at', null)->whereNotIn('status', ['confirmed', 'lost'])
            ->where('messages_stopped', null)->where('phone !=', '')->where('phone IS NOT NULL')
            ->where('created_at >=', $since)->where('created_at >=', date('Y-m-d', strtotime('-' . ($maxDay + 30) . ' days')));
        if ($userId !== null) {
            $userId ? $b->where('assigned_to', $userId) : $b->where('assigned_to', null);
        }
        $leads = $b->orderBy('created_at')->get()->getResultArray();
        $logs  = self::logs(array_map('intval', array_column($leads, 'id')));
        $out   = [];
        foreach ($leads as $l) {
            $day = self::dayOf($l);
            foreach ($steps as $s) {
                if ((int) $s['day_no'] > $day) {
                    break;
                }
                if (! isset($logs[(int) $l['id']][(int) $s['id']])) {
                    $out[] = ['lead' => $l, 'step' => $s, 'due' => date('Y-m-d', strtotime(substr($l['created_at'], 0, 10) . ' +' . (int) $s['day_no'] . ' days')), 'text' => self::text($s, $l)];
                    break;
                }
            }
        }
        usort($out, static fn ($a, $b) => [$a['due'], $a['lead']['id']] <=> [$b['due'], $b['lead']['id']]);

        return $out;
    }

    /**
     * The series for one lead page: each message with its state (sent / skipped / due / later) and text.
     *
     * @return list<array{step:array, state:string, log:?array, due:string, text:string}>
     */
    public static function forLead(array $lead): array
    {
        $logs = self::logs([(int) $lead['id']])[(int) $lead['id']] ?? [];
        $day  = self::dayOf($lead);
        $out  = [];
        foreach (self::steps() as $s) {
            $log   = $logs[(int) $s['id']] ?? null;
            $out[] = ['step' => $s, 'log' => $log, 'text' => self::text($s, $lead),
                'due'   => date('Y-m-d', strtotime(substr($lead['created_at'], 0, 10) . ' +' . (int) $s['day_no'] . ' days')),
                'state' => $log ? $log['status'] : ((int) $s['day_no'] <= $day ? 'due' : 'later')];
        }

        return $out;
    }

    /** Record that a message was sent (or skipped) for a lead. Sending again updates the row. */
    public static function mark(int $leadId, int $stepId, string $status, ?int $userId): void
    {
        $db  = db_connect();
        $row = ['status' => $status === 'skipped' ? 'skipped' : 'sent', 'user_id' => $userId, 'created_at' => date('Y-m-d H:i:s')];
        $w   = ['lead_id' => $leadId, 'message_id' => $stepId];
        $db->table('lead_message_log')->where($w)->countAllResults() ? $db->table('lead_message_log')->where($w)->update($row) : $db->table('lead_message_log')->insert($w + $row);
    }

    /** The lead replied STOP (or staff stopped it): no more series messages. */
    public static function stop(int $leadId, bool $stop = true): void
    {
        db_connect()->table('leads')->where('id', $leadId)->update(['messages_stopped' => $stop ? date('Y-m-d H:i:s') : null]);
    }
}
