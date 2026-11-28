<?php
namespace Drupal\site_content;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Url;

/** Shared language selection for content, links, previews and static exports. */
final class Multilingual {
  public static function language(): LanguageInterface {
    return \Drupal::languageManager()->getCurrentLanguage(LanguageInterface::TYPE_CONTENT);
  }

  public static function resolve(ContentEntityInterface $entity): ContentEntityInterface {
    $langcode = self::language()->getId();
    $default = \Drupal::languageManager()->getDefaultLanguage()->getId();
    $base = $entity->getUntranslated();
    // Revision lookup must be per translation: another language may have a newer draft.
    if (DraftPreview::enabled() && !$entity->isNew() && $base->access('update') && $entity->hasField('moderation_state')) {
      $storage = \Drupal::entityTypeManager()->getStorage($entity->getEntityTypeId());
      $id = $storage->getLatestTranslationAffectedRevisionId($entity->id(), $langcode);
      if ($id && ($latest = $storage->loadRevision($id)) && $latest->hasTranslation($langcode)) {
        $translation = $latest->getTranslation($langcode);
        if ($translation->access('update')) return $translation;
      }
    }
    if ($base->hasTranslation($langcode)) {
      $translation = $base->getTranslation($langcode);
      if (!$translation->hasField('status') || $translation->isPublished()) return $translation;
    }
    // The configured default language is the deliberate fallback; never expose an unpublished translation.
    return $base->hasTranslation($default) ? $base->getTranslation($default) : $base;
  }

  public static function url(Url $url, ?LanguageInterface $language = NULL): string {
    $url = clone $url;
    if (!$url->isExternal()) $url->setOption('language', $language ?? self::language());
    return $url->toString();
  }

  public static function path(string $path, ?LanguageInterface $language = NULL): string {
    if (!str_starts_with($path, '/') || str_starts_with($path, '//')) return $path;
    return self::url(Url::fromUserInput($path), $language);
  }

  public static function markup(string $html): string {
    return preg_replace_callback('~href=([\'"])(/[^\'"]*)\1~i', static function ($match) {
      $path = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
      return 'href=' . $match[1] . htmlspecialchars(self::path($path), ENT_QUOTES, 'UTF-8') . $match[1];
    }, $html);
  }

  public static function nodeUrl(\Drupal\node\NodeInterface $node, LanguageInterface $language): string {
    $front = \Drupal::config('system.site')->get('page.front');
    // The front page setting may hold the internal path or one of its aliases.
    $aliases = \Drupal::service('path_alias.manager');
    $is_front = FALSE;
    foreach ([$language->getId(), \Drupal::languageManager()->getDefaultLanguage()->getId()] as $langcode) {
      $is_front = $is_front || $aliases->getPathByAlias((string) $front, $langcode) === '/node/'.$node->id();
    }
    $url = $is_front ? Url::fromRoute('<front>') : $node->toUrl('canonical');
    return self::url($url, $language);
  }

  /** Same-page language links, with the default language first and no browser-language redirect. */
  public static function selector(): array {
    $manager = \Drupal::languageManager();
    $languages = $manager->getLanguages();
    if (count($languages) < 2) return [];
    $default = $manager->getDefaultLanguage()->getId();
    $languages = array_replace(array_intersect_key($languages, [$default => TRUE]), $languages);
    $node = \Drupal::routeMatch()->getParameter('node');
    $links = [];
    foreach ($languages as $id => $language) {
      if ($node instanceof \Drupal\node\NodeInterface && !\Drupal::currentUser()->hasPermission('preview site drafts')) {
        $published = \Drupal::entityTypeManager()->getStorage('node')->load($node->id());
        if (!$published->hasTranslation($id) || !$published->getTranslation($id)->isPublished()) continue;
      }
      $url = $node instanceof \Drupal\node\NodeInterface ? self::nodeUrl($node, $language) : self::url(Url::fromRoute('<front>'), $language);
      $links[] = ['id' => $id, 'label' => $language->getName(), 'url' => $url, 'current' => $id === self::language()->getId(), 'direction' => $language->getDirection()];
    }
    if(count($links)<2) return [];
    return ['current' => self::language()->getName(), 'links' => $links];
  }
}
