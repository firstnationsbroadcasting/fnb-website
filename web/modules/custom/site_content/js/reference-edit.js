(function (Drupal, once) {
  Drupal.behaviors.siteReferenceEdit = { attach(context) {
    once('site-reference-edit', '.sc-reference-edit-link', context).forEach(link => {
      const row = link.closest('tr') || link.closest('.sc-reference-editor');
      const input = row && row.querySelector('input.form-autocomplete');
      if (!input || !link) return;
      const original = input.value;
      // The link belongs to the reference rendered by Drupal. Do not leave a
      // stale edit destination visible after choosing a different component.
      const update = () => { link.hidden = input.value !== original; };
      input.addEventListener('input', update);
      input.addEventListener('change', update);
      if (window.jQuery) window.jQuery(input).on('autocompleteselect autocompletechange', () => setTimeout(update, 0));
    });
  }};
})(Drupal, once);
