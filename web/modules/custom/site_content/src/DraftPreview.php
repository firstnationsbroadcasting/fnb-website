<?php
namespace Drupal\site_content;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Url;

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

  public static function controls(): array {
    if (!\Drupal::currentUser()->hasPermission('preview site drafts')) return [];
    $draft = self::enabled();
    $controls = [
      '#type' => 'container',
      '#attributes' => ['class' => ['sc-editor-preview'], 'aria-label' => 'Editorial preview'],
      'status' => ['#markup' => $draft ? '<strong>Draft preview</strong> — latest saved changes' : '<strong>Live version</strong> — published content'],
      'switch' => ['#type' => 'link', '#title' => $draft ? t('View live version') : t('View draft version'),
        '#url' => Url::fromRoute('site_content.preview_mode', ['mode' => $draft ? 'live' : 'draft'], ['query' => ['destination' => \Drupal::service('redirect.destination')->get()]]),
        '#attributes' => ['class' => ['sc-preview-switch']]],
      '#attached' => ['library' => ['site_content/draft_preview']],
      '#cache' => ['max-age' => 0],
    ];
    $node = \Drupal::routeMatch()->getParameter('node');
    if ($node instanceof \Drupal\node\NodeInterface && $node->hasField('field_site_sections') && PagePublisher::canPublish($node, \Drupal::currentUser())) {
      $controls['publish_page'] = ['#type' => 'link', '#title' => t('Publish page and its components'), '#url' => Url::fromRoute('site_content.publish_page', ['node' => $node->id(), 'langcode' => Multilingual::language()->getId()]), '#attributes' => ['class' => ['sc-preview-switch']]];
    }
    return $controls;
  }
}

