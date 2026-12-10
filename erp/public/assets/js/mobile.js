/* Phone view (screens under 768 px only): makes the CRM feel like an Android app.
   - list tables become tap-friendly cards (each row = one card, column names as small labels)
   - long filter bars fold behind one "Filters" button
   - the page's main "New …" button becomes a round + button above the bottom tabs
   Desktop and tablets are not touched. A table can opt out with class "no-cards". */
(() => {
  const mq = matchMedia('(max-width: 767.98px)');
  if (!mq.matches) return;
  document.documentElement.classList.add('m-phone');
  const main = document.querySelector('main');
  if (!main) return;
  const txt = (el) => (el.textContent || '').replace(/\s+/g, ' ').trim();

  // 1. Tables → cards
  main.querySelectorAll('table').forEach((t) => {
    if (t.closest('.no-cards') || t.classList.contains('no-cards') || t.classList.contains('line-items') || t.closest('.modal')) return;
    const head = t.tHead; const body = t.tBodies[0];
    if (!head || !body || head.rows.length !== 1 || !body.rows.length) return;
    if (body.querySelector('input:not([type=checkbox]):not([type=hidden]), select, textarea')) return; // entry grids stay tables
    const labels = []; [...head.rows[0].cells].forEach((th) => { for (let i = 0; i < (th.colSpan || 1); i++) labels.push(th.querySelector('input[type=checkbox]') ? '✓' : (th.innerText || '').replace(/\s+/g, ' ').trim()); });
    if (labels.length < 3) return; // small 2-column tables already fit
    t.classList.add('m-cards');
    t.closest('.card')?.classList.add('m-cards-wrap');
    [...t.tBodies].forEach((tb) => [...tb.rows].forEach((tr) => {
      let col = 0, titled = false;
      [...tr.cells].forEach((td) => {
        const label = labels[col] ?? ''; col += td.colSpan || 1;
        if (td.colSpan > 1 && tr.cells.length <= 2) { tr.classList.add('m-full'); }
        if (label === '✓' && td.querySelector('input[type=checkbox]')) { td.classList.add('m-tick'); return; }
        if (/^(s\.?\s?no\.?|#|sl\.?\s?no\.?)$/i.test(label)) { td.classList.add('m-hide'); return; }
        if (!titled && txt(td) !== '') { td.classList.add('m-title'); titled = true; return; }
        const onlyButtons = td.querySelector('.btn, form') && !txt(td.cloneNode(true)).length;
        if (label === '' || /^actions?$/i.test(label) || (onlyButtons && td.querySelectorAll('.btn').length)) { td.classList.add('m-actions'); return; }
        if (txt(td) === '' && !td.querySelector('img,i,.badge')) { td.classList.add('m-hide'); return; }
        td.dataset.label = label;
      });
    }));
    if (t.tFoot) t.tFoot.querySelectorAll('td,th').forEach((td) => { if (txt(td) === '') td.classList.add('m-hide'); });
  });

  // 2. Filter bars: keep the search box, fold the rest behind "Filters"
  main.querySelectorAll('form[method=get], form[method=GET]').forEach((f, i) => {
    const ctrls = [...f.querySelectorAll('input:not([type=hidden]):not([type=checkbox]), select')];
    if (ctrls.length < 3 || f.closest('.modal')) return;
    f.classList.add('m-filter');
    const search = ctrls.find((c) => c.type === 'text' || c.type === 'search') || null;
    const active = ctrls.filter((c) => c !== search && c.value && c.value !== '' && !(c.tagName === 'SELECT' && c.selectedIndex === 0)).length;
    const btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'btn btn-sm btn-outline-secondary m-filter-btn';
    btn.innerHTML = '<i class="bi bi-funnel"></i> Filters' + (active ? ' <span class="badge text-bg-primary">' + active + '</span>' : '');
    btn.onclick = () => f.classList.toggle('m-open');
    if (search) { search.classList.add('m-search'); search.after(btn); } else f.prepend(btn);
  });

  // 3. Main "New …" button → floating + button
  const add = [...main.querySelectorAll('a.btn-primary, button.btn-primary')].find((b) => b.querySelector('.bi-plus-lg, .bi-plus, .bi-plus-circle') && /^(new|add|create)\b/i.test(txt(b)) && !b.closest('form, .modal, .card-body, table'));
  if (add && add.tagName === 'A') {
    const fab = document.createElement('a');
    fab.href = add.href; fab.className = 'm-fab'; fab.title = txt(add); fab.setAttribute('aria-label', txt(add));
    fab.innerHTML = '<i class="bi bi-plus-lg"></i><span>' + txt(add).replace(/^(new|add|create)\s+/i, (m) => m) + '</span>';
    document.body.appendChild(fab); add.classList.add('m-hide-btn');
    let lastY = scrollY; addEventListener('scroll', () => { fab.classList.toggle('m-fab-small', scrollY > lastY && scrollY > 80); lastY = scrollY; }, { passive: true });
  }
})();
