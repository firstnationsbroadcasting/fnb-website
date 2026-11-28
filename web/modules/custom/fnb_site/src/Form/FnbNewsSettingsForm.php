<?php

namespace Drupal\fnb_site\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/** Configures the optional editable content shown beside the News list. */
final class FnbNewsSettingsForm extends ConfigFormBase {

  public function getFormId(): string {
    return 'fnb_site_news_settings';
  }

  protected function getEditableConfigNames(): array {
    return ['fnb_site.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $settings = $this->config('fnb_site.settings');
    $intro = $settings->get('news_page.intro') ?: [];
    $form['help'] = ['#markup' => '<p>All fields are optional. When empty, the News page shows only the standard news list.</p>'];
    $form['intro'] = [
      '#type' => 'text_format',
      '#title' => $this->t('Optional left-hand rich text'),
      '#default_value' => $intro['value'] ?? '',
      '#format' => $intro['format'] ?? 'fnb_editorial',
      '#rows' => 10,
    ];
    $form['embed_url'] = [
      '#type' => 'url',
      '#title' => $this->t('External embedded HTML URL'),
      '#default_value' => $settings->get('news_page.embed_url') ?? '',
      '#description' => $this->t('Optional external page URL. It is embedded below the rich text in the left-hand panel.'),
    ];
    $form['audio_url'] = [
      '#type' => 'url',
      '#title' => $this->t('External audio URL'),
      '#default_value' => $settings->get('news_page.audio_url') ?? '',
      '#description' => $this->t('Optional external audio file URL. An audio player appears only when populated.'),
    ];
    $items = $settings->get('news_page.audio_items') ?: [];
    if (!$items && ($legacy = trim((string) $settings->get('news_page.audio_url')))) $items = [['label' => 'Audio', 'url' => $legacy]];
    $form['audio_items'] = ['#type' => 'details', '#title' => $this->t('Labeled audio URLs'), '#open' => TRUE];
    for ($i = 0; $i < max(3, count($items)); $i++) {
      $form['audio_items'][$i] = ['#type' => 'container', '#attributes' => ['class' => ['news-audio-setting-row']]];
      $form['audio_items'][$i]['label'] = ['#type' => 'textfield', '#title' => $this->t('Label'), '#default_value' => $items[$i]['label'] ?? '', '#size' => 24];
      $form['audio_items'][$i]['url'] = ['#type' => 'url', '#title' => $this->t('Audio URL'), '#default_value' => $items[$i]['url'] ?? '', '#size' => 60];
    }
    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $intro = $form_state->getValue('intro') ?: [];
    $audio_items = [];
    foreach (($form_state->getValue('audio_items') ?: []) as $item) {
      $label = trim((string) ($item['label'] ?? ''));
      $url = trim((string) ($item['url'] ?? ''));
      if ($label !== '' && $url !== '') $audio_items[] = ['label' => $label, 'url' => $url];
    }
    $this->configFactory()->getEditable('fnb_site.settings')
      ->set('news_page.intro', ['value' => (string) ($intro['value'] ?? ''), 'format' => (string) ($intro['format'] ?? 'fnb_editorial')])
      ->set('news_page.embed_url', trim((string) $form_state->getValue('embed_url')))
      ->set('news_page.audio_url', trim((string) $form_state->getValue('audio_url')))
      ->set('news_page.audio_items', $audio_items)
      ->save();
    parent::submitForm($form, $form_state);
  }
}
