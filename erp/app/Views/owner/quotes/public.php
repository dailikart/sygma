<?php use App\Libraries\OwnerBilling as B; ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>Quotation <?= esc($q['quote_no']) ?> | <?= esc($biz['bizName']) ?></title>
    <link rel="icon" href="<?= base_url('favicon.png') ?>">
    <link href="<?= base_url('assets/vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">
    <style>body { background: #f7f5f2; } .top { background: #1c1917; } .card { border: 0; box-shadow: 0 1px 3px rgba(0,0,0,.08); } .btn-amber { background: #d97706; color: #fff; } .btn-amber:hover { background: #b45309; color: #fff; }</style>
</head>
<body>
<div class="top py-3 mb-4"><div class="container" style="max-width:860px"><img src="<?= base_url('logo-sm.png') ?>" alt="" style="height:34px"> <img src="<?= base_url('wordmark-light.png') ?>" alt="Sygma Solar Suite" style="height:24px"></div></div>
<main class="container pb-5" style="max-width:860px">
    <?php if ($msg): ?><div class="alert alert-success"><?= esc($msg) ?></div><?php endif ?>
    <div class="card mb-3"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
            <div><div class="text-muted small">Quotation for</div><div class="h5 mb-0"><?= esc($q['to_name']) ?></div><div class="text-muted"><?= esc((string) $q['to_company']) ?></div></div>
            <div class="text-end"><div class="fw-semibold"><?= esc($q['quote_no']) ?></div><div class="small text-muted"><?= date('d M Y', strtotime($q['created_at'])) ?><?= $q['valid_until'] ? ' · valid until ' . date('d M Y', strtotime($q['valid_until'])) : '' ?></div></div>
        </div>
        <div class="table-responsive"><table class="table table-sm">
            <thead class="table-light"><tr><th>Description</th><th class="text-end">Amount</th></tr></thead>
            <?php foreach ($lines as $l): ?><tr><td><?= esc($l['d']) ?><?= $l['qty'] != 1 ? ' × ' . rtrim(rtrim(number_format($l['qty'], 2), '0'), '.') : '' ?></td><td class="text-end text-nowrap">₹<?= number_format($l['amt'], 2) ?></td></tr><?php endforeach ?>
            <tr><td class="text-end">Subtotal</td><td class="text-end text-nowrap">₹<?= number_format((float) $q['subtotal'], 2) ?></td></tr>
            <?php foreach ((float) $q['gst'] > 0 ? B::taxSplit((float) $q['gst'], $q['to_state']) : [] as $t => $a): ?><tr><td class="text-end"><?= $t ?></td><td class="text-end text-nowrap">₹<?= number_format($a, 2) ?></td></tr><?php endforeach ?>
            <tr class="fw-bold fs-5"><td class="text-end">Total</td><td class="text-end text-nowrap">₹<?= number_format((float) $q['total'], 2) ?></td></tr>
        </table></div>
        <?php if ((float) $q['yearly_fee'] > 0 && (float) $q['setup_fee'] > 0): ?><p class="small">From the second year: <b>₹<?= number_format((float) $q['yearly_fee'] * (1 + (float) $q['gst_rate'] / 100), 2) ?></b> per year including GST.</p><?php endif ?>
        <?php if ($q['modules']): ?><p class="small"><b>Included:</b> <?= esc($q['modules']) ?></p><?php endif ?>
        <?php if ($q['terms']): ?><p class="small text-muted mb-0" style="white-space:pre-line"><?= esc($q['terms']) ?></p><?php endif ?>
    </div></div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="btn btn-outline-dark" href="<?= site_url('owner/q/' . $token . '/pdf') ?>">Download PDF</a>
        <?php if ($biz['bizPhone']): ?><a class="btn btn-outline-success" href="https://wa.me/<?= preg_replace('/\D/', '', strlen(preg_replace('/\D/', '', $biz['bizPhone'])) === 10 ? '91' . $biz['bizPhone'] : $biz['bizPhone']) ?>?text=<?= rawurlencode('Hi, about quotation ' . $q['quote_no']) ?>">Ask a question on WhatsApp</a><?php endif ?>
    </div>
    <?php if ($q['status'] === 'accepted'): ?>
        <div class="alert alert-success">Accepted on <?= date('d M Y', strtotime($q['accepted_at'])) ?>. Thank you!</div>
    <?php elseif ($expired): ?>
        <div class="alert alert-warning">This quotation has expired. Please contact us for an updated one.</div>
    <?php else: ?>
    <form method="post" action="<?= site_url('owner/q/' . $token . '/accept') ?>" class="card"><div class="card-body"><?= csrf_field() ?>
        <h2 class="h6">Accept this quotation</h2>
        <div class="row g-2"><div class="col-md-5"><input name="name" class="form-control" placeholder="Your name" required></div>
            <div class="col-md-7"><input name="note" class="form-control" placeholder="Message (optional)"></div></div>
        <button class="btn btn-amber mt-2">I accept</button>
        <div class="form-text">We will call you to set up your company's account.</div>
    </div></form>
    <?php endif ?>
    <?php if ($biz['bizBank']): ?><div class="small text-muted mt-3" style="white-space:pre-line"><b>Payment details</b>
<?= esc($biz['bizBank']) ?></div><?php endif ?>
</main>
</body>
</html>
