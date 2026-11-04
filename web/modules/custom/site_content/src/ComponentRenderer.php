<?php

namespace Drupal\site_content;

use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\file\FileInterface;
use Drupal\node\NodeInterface;

/** Renders normalized page, nested and shared content blocks. */
final class ComponentRenderer {

  /** Builds top-level components referenced by a page. */
  public static function forPage(NodeInterface $node): array {
    if (!$node->hasField('field_site_sections')) return [];
    $node = DraftPreview::resolve($node);
    return self::forReferences($node->get('field_site_sections'), TRUE);
  }

  /** Builds referenced block components, resolving draft revisions by language. */
  public static function forReferences(FieldItemListInterface $references, bool $page_roots = FALSE): array {
    $build = [];
    $ancestry = [];
    foreach ($references as $item) {
      $component = $item->entity;
      if (!$component instanceof BlockContentInterface && $item->target_id) {
        $component = \Drupal::entityTypeManager()->getStorage('block_content')->load($item->target_id);
      }
      if ($component instanceof BlockContentInterface) {
        $is_page_layout = $page_roots && $component->hasField('field_sc_layout') && $component->get('field_sc_layout')->value === 'container';
        $render = self::build($component, $ancestry, 0, NULL, $is_page_layout);
        if ($render) $build[] = $render;
      }
    }
    return $build;
  }

  /** Builds one shared header or footer component from state-backed identity. */
  public static function shared(string $region): array {
    if (!in_array($region, ['header', 'footer'], TRUE)) return [];
    $id = \Drupal::state()->get('site_content.' . $region . '_id');
    $component = $id ? \Drupal::entityTypeManager()->getStorage('block_content')->load($id) : NULL;
    if (!$component instanceof BlockContentInterface) return [];
    $ancestry = [];
    return self::build($component, $ancestry, 0, $region) ?: [];
  }

  private static function build(BlockContentInterface $component, array &$ancestry, int $depth, ?string $chrome = NULL, bool $suppress_edit = FALSE): ?array {
    if ($depth > 15) return NULL;
    $component = DraftPreview::resolve($component);
    $key = $component->id() . ':' . ($component->getRevisionId() ?? 'default');
    if (isset($ancestry[$key])) return NULL;
    $view_access = $component->access('view', NULL, TRUE);
    $preview_access = DraftPreview::enabled() && $component->access('update');
    if (!$view_access->isAllowed() && !$preview_access) return NULL;
    $ancestry[$key] = TRUE;

    $children = [];
    if ($component->hasField('field_sc_items')) {
      foreach ($component->get('field_sc_items') as $item) {
        $child = $item->entity;
        if (!$child instanceof BlockContentInterface && $item->target_id) {
          $child = \Drupal::entityTypeManager()->getStorage('block_content')->load($item->target_id);
        }
        if ($child instanceof BlockContentInterface) {
          $render = self::build($child, $ancestry, $depth + 1);
          if ($render) $children[] = $render;
        }
      }
    }

    $content = [];
    if ($component->hasField('field_sc_content') && !$component->get('field_sc_content')->isEmpty()) {
      $item = $component->get('field_sc_content')->first();
      $content = [
        '#type' => 'processed_text',
        '#text' => $item->value,
        '#format' => $item->format,
        '#langcode' => $component->language()->getId(),
      ];
    }

    $after_content = [];
    $side_content = [];
    $youtube_url = NULL;
    $text_position = 'left';
    if ($component->bundle() === 'site_youtube') {
      if ($component->hasField('field_yt_side_text') && !$component->get('field_yt_side_text')->isEmpty()) {
        $item = $component->get('field_yt_side_text')->first();
        $side_content = ['#type' => 'processed_text', '#text' => $item->value, '#format' => $item->format, '#langcode' => $component->language()->getId()];
      }
      if ($component->hasField('field_yt_text_position') && !$component->get('field_yt_text_position')->isEmpty()) {
        $candidate = $component->get('field_yt_text_position')->value;
        if (in_array($candidate, ['left', 'right', 'center'], TRUE)) $text_position = $candidate;
      }
      foreach (['field_yt_above' => 'above', 'field_yt_below' => 'below'] as $field_name => $position) {
        if ($component->hasField($field_name) && !$component->get($field_name)->isEmpty()) {
          $item = $component->get($field_name)->first();
          $text = ['#type' => 'processed_text', '#text' => $item->value, '#format' => $item->format, '#langcode' => $component->language()->getId()];
          if ($position === 'above') $content = $text;
          else $after_content = $text;
        }
      }
      $youtube_url = self::youtubeEmbedUrl($component->get('field_yt_url')->uri ?? '');
    }

    $background_url = NULL;
    $background_file = NULL;
    if ($component->hasField('field_sc_background') && !$component->get('field_sc_background')->isEmpty()) {
      $background_file = $component->get('field_sc_background')->entity;
      if ($background_file instanceof FileInterface) {
        $background_url = \Drupal::service('file_url_generator')->generateString($background_file->getFileUri());
      }
    }

    $layout = $component->hasField('field_sc_layout') && !$component->get('field_sc_layout')->isEmpty() ? $component->get('field_sc_layout')->value : 'default';
    $width = $component->hasField('field_sc_width') && !$component->get('field_sc_width')->isEmpty() ? $component->get('field_sc_width')->value : '100';
    $edit_url = NULL;
    $update_access = $component->access('update', NULL, TRUE);
    if ($update_access->isAllowed() && !$suppress_edit) {
      $edit_url = $component->toUrl('edit-form', ['query' => ['destination' => \Drupal::service('redirect.destination')->get()]])->toString();
    }

    $cache = CacheableMetadata::createFromObject($component);
    $cache->addCacheableDependency($view_access)->addCacheableDependency($update_access);
    $cache->addCacheContexts(['user.permissions', 'languages:language_content']);
    if ($background_file) $cache->addCacheableDependency($background_file);
    if (DraftPreview::enabled()) $cache->setCacheMaxAge(0);

    $build = [
      '#theme' => 'site_content_component',
      '#content' => $content,
      '#after_content' => $after_content,
      '#side_content' => $side_content,
      '#text_position' => $text_position,
      '#components' => $children,
      '#layout' => $layout,
      '#width' => $width,
      '#youtube_url' => $youtube_url,
      '#background_url' => $background_url,
      '#label' => $chrome ? 'Edit site-wide ' . $chrome : 'Edit content block',
      '#edit_url' => $edit_url,
      '#chrome' => $chrome,
      '#logged_in' => \Drupal::currentUser()->isAuthenticated(),
      '#cache' => $cache->getCacheContexts() ? ['contexts' => $cache->getCacheContexts()] : [],
    ];
    $cache->applyTo($build);
    unset($ancestry[$key]);
    return $build;
  }

  /** Accepts regular YouTube watch/share/live URLs and returns a safe embed URL. */
  private static function youtubeEmbedUrl(string $url): ?string {
    $parts = parse_url(trim($url));
    if (!$parts || !in_array(strtolower($parts['host'] ?? ''), ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtube-nocookie.com', 'youtube-nocookie.com'], TRUE)) return NULL;
    $id = '';
    if (str_contains(strtolower($parts['host'] ?? ''), 'youtu.be')) {
      $id = trim((string) ($parts['path'] ?? ''), '/');
    }
    else {
      parse_str($parts['query'] ?? '', $query);
      $id = (string) ($query['v'] ?? '');
      if (!$id && preg_match('~/(?:embed|shorts|live)/([^/?]+)~', $parts['path'] ?? '', $matches)) $id = $matches[1];
    }
    return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? 'https://www.youtube-nocookie.com/embed/' . $id : NULL;
  }

}
