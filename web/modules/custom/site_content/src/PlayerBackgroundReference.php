<?php

namespace Drupal\site_content;

use Drupal\Core\Entity\Plugin\Validation\Constraint\ValidReferenceConstraint;

class PlayerBackgroundReference extends ValidReferenceConstraint {
  public function validatedBy(): string {
    return PlayerBackgroundReferenceValidator::class;
  }
}
