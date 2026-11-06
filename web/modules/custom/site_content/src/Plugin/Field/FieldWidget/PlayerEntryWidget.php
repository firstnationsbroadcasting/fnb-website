<?php

namespace Drupal\site_content\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\WidgetBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\file\Element\ManagedFile;

#[FieldWidget(id: 'site_player_entry', label: new TranslatableMarkup('Player entry'), field_types: ['site_player_entry'])]
class PlayerEntryWidget extends WidgetBase {
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state) {
    $element['html'] = [
      '#type' => 'textarea', '#title' => $this->t('Player HTML'),
      '#default_value' => $items[$delta]->html, '#rows' => 5,
    ];
    $element['background'] = [
      '#type' => 'managed_file', '#title' => $this->t('Player background image'),
      '#default_value' => array_filter([$items[$delta]->target_id]),
      '#field_name' => 'field_player_entries',
      '#upload_location' => 'public://site-components/backgrounds',
      '#upload_validators' => ['FileExtension' => ['extensions' => 'png jpg jpeg gif webp'], 'FileIsImage' => []],
      '#process' => [[ManagedFile::class, 'processManagedFile'], 'site_content_existing_image_picker'],
      '#file_value_callbacks' => ['site_content_existing_image_value'],
    ];
    return $element;
  }

  public function massageFormValues(array $values, array $form, FormStateInterface $form_state) {
    foreach ($values as &$row) {
      $row['target_id'] = $row['background'][0] ?? NULL;
      unset($row['background']);
    }
    return $values;
  }
}
