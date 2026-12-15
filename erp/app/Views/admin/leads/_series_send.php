<?php
/** One series message for one lead: WhatsApp (text), With picture (share sheet), Skip. Needs $lead, $step, $text. */
$wa = \App\Libraries\LeadSeries::waLink((string) $lead['phone'], $text);
$data = 'data-lead="' . (int) $lead['id'] . '" data-msg="' . (int) $step['id'] . '"';
?>
<div class="d-flex flex-wrap gap-1 js-ls" <?= $data ?>>
    <a class="btn btn-sm btn-success js-ls-send" target="_blank" rel="noopener" href="<?= esc($wa) ?>" title="Opens WhatsApp with the message typed in. Press send there."><i class="bi bi-whatsapp"></i> WhatsApp</a>
    <?php if ($step['image_path']): ?>
    <button type="button" class="btn btn-sm btn-outline-success js-ls-share" data-img="<?= site_url('admin/leads/messages/' . $step['id'] . '/image') ?>" data-wa="<?= esc($wa) ?>" data-text="<?= esc($text, 'attr') ?>" title="Sends the picture with the text: choose WhatsApp, then the customer"><i class="bi bi-image"></i> With picture</button>
    <?php endif ?>
    <form method="post" action="<?= site_url('admin/leads/messages/mark') ?>" class="d-inline"><?= csrf_field() ?>
        <input type="hidden" name="lead_id" value="<?= (int) $lead['id'] ?>"><input type="hidden" name="message_id" value="<?= (int) $step['id'] ?>"><input type="hidden" name="status" value="skipped">
        <button class="btn btn-sm btn-outline-secondary" title="Don't send this one">Skip</button></form>
</div>
