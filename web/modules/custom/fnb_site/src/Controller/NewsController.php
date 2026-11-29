<?php

namespace Drupal\fnb_site\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\block_content\BlockContentInterface;
use Drupal\site_content\DraftPreview;
use Symfony\Component\HttpFoundation\Request;

final class NewsController extends ControllerBase {

  public function listing(Request $request, bool $show_heading, BlockContentInterface $component): array {
    $query = trim((string) $request->query->get('q', ''));
    $preview = DraftPreview::enabled();
    $site_id = \Drupal::service('fnb_site.context')->currentId() ?: 'fnb';
    $timezone = new \DateTimeZone(\Drupal::config('system.date')->get('timezone.default') ?: date_default_timezone_get());
    $now = (new \DateTimeImmutable('@' . \Drupal::time()->getCurrentTime()))->setTimezone($timezone);
    $today = $now->format('Y-m-d');
    $cache = new CacheableMetadata();
    $cache->addCacheableDependency($component)->addCacheTags(['config:fnb_site.settings', 'block_content_list']);
    $cache->addCacheContexts(['url.query_args:q', 'user.permissions', 'fnb_site']);
    $items = [];
    $news_storage = \Drupal::entityTypeManager()->getStorage('block_content');
    $news_ids = $news_storage->getQuery()->accessCheck(FALSE)->condition('type', 'site_news_item')->execute();
    foreach ($news_storage->loadMultiple($news_ids) as $news) {
      if (!$news instanceof BlockContentInterface || $news->bundle() !== 'site_news_item') continue;
      $news = DraftPreview::resolve($news);
      $view_access = $news->access('view', NULL, TRUE);
      $update_access = $news->access('update', NULL, TRUE);
      $cache->addCacheableDependency($news)->addCacheableDependency($view_access)->addCacheableDependency($update_access);
      $news_site_id = $news->hasField('field_site_id') ? (string) $news->get('field_site_id')->value : '';
      if ($news_site_id !== $site_id && !($news_site_id === '' && $site_id === 'fnb')) continue;
      $expiration = $news->hasField('field_news_expiration') ? (string) $news->get('field_news_expiration')->value : '';
      if ($expiration !== '' && $expiration < $today) continue;
      if (!$view_access->isAllowed() && !($preview && $update_access->isAllowed())) continue;
      if (!$preview && !$news->isPublished()) continue;
      $body = $news->get('field_news_body')->first();
      $body_value = (string) ($body->value ?? '');
      $search_text = mb_strtolower($news->label() . ' ' . strip_tags($body_value));
      if ($query !== '' && !str_contains($search_text, mb_strtolower($query))) continue;
      $image = $news->get('field_news_image')->entity;
      $news_date = $news->get('field_news_date')->value ?: date('Y-m-d', $news->getCreatedTime());
      $date = DrupalDateTime::createFromFormat('Y-m-d', $news_date);
      $youtube = trim((string) $news->get('field_news_youtube')->value);
      $youtube_embed = $this->youtubeEmbedUrl($youtube);
      $audio = $news->get('field_news_audio')->first();
      $items[] = [
        'id' => $news->id(),
        'heading' => $news->label(),
        'search_text' => $search_text,
        'date' => $date ? $date->format('j F Y') : $news_date,
        'expiration' => $expiration,
        'image' => $image ? \Drupal::service('file_url_generator')->generateString($image->getFileUri()) : NULL,
        'image_alt' => $image ? ($news->field_news_image->alt ?: $news->label()) : '',
        'youtube' => $youtube_embed,
        'image_position' => $news->get('field_news_image_position')->value ?: 'center',
        'youtube_position' => $news->get('field_news_youtube_position')->value ?: 'center',
        'audio' => $audio ? $audio->uri : NULL,
        'body' => ['#type' => 'processed_text', '#text' => $body_value, '#format' => $body->format ?? 'fnb_editorial', '#langcode' => $news->language()->getId()],
        'edit_url' => $update_access->isAllowed() ? $news->toUrl('edit-form')->toString() : NULL,
        '_sort_date' => $news_date,
      ];
    }
    usort($items, static fn(array $a, array $b): int => [$b['_sort_date'], $b['id']] <=> [$a['_sort_date'], $a['id']]);
    foreach ($items as &$item) unset($item['_sort_date']);
    unset($item);
    $settings = \Drupal::config('fnb_site.settings');
    $intro = $settings->get('news_page.intro') ?: [];
    $sidebar = [
      'intro' => trim((string) ($intro['value'] ?? '')) !== '' ? ['#type' => 'processed_text', '#text' => $intro['value'], '#format' => $intro['format'] ?? 'fnb_editorial'] : NULL,
      'embed_url' => trim((string) $settings->get('news_page.embed_url')),
      'audio_url' => trim((string) $settings->get('news_page.audio_url')),
      'audio_items' => array_values(array_filter((array) $settings->get('news_page.audio_items'), static fn($item) => !empty($item['label']) && !empty($item['url']))),
    ];
    if (!$sidebar['audio_items'] && $sidebar['audio_url'] !== '') $sidebar['audio_items'] = [['label' => 'Audio', 'url' => $sidebar['audio_url']]];
    if (!$sidebar['intro'] && $sidebar['embed_url'] === '' && !$sidebar['audio_items']) $sidebar = [];
    $edit_url = $this->currentUser()->hasPermission('administer site configuration')
      ? \Drupal\Core\Url::fromRoute('fnb_site.news_settings', [], ['query' => ['destination' => '/fnb/news']])->toString()
      : NULL;
    $add_url = $this->currentUser()->hasPermission('create site_news_item block content')
      ? \Drupal\Core\Url::fromRoute('entity.block_content.add_form', ['block_content_type' => 'site_news_item'], ['query' => ['destination' => '/fnb/news']])->toString()
      : NULL;
    $delete_expired_url = $this->currentUser()->hasPermission('delete any site_news_item block content')
      ? \Drupal\Core\Url::fromRoute('fnb_site.delete_expired_news')->toString()
      : NULL;
    $seconds_to_midnight = max(1, $now->modify('tomorrow')->setTime(0, 0)->getTimestamp() - $now->getTimestamp());
    $cache->setCacheMaxAge($seconds_to_midnight);
    $build = [
      '#theme' => 'fnb_news_listing', '#items' => $items, '#query' => $query, '#sidebar' => $sidebar, '#edit_url' => $edit_url, '#add_url' => $add_url, '#delete_expired_url' => $delete_expired_url, '#site_timezone' => $timezone->getName(), '#show_heading' => $show_heading,
      '#attached' => ['library' => ['fnb/news']],
    ];
    if ($preview) $cache->setCacheMaxAge(0);
    $cache->applyTo($build);
    return $build;
  }

  private function youtubeEmbedUrl(string $url): ?string {
    if ($url === '') return NULL;
    $parts = parse_url($url);
    $host = strtolower($parts['host'] ?? '');
    $id = NULL;
    if ($host === 'youtu.be') $id = trim($parts['path'] ?? '', '/');
    elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], TRUE)) {
      $query = [];
      if (($parts['path'] ?? '') === '/watch') parse_str($parts['query'] ?? '', $query);
      $id = $query['v'] ?? NULL;
      if (!$id && preg_match('~^/(?:embed|shorts)/([A-Za-z0-9_-]{11})~', $parts['path'] ?? '', $match)) $id = $match[1];
    }
    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? 'https://www.youtube-nocookie.com/embed/' . $id : NULL;
  }
}
