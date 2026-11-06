<?php

namespace Drupal\site_content;

use Drupal\Core\Entity\Plugin\Validation\Constraint\ValidReferenceConstraintValidator;
use Symfony\Component\Validator\Constraint;

class PlayerBackgroundReferenceValidator extends ValidReferenceConstraintValidator {
  public function validate($value, Constraint $constraint): void {
    if ($value === NULL) return;
    // Core validates pure references. Keep row indices but ignore the HTML
    // when deciding whether a background reference needs validating.
    $references = clone $value;
    foreach ($references as $item) {
      $item->html = NULL;
    }
    parent::validate($references, $constraint);
  }
}
