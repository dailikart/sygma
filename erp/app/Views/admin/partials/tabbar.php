<?php
/**
 * App-style bottom tabs on phones: Home, My Team (managers) or My Tasks, Check-in (start / end the day,
 * automatic travel tracking) and Menu. Everything else (travel allowance, day route, …) is in the Menu.
 */
$map  = (can('map.view') || can('map.all')) && \App\Libraries\Features::on('map');
$here = trim(uri_string(), '/');
$tabs = [['admin', 'bi-house', 'Home']];
$tabs[] = $map && can('map.all') ? ['admin/track/team', 'bi-people', 'My Team'] : ['admin/tasks', 'bi-check-square', 'My Tasks'];
if ($map) {
    $tabs[] = ['admin/track', 'bi-geo-alt', 'Check-in'];
}
?>
<nav class="app-tabbar d-lg-none">
    <?php foreach ($tabs as [$url, $icon, $label]): $on = $here === $url || ($url !== 'admin' && $url !== 'admin/track' && str_starts_with($here, $url)) || ($url === 'admin/track' && in_array($here, ['admin/track', 'admin/track/day'], true)); ?>
    <a href="<?= site_url($url) ?>" class="<?= $on ? 'on' : '' ?>"><i class="bi <?= $icon ?><?= $on ? '-fill' : '' ?>"></i><span><?= $label ?></span></a>
    <?php endforeach ?>
    <a href="#" data-bs-toggle="offcanvas" data-bs-target="#sidebar"><i class="bi bi-grid"></i><span>Menu</span></a>
</nav>
