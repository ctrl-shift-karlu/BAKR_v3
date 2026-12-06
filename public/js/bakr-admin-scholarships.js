// BAKR — Admin › Scholarships: search + filter chips (Open / Upcoming / Closed / Check again) work in the browser.
// The bar is `hidden` in the HTML, so without JavaScript the full list is shown and nothing is half-working.
(() => {
  const bar = document.querySelector('[data-sl-bar]');
  const rows = [...document.querySelectorAll('.sl-row')];
  if (!bar || !rows.length) return;
  const input = bar.querySelector('[data-sl-search]');
  const chips = [...bar.querySelectorAll('[data-sl-filter]')];
  const none = document.querySelector('[data-sl-none]');
  let filter = 'all';
  bar.hidden = false;

  const apply = () => {
    const q = (input.value || '').trim().toLowerCase();
    let shown = 0;
    rows.forEach((row) => {
      const byFilter = filter === 'all' || (filter === 'old' ? row.dataset.old === '1' : row.dataset.call === filter);
      const visible = byFilter && (!q || (row.dataset.text || '').includes(q));
      row.hidden = !visible;
      if (visible) shown += 1;
    });
    if (none) none.hidden = shown !== 0;
  };

  chips.forEach((chip) => chip.addEventListener('click', () => {
    filter = chip.dataset.slFilter;
    chips.forEach((c) => c.setAttribute('aria-pressed', c === chip ? 'true' : 'false'));
    apply();
  }));
  input.addEventListener('input', apply);
})();
