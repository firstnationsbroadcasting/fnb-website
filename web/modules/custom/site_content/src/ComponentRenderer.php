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
        if (!self::belongsToCurrentSite($component)) continue;
        $is_page_layout = $page_roots && str_ends_with($component->label(), ' — page layout') && $component->hasField('field_sc_layout') && $component->get('field_sc_layout')->value === 'container';
        $render = self::build($component, $ancestry, 0, NULL, $is_page_layout);
        if ($render) $build[] = $render;
      }
    }
    return $build;
  }

  /** Builds one shared header or footer component from state-backed identity. */
  public static function shared(string $region): array {
    if (!in_array($region, ['header', 'footer'], TRUE)) return [];
    $site_id = \Drupal::service('fnb_site.context')->currentId() ?: 'fnb';
    $ids = \Drupal::state()->get('site_content.' . $region . '_ids', []);
    $id = $ids[$site_id] ?? \Drupal::state()->get('site_content.' . $region . '_id');
    $component = $id ? \Drupal::entityTypeManager()->getStorage('block_content')->load($id) : NULL;
    if (!$component instanceof BlockContentInterface) return [];
    $ancestry = [];
    return self::build($component, $ancestry, 0, $region) ?: [];
  }

  private static function belongsToCurrentSite(BlockContentInterface $component): bool {
    if ($component->hasField('field_sc_layout') && $component->get('field_sc_layout')->value === 'news_listing') return TRUE;
    if (!$component->hasField('field_site_id') || $component->get('field_site_id')->isEmpty()) return TRUE;
    $current = \Drupal::service('fnb_site.context')->currentId() ?: 'fnb';
    return $component->get('field_site_id')->value === $current;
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
      $news_listing = $component->hasField('field_sc_layout') && $component->get('field_sc_layout')->value === 'news_listing';
      foreach ($component->get('field_sc_items') as $item) {
        $child = $item->entity;
        if (!$child instanceof BlockContentInterface && $item->target_id) {
          $child = \Drupal::entityTypeManager()->getStorage('block_content')->load($item->target_id);
        }
        if ($child instanceof BlockContentInterface) {
          if ($news_listing && $child->bundle() === 'site_news_item') continue;
          if (!self::belongsToCurrentSite($child)) continue;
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

    if ($component->bundle() === 'site_photo' && ($photo = $component->field_photo_image->first()) && $photo->entity) {
      $size = $component->hasField('field_photo_size') ? $component->get('field_photo_size')->value : NULL;
      $action = $component->field_photo_action->value ?? 'none';
      $link = $component->field_photo_link->first();
      $content = ['#theme' => 'site_photo', '#size' => max(1, min(100, (int) ($size ?? 100))), '#photo' => ['#theme'=>'image', '#uri'=>$photo->entity->getFileUri(), '#alt'=>$photo->alt], '#copy'=>$content, '#position'=>$component->field_photo_position->value ?: 'left', '#zoom' => $action === 'zoom', '#link_url' => $action === 'link' && $link ? $link->getUrl() : NULL];
      CacheableMetadata::createFromObject($photo->entity)->applyTo($content);
    }
    if ($chrome === 'footer' && $component->bundle() === 'site_footer') {
      $phone = (string) $component->field_footer_phone->value;
      $content = [
        '#theme' => 'site_footer_details',
        '#email' => $component->field_footer_email->value,
        '#phone' => $phone,
        '#phone_uri' => preg_replace('/[^+0-9]/', '', $phone),
        '#address' => $component->field_footer_address->value,
      ];
      foreach (['field_footer_social' => '#social', 'field_footer_links' => '#links'] as $field => $key_name) {
        foreach ($component->get($field) as $item) {
          $content[$key_name][] = ['#type' => 'link', '#title' => $item->title, '#url' => $item->getUrl()];
        }
      }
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
    if ($layout === 'radio_player') {
      $content = fnb_site_live_player($component, $content);
    }
    elseif ($layout === 'news_listing') {
      $content = (new \Drupal\fnb_site\Controller\NewsController())->listing(\Drupal::request(), FALSE, $component);
    }
    $width = $component->hasField('field_sc_width') && !$component->get('field_sc_width')->isEmpty() ? $component->get('field_sc_width')->value : '100';
    $edit_url = NULL;
    $update_access = $component->access('update', NULL, TRUE);
    if ($update_access->isAllowed() && !$suppress_edit) {
      $edit_url = $component->toUrl('edit-form', ['query' => ['destination' => \Drupal::service('redirect.destination')->get()]])->toString();
    }

    $cache = CacheableMetadata::createFromObject($component);
    $cache->addCacheableDependency($view_access)->addCacheableDependency($update_access);
    $cache->addCacheableDependency(\Drupal::config('fnb_site.settings'));
    $cache->addCacheContexts(['user.permissions', 'languages:language_content', 'fnb_site']);
    if ($background_file) $cache->addCacheableDependency($background_file);
    if (DraftPreview::enabled()) $cache->setCacheMaxAge(0);

    $build = [
      '#theme' => 'site_content_component',
      '#content' => $chrome === 'header' ? self::headerContent($component) : $content,
      '#after_content' => $after_content,
      '#side_content' => $side_content,
      '#text_position' => $text_position,
      '#components' => $children,
      '#layout' => $layout,
      '#width' => $width,
      '#tone' => $component->hasField('field_sc_tone') ? (string) $component->get('field_sc_tone')->value : '',
      '#youtube_url' => $youtube_url,
      '#background_url' => $background_url,
      '#background_transparency' => $background_url ? ($component->field_bg_transparency->value ?? 84) : 84,
      '#label' => $chrome ? 'Edit site-wide ' . $chrome : 'Edit content block',
      '#edit_url' => $edit_url,
      '#chrome' => $chrome,
      '#site_id' => \Drupal::service('fnb_site.context')->currentId() ?: 'fnb',
      '#palette' => function_exists('fnb_site_current_palette') ? fnb_site_current_palette() : 'current',
      '#copyright' => $chrome === 'footer' && $component->hasField('field_footer_copyright') ? $component->field_footer_copyright->value : '',
      '#logged_in' => \Drupal::currentUser()->isAuthenticated(),
      '#cache' => $cache->getCacheContexts() ? ['contexts' => $cache->getCacheContexts()] : [],
    ];
    $cache->applyTo($build);
    unset($ancestry[$key]);
    return $build;
  }

  private static function headerContent(BlockContentInterface $header): array {
    $build = [];
    $image = $header->get('field_header_logo')->first();
    if ($image && $image->entity) {
      $logo = ['#theme' => 'image', '#uri' => $image->entity->getFileUri(), '#alt' => $image->alt];
      $url = $header->get('field_header_url')->first();
      $build['brand'] = $url ? ['#type' => 'link', '#title' => $logo, '#url' => $url->getUrl(), '#attributes' => ['class' => ['brand']]] : ['#type' => 'container', '#attributes' => ['class' => ['brand']], 'image' => $logo];
      CacheableMetadata::createFromObject($image->entity)->applyTo($build['brand']);
    }
    $build['nav'] = ['#type' => 'html_tag', '#tag' => 'nav', '#attributes' => ['id' => 'main-nav', 'aria-label' => 'Main navigation']];
    foreach ($header->get('field_header_menu') as $item) {
      $url = $item->getUrl();
      $url->setOption('attributes', ($item->options['attributes']['target'] ?? '') === '_blank' ? ['target' => '_blank', 'rel' => 'noopener noreferrer'] : []);
      $build['nav'][] = ['#type' => 'link', '#title' => $item->title, '#url' => $url];
    }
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
