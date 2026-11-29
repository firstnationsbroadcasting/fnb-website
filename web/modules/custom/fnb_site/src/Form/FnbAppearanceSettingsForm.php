<?php

namespace Drupal\fnb_site\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/** Configures the color palette used by each local site. */
final class FnbAppearanceSettingsForm extends ConfigFormBase {

  public function getFormId(): string {
    return 'fnb_site_appearance_settings';
  }

  protected function getEditableConfigNames(): array {
    return ['fnb_site.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $settings = $this->config('fnb_site.settings');
    $sites = $settings->get('sites') ?: [];
    $form['intro'] = [
      '#type' => 'item',
      '#markup' => $this->t('Choose a color palette for each site. The current colors are selected by default and remain unchanged until you choose another palette. The selected palette applies to page backgrounds and text, plus the shared header and footer.'),
    ];
    $form['sites'] = [
      '#type' => 'container',
      '#tree' => TRUE,
    ];
    foreach ($sites as $site_id => $site) {
      $label = trim((string) ($site['label'] ?? $site_id)) ?: $site_id;
      $form['sites'][$site_id] = [
        '#type' => 'select',
        '#title' => $label,
        '#options' => fnb_site_palette_options(),
        '#default_value' => isset(fnb_site_palette_options()[$site['palette'] ?? 'current']) ? ($site['palette'] ?? 'current') : 'current',
        '#description' => $this->t('Palette for @site pages and shared header/footer.', ['@site' => $label]),
      ];
    }
    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $settings = $this->configFactory()->getEditable('fnb_site.settings');
    $sites = $settings->get('sites') ?: [];
    foreach ($form_state->getValue('sites', []) as $site_id => $palette) {
      if (isset($sites[$site_id]) && array_key_exists($palette, fnb_site_palette_options())) {
        $sites[$site_id]['palette'] = $palette;
      }
    }
    $settings->set('sites', $sites)->save();
    parent::submitForm($form, $form_state);
  }

}
