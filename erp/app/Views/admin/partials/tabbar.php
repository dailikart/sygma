<?php
/** App-style bottom tabs on phones: the screens field staff use most, one tap away. */
$map  = (can('map.view') || can('map.all')) && \App\Libraries\Features::on('map');
$here = trim(uri_string(), '/');
$tabs = [['admin', 'bi-house', 'Home']];
if ($map) {
    $tabs[] = ['admin/map/route', 'bi-signpost-2', 'Day Route'];
    $tabs[] = ['admin/checkins', 'bi-geo-alt', 'Check-ins'];
}
$tabs[] = ['admin/tasks', 'bi-check-square', 'Tasks'];
if ($map) {
    $tabs[] = ['admin/travel', 'bi-fuel-pump', 'Travel'];
}
?>
<nav class="app-tabbar d-lg-none">
    <?php foreach ($tabs as [$url, $icon, $label]): $on = $here === $url || ($url !== 'admin' && str_starts_with($here, $url)); ?>
    <a href="<?= site_url($url) ?>" class="<?= $on ? 'on' : '' ?>"><i class="bi <?= $icon ?><?= $on ? '-fill' : '' ?>"></i><span><?= $label ?></span></a>
    <?php endforeach ?>
    <a href="#" data-bs-toggle="offcanvas" data-bs-target="#sidebar"><i class="bi bi-grid"></i><span>Menu</span></a>
</nav>
