<?php

namespace Drupal\fnb_site\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configures stream URLs for the source site's radio and TV player templates.
 */
final class FnbStreamsSettingsForm extends ConfigFormBase {

  /** @var array<string, string> */
  private const RADIO_STATIONS = [
    'first_nations_radio' => 'First Nations Radio',
    'first_nations_radio_national' => 'First Nations Radio National',
    'first_nations_digital' => 'First Nations Digital',
    'palmerston_fm' => 'Palmerston FM 88',
    'darwin_fm' => 'Darwin FM 91.5',
  ];

  /** @var array<string, string> */
  private const TV_CHANNELS = [
    'first_nations_tv' => 'First Nations TV · Channel 4',
    'darwin_tv' => 'Darwin TV · Channel 41',
    'tourism_tv' => 'Tourism TV',
    'business_tv' => 'Business TV',
  ];

  public function getFormId(): string {
    return 'fnb_site_streams_settings';
  }

  protected function getEditableConfigNames(): array {
    return ['fnb_site.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $settings = $this->config('fnb_site.settings');
    $form['intro'] = [
      '#type' => 'item',
      '#markup' => $this->t('Add HTTPS stream URLs supplied by the HLS proxy administrator. A player button is shown on the matching station or channel page only after a URL is configured.'),
    ];
    $form['radio'] = [
      '#type' => 'details',
      '#title' => $this->t('Radio streams'),
      '#open' => TRUE,
    ];
    foreach (self::RADIO_STATIONS as $key => $label) {
      $form['radio'][$key] = [
        '#type' => 'url',
        '#title' => $label,
        '#default_value' => $settings->get('radio.' . $key) ?? '',
        '#description' => $this->t('HTTPS Icecast, HLS, or audio stream URL. Leave blank until the proxy endpoint is available.'),
      ];
    }
    $form['television'] = [
      '#type' => 'details',
      '#title' => $this->t('Television streams'),
      '#open' => TRUE,
    ];
    foreach (self::TV_CHANNELS as $key => $label) {
      $form['television'][$key] = [
        '#type' => 'url',
        '#title' => $label,
        '#default_value' => $settings->get('television.' . $key) ?? '',
        '#description' => $this->t('HTTPS HLS (.m3u8) stream URL. Leave blank until the proxy endpoint is available.'),
      ];
    }
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach (['radio', 'television'] as $group) {
      foreach ($form_state->getValue($group) as $key => $url) {
        if ($url === '' || $url === NULL) {
          continue;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
          $form_state->setError($form[$group][$key], $this->t('Enter a complete HTTPS stream URL.'));
        }
      }
    }
    parent::validateForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $settings = $this->configFactory()->getEditable('fnb_site.settings');
    foreach (['radio', 'television'] as $group) {
      foreach ($form_state->getValue($group) as $key => $url) {
        $settings->set($group . '.' . $key, trim((string) $url));
      }
    }
    $settings->save();
    parent::submitForm($form, $form_state);
  }

}
