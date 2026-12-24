<?php /* Template 1 / 2 / 3 cards with View sample and Use this (Settings → Quotation PDF template). */ ?>
            <div class="col-12" id="quotation-pdf-template"><div class="row g-2">
            <?php foreach (['auto' => ['bi-file-earmark-text', 'Classic one-page quotation with lines, GST, savings and net cost. Quick quotes print the full savings proposal.'],
                'techno' => ['bi-journal-richtext', 'Cover page, price schedule, materials with make and warranty, scope of work, responsibilities, warranty and terms.'],
                'options' => ['bi-columns-gap', 'Modern proposal: options side by side (e.g. DCR and non-DCR), system, bill of materials with icons, savings, subsidy, payment milestones, QR code.']] as $tk => [$ti, $td]):
                [$tn, $tl] = array_pad(explode(' – ', \App\Controllers\Admin\Quotations::TEMPLATES[$tk], 2), 2, ''); $on = (string) setting('Solar.quoteTemplate') === $tk || ($tk === 'auto' && ! in_array((string) setting('Solar.quoteTemplate'), ['techno', 'options'], true)); ?>
                <div class="col-md-4"><div class="border rounded p-2 h-100 <?= $on ? 'border-success border-2' : '' ?>">
                    <div class="fw-semibold"><i class="bi <?= $ti ?>"></i> <?= esc($tn) ?> <?= $on ? '<span class="badge text-bg-success">In use</span>' : '' ?></div>
                    <div class="small fw-semibold"><?= esc(preg_replace('/\s*\(.*$/', '', $tl)) ?></div>
                    <div class="small text-muted mb-2"><?= esc($td) ?></div>
                    <a href="<?= site_url('admin/settings/quote-sample/' . $tk) ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i> View sample</a>
                    <?php if (! $on): ?><button type="button" class="btn btn-sm btn-outline-success" onclick="document.querySelector('[name=quoteTemplate]').value='<?= $tk ?>'; this.closest('form').requestSubmit()"><i class="bi bi-check2"></i> Use this</button><?php endif ?>
                </div></div>
            <?php endforeach ?>
            </div><div class="small text-muted mt-1">The sample uses your company name, logo, texts and dummy customer data. Template 3 shows the open quotations made for the same lead on the same day as options; make one quotation per option (e.g. DCR and non-DCR).</div></div>
