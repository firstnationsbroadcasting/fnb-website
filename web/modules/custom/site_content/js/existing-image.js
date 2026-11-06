(function (Drupal, once) {
  Drupal.behaviors.siteContentExistingImage = {
    attach(context) {
      once('sc-existing-image', '.sc-existing-image', context).forEach((select) => {
        select.addEventListener('change', (event) => {
          if (select.value) Drupal.file.triggerUploadButton(event);
        });
      });
    },
  };
})(Drupal, once);
