(() => {
  // This document has an opaque sandbox origin. Only numeric sizing data leaves it.
  let queued = false;
  let previous = 0;
  const measure = () => {
    queued = false;
    if (!document.body) return;
    const rect = document.body.getBoundingClientRect();
    const height = Math.ceil(Math.max(rect.height, document.body.scrollHeight));
    if (height > 0 && height !== previous) {
      previous = height;
      parent.postMessage({type: 'site-embed-height', height}, '*');
    }
  };
  const schedule = () => {
    if (!queued) { queued = true; requestAnimationFrame(measure); }
  };
  document.addEventListener('DOMContentLoaded', () => {
    new ResizeObserver(schedule).observe(document.body);
    new MutationObserver(schedule).observe(document.body, {subtree: true, childList: true, attributes: true, characterData: true});
    document.addEventListener('load', schedule, true);
    document.fonts?.ready.then(schedule);
    schedule();
  });
  window.addEventListener('message', (event) => {
    if (event.source === parent && event.data?.type === 'site-embed-measure') { previous = 0; schedule(); }
  });
  window.addEventListener('resize', schedule);
  window.addEventListener('load', schedule);
})();
