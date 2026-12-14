<?php /* Upload for $stage with $labels [label => title]: one row per document, upload them all at once. */
$have = [];
foreach (db_connect()->table('project_files')->select('label, COUNT(*) n')->where(['project_id' => $pid, 'stage' => $stage])->groupBy('label')->get()->getResultArray() as $r) {
    $have[$r['label']] = (int) $r['n'];
}
?>
<form method="post" enctype="multipart/form-data" action="<?= site_url('admin/projects/' . $pid . '/upload') ?>" class="border rounded bg-light my-2">
    <?= csrf_field() ?><input type="hidden" name="stage" value="<?= esc($stage) ?>">
    <div class="table-responsive"><table class="table table-sm align-middle mb-0 bg-transparent">
        <tbody>
        <?php foreach ($labels as $lab => $title): $n = $have[$lab] ?? 0; ?>
            <tr>
                <td class="small fw-semibold" style="width:34%"><?= esc($title) ?></td>
                <td class="small" style="width:22%"><?= $n ? '<span class="text-success"><i class="bi bi-check-circle-fill"></i> ' . $n . ' uploaded</span>' : '<span class="text-muted">—</span>' ?></td>
                <td><input type="file" name="lfiles[<?= esc($lab) ?>][]" multiple accept="image/*,application/pdf" class="form-control form-control-sm" aria-label="<?= esc($title) ?>"></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table></div>
    <div class="p-2 text-end"><button class="btn btn-sm btn-outline-primary"><i class="bi bi-upload"></i> Upload selected files</button></div>
</form>
