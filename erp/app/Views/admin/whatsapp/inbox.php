<?= $this->extend('admin/layout') ?>
<?= $this->section('title') ?>Inbox<?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php $chIcon = static fn (string $c): string => ['messenger' => '<i class="bi bi-messenger" style="color:#0866ff" title="Messenger"></i>', 'instagram' => '<i class="bi bi-instagram" style="color:#d62976" title="Instagram"></i>'][$c] ?? '<i class="bi bi-whatsapp text-success" title="WhatsApp"></i>';
      $who = static fn (array $c): string => $c['lead_name'] ?: ($c['name'] ?: (($c['channel'] ?? 'whatsapp') === 'whatsapp' ? '+' . $c['wa_id'] : ucfirst($c['channel']) . ' user')); ?>
<style>
.wa-list { max-height: 72vh; overflow-y: auto; } .wa-thread { height: 60vh; overflow-y: auto; background: #efeae2; }
.wa-text { white-space: pre-wrap; }
.wa-b { max-width: 78%; padding: 8px 11px; border-radius: 10px; margin: 4px 0; word-wrap: break-word; font-size: .92rem; }
.wa-in { background: #fff; align-self: flex-start; } .wa-out { background: #d9fdd3; align-self: flex-end; } .wa-bot { background: #e7f0ff; align-self: flex-end; }
.wa-meta { font-size: .72rem; color: #667781; }
</style>
<?php if (! $number): ?>
<div class="alert alert-warning">No WhatsApp number is connected yet. An administrator connects the company's number in <a href="<?= site_url('admin/settings') ?>#whatsapp-cloud">Settings → WhatsApp Cloud API (Meta)</a>.</div>
<?php else: ?>
<div class="small text-muted mb-2"><i class="bi bi-whatsapp text-success"></i> <?= esc($number['verified_name']) ?> · <?= esc($number['display_phone']) ?> — new messages appear here by themselves. Facebook Page and Instagram chats come here too once the Page is connected.</div>
<?php endif ?>
<div class="row g-3">
<div class="col-lg-4">
    <div class="btn-group btn-group-sm mb-2 w-100" role="group">
        <?php foreach (['' => 'All', 'whatsapp' => 'WhatsApp', 'messenger' => 'Messenger', 'instagram' => 'Instagram'] as $k => $t): ?>
        <a class="btn btn-outline-secondary <?= $ch === $k ? 'active' : '' ?>" href="<?= site_url('admin/whatsapp' . ($k !== '' ? '?ch=' . $k : '')) ?>"><?= $k !== '' ? $chIcon($k) . ' ' : '' ?><?= $t ?></a>
        <?php endforeach ?>
    </div>
    <form class="mb-2" method="get"><?php if ($ch): ?><input type="hidden" name="ch" value="<?= esc($ch) ?>"><?php endif ?><input name="q" value="<?= esc($q) ?>" class="form-control form-control-sm" placeholder="Search name or number"></form>
    <div class="list-group wa-list">
    <?php foreach ($contacts as $c): ?>
        <a href="<?= site_url('admin/whatsapp?c=' . $c['id']) ?>" class="list-group-item list-group-item-action <?= $sel && (int) $sel['id'] === (int) $c['id'] ? 'active' : '' ?>">
            <div class="d-flex justify-content-between"><b class="text-truncate"><?= $chIcon((string) $c['channel']) ?> <?= esc($who($c)) ?></b>
                <small class="text-nowrap ms-2"><?= date('d M H:i', strtotime($c['last_message_at'])) ?></small></div>
            <div class="d-flex justify-content-between small"><span class="text-truncate"><?= esc((string) $c['last_text']) ?></span>
                <?php if ($c['unread']): ?><span class="badge text-bg-success rounded-pill ms-2"><?= (int) $c['unread'] ?></span><?php endif ?></div>
            <?php if ($c['ad_headline']): ?><div class="small"><span class="badge text-bg-warning">Ad</span> <?= esc($c['ad_headline']) ?></div><?php endif ?>
        </a>
    <?php endforeach ?>
    <?php if (! $contacts): ?><div class="list-group-item text-muted small">No chats yet. When a customer messages your WhatsApp number, your Facebook Page or your Instagram account (or taps a click-to-message ad), the chat and a new lead appear here.</div><?php endif ?>
    </div>
</div>
<div class="col-lg-8">
<?php if ($sel): ?>
    <div class="card">
        <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
            <b><?= $chIcon((string) $sel['channel']) ?> <?= esc($who($sel)) ?></b><?php if ($sel['channel'] === 'whatsapp'): ?><span class="text-muted small">+<?= esc($sel['wa_id']) ?></span><?php endif ?>
            <?php if ($sel['ad_headline']): ?><span class="badge text-bg-warning">From ad: <?= esc($sel['ad_headline']) ?></span><?php endif ?>
            <?php if ($sel['lead_id']): ?><a class="btn btn-sm btn-outline-primary ms-auto" href="<?= site_url('admin/leads/' . $sel['lead_id']) ?>"><i class="bi bi-person"></i> Lead<?= $sel['lead_status'] ? ' · ' . esc($sel['lead_status']) : '' ?></a><?php endif ?>
        </div>
        <div class="wa-thread d-flex flex-column p-3" id="waThread">
        <?php foreach ($msgs as $m): $cls = $m['direction'] === 'in' ? 'wa-in' : ($m['user_id'] ? 'wa-out' : 'wa-bot'); ?>
            <div class="wa-b <?= $cls ?>">
                <?php if ($m['media_path']): ?><?php if (str_starts_with((string) $m['media_mime'], 'image/')): ?><a href="<?= site_url('admin/whatsapp/media/' . $m['id']) ?>" target="_blank"><img src="<?= site_url('admin/whatsapp/media/' . $m['id']) ?>" alt="photo" style="max-width:240px;max-height:240px" class="rounded d-block mb-1"></a>
                    <?php else: ?><a href="<?= site_url('admin/whatsapp/media/' . $m['id']) ?>" target="_blank"><i class="bi bi-paperclip"></i> <?= esc($m['type']) ?> file</a><br><?php endif ?><?php endif ?>
<?php if ((string) $m['body'] !== ''): ?><div class="wa-text"><?= esc(trim((string) $m['body'])) ?></div><?php endif ?>
                <div class="wa-meta text-end"><?= $m['direction'] === 'out' ? ($m['user_id'] ? esc((string) $m['username']) : 'auto-reply') . ' · ' : '' ?><?= date('d M H:i', strtotime($m['created_at'])) ?>
                    <?php if ($m['direction'] === 'out'): ?> · <?= esc((string) $m['status']) ?><?= $m['error'] ? ' – ' . esc($m['error']) : '' ?><?php endif ?></div>
            </div>
        <?php endforeach ?>
        </div>
        <div class="card-body border-top">
        <?php if (can('leads.manage') && ($number || $sel['channel'] !== 'whatsapp')): ?>
            <?php if ($open): ?>
            <form method="post" action="<?= site_url('admin/whatsapp/' . $sel['id'] . '/send') ?>" class="d-flex gap-2" id="waReply"><?= csrf_field() ?>
                <textarea name="text" class="form-control" rows="2" placeholder="Type a reply…" required></textarea><button class="btn btn-success" title="Send (10 seconds to undo)"><i class="bi bi-send"></i></button></form>
                <div id="waUndo" class="d-none"></div>
                <div class="form-text">Free replies are allowed for 24 hours after the customer's last message (until <?= date('d M H:i', strtotime($sel['last_in_at']) + 86400) ?>).</div>
                <div class="form-text"><i class="bi bi-info-circle"></i> A sent message cannot be deleted or edited: WhatsApp, Messenger and Instagram do not allow it for businesses. Each reply waits 10 seconds with an <b>Undo</b> button, so check it before it goes. If a wrong message went out, send a correction.</div>
            <?php elseif ($sel['channel'] !== 'whatsapp'): ?>
            <div class="small text-muted">More than 24 hours since the customer last wrote: Meta allows replies only within 24 hours of their last message. Call them, or wait for them to write again.</div>
            <?php else: ?>
            <div class="small text-muted mb-2">More than 24 hours since the customer last wrote. WhatsApp allows only an approved template now.</div>
            <form method="post" action="<?= site_url('admin/whatsapp/' . $sel['id'] . '/send') ?>"><?= csrf_field() ?>
                <button name="template" value="1" class="btn btn-outline-success btn-sm" <?= $followTpl ? '' : 'disabled' ?>><i class="bi bi-whatsapp"></i> Send follow-up template<?= $followTpl ? ' (' . esc($followTpl['template_name']) . ')' : '' ?></button>
                <?php if (! $followTpl): ?><span class="small text-muted ms-2">Map a template to <b>chat_followup</b> in <a href="<?= site_url('admin/whatsapp-templates') ?>">WhatsApp Templates</a>.</span><?php endif ?></form>
            <?php endif ?>
        <?php endif ?>
        </div>
    </div>
<?php else: ?>
    <div class="card card-body text-muted">Choose a chat on the left.</div>
<?php endif ?>
</div>
</div>
<script>
(() => { const t = document.getElementById('waThread'); if (t) t.scrollTop = t.scrollHeight;
  let last = <?= (int) $last ?>, pending = null;
  // Undo send: WhatsApp / Messenger / Instagram cannot delete or edit a sent message, so the reply waits 10 seconds first
  const f = document.getElementById('waReply'), th = document.getElementById('waThread');
  if (f && th) {
    const ta = f.querySelector('textarea'), btn = f.querySelector('button');
    f.addEventListener('submit', e => { e.preventDefault(); const text = ta.value.trim(); if (pending || ! text) return;
      // the message shows in the chat at once, with Undo for 10 seconds; only then it goes to Meta
      const b = document.createElement('div'); b.className = 'wa-b wa-out'; b.id = 'waPending';
      const t = document.createElement('div'); t.className = 'wa-text'; t.textContent = text;
      const m = document.createElement('div'); m.className = 'wa-meta text-end d-flex align-items-center justify-content-end gap-2';
      m.innerHTML = '<span>sending in <b>10</b> s</span><button type="button" class="btn btn-sm btn-outline-dark py-0 px-2" id="waUndoBtn" title="Undo send"><i class="bi bi-arrow-counterclockwise"></i> Undo</button>';
      b.append(t, m); th.append(b); th.scrollTop = th.scrollHeight;
      ta.value = ''; ta.readOnly = true; btn.disabled = true;
      let n = 10; const sec = m.querySelector('b');
      pending = setInterval(() => { n--; sec.textContent = n; if (n <= 0) { clearInterval(pending); pending = 'sending'; m.innerHTML = '<span>sending…</span>'; ta.value = text; HTMLFormElement.prototype.submit.call(f); } }, 1000);
      m.querySelector('#waUndoBtn').addEventListener('click', () => { if (pending === 'sending') return; clearInterval(pending); pending = null; b.remove(); ta.readOnly = false; btn.disabled = false; ta.value = text; ta.focus(); });
    });
    window.addEventListener('beforeunload', e => { if (pending && pending !== 'sending') { e.preventDefault(); e.returnValue = ''; } });
  }
  setInterval(async () => { if (pending) return; if (document.activeElement && document.activeElement.name === 'text' && document.activeElement.value) return;
    try { const r = await fetch('<?= site_url('admin/whatsapp/poll') ?>'); const d = await r.json(); if (d.last > last) location.reload(); } catch (e) {} }, 10000);
})();
</script>
<?= $this->endSection() ?>
