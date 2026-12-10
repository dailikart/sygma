<?php /** Route map (Leaflet + OpenStreetMap, free). Expects $r. */ ?>
<link rel="stylesheet" href="<?= base_url('assets/vendor/leaflet/leaflet.css') ?>">
<div id="tmap" class="mb-3 border"></div>
<script src="<?= base_url('assets/vendor/leaflet/leaflet.js') ?>"></script>
<script>
(() => {
  const pts = <?= json_encode($r['points']) ?>, stops = <?= json_encode(array_map(static fn ($s) => ['lat' => $s['lat'], 'lng' => $s['lng'], 'letter' => $s['letter'], 'kind' => $s['kind'], 'name' => $s['name']], $r['stops'])) ?>;
  const map = L.map('tmap');
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
  const line = L.polyline(pts, { color: getComputedStyle(document.body).getPropertyValue('--brand').trim() || '#0d6efd', weight: 5, opacity: .8 }).addTo(map);
  const col = { start: '#16a34a', end: '#dc2626', now: '#0ea5e9', here: '#0ea5e9', stop: getComputedStyle(document.body).getPropertyValue('--brand').trim() || '#0d6efd' };
  stops.forEach((s) => L.marker([s.lat, s.lng], { icon: L.divIcon({ className: '', html: `<div class="trk-pinicon" style="background:${col[s.kind]}">${s.letter}</div>`, iconSize: [26, 26], iconAnchor: [13, 13] }) })
    .addTo(map).bindPopup(`<b>${s.letter}</b> ${s.name.replace(/[<>&]/g, '')}`));
  if (pts.length > 1) map.fitBounds(line.getBounds(), { padding: [30, 30] }); else if (pts.length) map.setView(pts[0], 15); else map.setView([11, 78], 7);
})();
</script>
