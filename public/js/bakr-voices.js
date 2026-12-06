// BAKR — "What students say" carousel (homepage). The track is a scroll-snap row; Previous / Next move it one
// page at a time (buttons appear only when there is more to see) and it advances by itself every 6 s unless the
// visitor prefers reduced motion, hovers / focuses it, or the tab is hidden. Without JavaScript it still scrolls.
document.querySelectorAll('[data-voices]').forEach((root) => {
  const track = root.querySelector('[data-voices-track]');
  const prev = root.querySelector('[data-voices-prev]');
  const next = root.querySelector('[data-voices-next]');
  if (!track || !prev || !next) return;

  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.classList.contains('is-app');
  const behavior = reduced ? 'auto' : 'smooth';
  const max = () => track.scrollWidth - track.clientWidth;
  const sync = () => {
    const scrollable = max() > 4;
    prev.hidden = next.hidden = !scrollable;
    prev.disabled = track.scrollLeft <= 4;
    next.disabled = track.scrollLeft >= max() - 4;
  };
  const page = (dir) => track.scrollBy({ left: dir * track.clientWidth, behavior });

  prev.addEventListener('click', () => page(-1));
  next.addEventListener('click', () => page(1));
  track.addEventListener('scroll', () => window.requestAnimationFrame(sync), { passive: true });
  window.addEventListener('resize', sync);
  sync();

  if (reduced) return;
  let paused = false;
  ['mouseenter', 'focusin', 'touchstart'].forEach((e) => root.addEventListener(e, () => { paused = true; }, { passive: true }));
  ['mouseleave', 'focusout'].forEach((e) => root.addEventListener(e, () => { paused = false; }));
  window.setInterval(() => {
    if (paused || document.hidden || max() <= 4) return;
    if (track.scrollLeft >= max() - 4) track.scrollTo({ left: 0, behavior });
    else page(1);
  }, 6000);
});
