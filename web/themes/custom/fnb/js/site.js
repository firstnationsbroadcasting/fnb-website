(function(){const b=document.querySelector('.menu-toggle'),n=document.querySelector('#main-nav');if(b&&n)b.addEventListener('click',()=>{const open=b.getAttribute('aria-expanded')!=='true';b.setAttribute('aria-expanded',String(open));n.classList.toggle('is-open',open)});})();
document.addEventListener('click',event=>{
  const button=event.target.closest('.sc-photo-open');
  if(!button)return;
  const dialog=document.createElement('dialog');
  dialog.className='sc-photo-dialog';
  dialog.setAttribute('aria-label','Enlarged photo. Click to close or press Escape.');
  dialog.append(button.querySelector('img').cloneNode(true));
  dialog.addEventListener('click',()=>dialog.close());
  dialog.addEventListener('close',()=>{dialog.remove();button.focus({preventScroll:true});},{once:true});
  document.body.append(dialog);
  dialog.showModal();
});

// Measure the horizontal inset of each wrapped line so CSS can scale its vertical spacing.
function balanceComponentRows() {
  const parents = document.querySelectorAll('.sc-page-sections, .sc-component__children, .sc-background-panel');
  function balance(parent) {
    const bounds = parent.getBoundingClientRect();
    let previousRight = Infinity;
    let inset = 0;
    for (const item of parent.children) {
      const box = item.getBoundingClientRect();
      if (box.left < previousRight - 0.5) inset = Math.max(0, box.left - bounds.left);
      previousRight = box.right;
      if (!item.classList.contains('sc-component')) continue;
      item.toggleAttribute('data-row-inset', inset > 0.5);
      item.style.setProperty('--row-inset', inset + 'px');
    }
  }
  const widths = new WeakMap();
  const observer = new ResizeObserver(entries => {
    for (const {target, contentRect} of entries) {
      if (widths.get(target) === contentRect.width) continue;
      widths.set(target, contentRect.width);
      balance(target);
    }
  });
  for (const parent of parents) observer.observe(parent);
  // A breakpoint can change the column count even in a fixed-width panel.
  for (const breakpoint of ['40rem', '62.5rem']) {
    matchMedia('(max-width: ' + breakpoint + ')').addEventListener('change', () => parents.forEach(balance));
  }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', balanceComponentRows);
else balanceComponentRows();
