<?php

namespace Drupal\site_content;

use Drupal\Core\Entity\Plugin\Validation\Constraint\ValidReferenceConstraint;
use Drupal\file\Plugin\Field\FieldType\FileFieldItemList;

class PlayerEntryList extends FileFieldItemList {
  public function getConstraints() {
    $constraints = parent::getConstraints();
    foreach ($constraints as &$constraint) {
      if ($constraint instanceof ValidReferenceConstraint) {
        $constraint = new PlayerBackgroundReference();
      }
    }
    return $constraints;
  }
}
