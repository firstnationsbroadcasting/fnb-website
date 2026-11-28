(function (Drupal, once) {
  Drupal.behaviors.fnbNews = {
    attach(context) {
      once('fnb-news', '[data-news-open]', context).forEach((button) => {
        button.addEventListener('click', () => {
          const dialog = document.querySelector(`[data-news-dialog="${button.dataset.newsOpen}"]`);
          if (dialog?.showModal) dialog.showModal();
        });
      });
      once('fnb-news-close', '[data-news-close]', context).forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog')?.close());
      });
      once('fnb-news-dismiss', '.news-dialog', context).forEach((dialog) => {
        dialog.addEventListener('click', (event) => {
          if (event.target === dialog) dialog.close();
        });
      });
      once('fnb-news-search', '[data-news-search]', context).forEach((input) => {
        const cards = [...context.querySelectorAll('.news-card[data-news-id]')];
        const empty = context.querySelector('[data-news-empty]');
        const apply = () => {
          const query = input.value.trim().toLowerCase();
          let visible = 0;
          cards.forEach((card) => {
            const match = !query || (card.dataset.newsSearchText || '').toLowerCase().includes(query);
            card.hidden = !match;
            const dialog = context.querySelector(`[data-news-dialog="${card.dataset.newsId}"]`);
            if (dialog && !match && dialog.open) dialog.close();
            if (match) visible += 1;
          });
          if (empty) empty.hidden = visible !== 0;
        };
        input.addEventListener('input', apply);
        context.querySelector('[data-news-search-clear]')?.addEventListener('click', () => { input.value = ''; apply(); input.focus(); });
        apply();
      });
    },
  };
})(Drupal, once);
