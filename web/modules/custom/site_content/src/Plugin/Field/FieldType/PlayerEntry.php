<?php

namespace Drupal\site_content\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\site_content\PlayerEntryList;

#[FieldType(
  id: 'site_player_entry',
  label: new TranslatableMarkup('Player HTML and optional background'),
  default_widget: 'site_player_entry',
  list_class: PlayerEntryList::class,
)]
class PlayerEntry extends EntityReferenceItem {
  public static function defaultStorageSettings() {
    return ['target_type' => 'file'] + parent::defaultStorageSettings();
  }

  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition) {
    $properties = parent::propertyDefinitions($field_definition);
    $properties['target_id']->setRequired(FALSE);
    $properties['html'] = DataDefinition::create('string')->setLabel(new TranslatableMarkup('Player HTML'));
    return $properties;
  }

  public static function schema(FieldStorageDefinitionInterface $field_definition) {
    $schema = parent::schema($field_definition);
    $schema['columns']['html'] = ['type' => 'text', 'size' => 'big'];
    return $schema;
  }

  public function isEmpty() {
    return trim((string) $this->html) === '' && parent::isEmpty();
  }

  public function hasNewEntity() {
    return $this->target_id === NULL && $this->entity !== NULL && $this->entity->isNew();
  }

  public function preSave() {
    if (!parent::isEmpty()) {
      parent::preSave();
    }
  }
}
