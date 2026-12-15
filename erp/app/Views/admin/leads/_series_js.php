<script>
// Lead message series: WhatsApp opens with the text typed in; "With picture" shares the picture + text
// (phone share sheet → WhatsApp → customer). Either way the message is marked as sent for the lead.
(() => {
    const csrf = <?= json_encode(['n' => csrf_token(), 'v' => csrf_hash()]) ?>;
    const mark = (box) => {
        const f = new FormData();
        f.append(csrf.n, csrf.v); f.append('lead_id', box.dataset.lead); f.append('message_id', box.dataset.msg); f.append('status', 'sent');
        fetch('<?= site_url('admin/leads/messages/mark') ?>', { method: 'POST', body: f, keepalive: true, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        box.innerHTML = '<span class="badge text-bg-success"><i class="bi bi-check2"></i> Sent</span>';
        box.closest('tr')?.classList.add('table-success');
    };
    document.addEventListener('click', async (e) => {
        const send = e.target.closest('.js-ls-send');
        if (send) { mark(send.closest('.js-ls')); return; }   // the link itself opens WhatsApp
        const share = e.target.closest('.js-ls-share');
        if (!share) return;
        const box = share.closest('.js-ls');
        try {
            const blob = await (await fetch(share.dataset.img)).blob();
            const file = new File([blob], 'solar.' + (blob.type.split('/')[1] || 'jpg'), { type: blob.type });
            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                await navigator.share({ files: [file], text: share.dataset.text });
                mark(box);
                return;
            }
            // Computer: save the picture, open WhatsApp with the text, attach the picture there.
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob); a.download = file.name; document.body.appendChild(a); a.click(); a.remove();
            window.open(share.dataset.wa, '_blank', 'noopener');
            alert('The picture is saved to your downloads. WhatsApp opens with the text: attach the picture there and send.');
            mark(box);
        } catch (err) {
            if (err && err.name === 'AbortError') return;   // share cancelled
            window.open(share.dataset.wa, '_blank', 'noopener');
            mark(box);
        }
    });
})();
</script>
