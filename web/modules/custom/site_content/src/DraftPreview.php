<?php
namespace Drupal\site_content;

use Drupal\Core\Entity\ContentEntityInterface;

/** Select saved draft revisions only in an authorized editor's preview session. */
final class DraftPreview {
  public static function enabled(): bool {
    $request = \Drupal::request();
    return \Drupal::currentUser()->hasPermission('preview site drafts')
      && $request->hasSession() && $request->getSession()->get('site_draft_preview', FALSE);
  }

  public static function resolve(ContentEntityInterface $entity): ContentEntityInterface {
    return Multilingual::resolve($entity);
  }

}

