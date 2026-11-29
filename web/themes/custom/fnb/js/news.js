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
        const siteDate = (timezone) => {
          try {
            const parts = new Intl.DateTimeFormat('en-US', { timeZone: timezone || 'UTC', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date());
            const values = Object.fromEntries(parts.map((part) => [part.type, part.value]));
            return `${values.year}-${values.month}-${values.day}`;
          } catch (error) {
            return new Date().toISOString().slice(0, 10);
          }
        };
        const apply = () => {
          const query = input.value.trim().toLowerCase();
          let visible = 0;
          cards.forEach((card) => {
            const expiration = card.dataset.newsExpiration || '';
            const expired = card.dataset.newsExpired === 'true' || (expiration !== '' && siteDate(card.dataset.newsTimezone) > expiration);
            if (expired) card.dataset.newsExpired = 'true';
            const match = !expired && (!query || (card.dataset.newsSearchText || '').toLowerCase().includes(query));
            card.hidden = !match;
            const dialog = context.querySelector(`[data-news-dialog="${card.dataset.newsId}"]`);
            if (dialog && (!match || expired) && dialog.open) dialog.close();
            if (match) visible += 1;
          });
          if (empty) empty.hidden = visible !== 0;
        };
        input.addEventListener('input', apply);
        context.querySelector('[data-news-search-clear]')?.addEventListener('click', () => { input.value = ''; apply(); input.focus(); });
        apply();
        window.setInterval(apply, 60_000);
      });
    },
  };
})(Drupal, once);
