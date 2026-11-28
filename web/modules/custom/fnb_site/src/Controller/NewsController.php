<?php

namespace Drupal\fnb_site\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\site_content\DraftPreview;
use Symfony\Component\HttpFoundation\Request;

final class NewsController extends ControllerBase {

  public function listing(Request $request): array {
    $query = trim((string) $request->query->get('q', ''));
    $preview = DraftPreview::enabled();
    $storage = $this->entityTypeManager()->getStorage('node');
    $entity_query = $storage->getQuery()
      ->accessCheck(TRUE)->condition('type', 'fnb_news');
    // In a draft preview session editors may inspect unpublished news as well
    // as the published items. The normal public listing remains published-only.
    if (!$preview) $entity_query->condition('status', 1);
    $ids = $entity_query
      ->sort('field_news_date.value', 'DESC')->sort('created', 'DESC')->execute();
    $nodes = $storage->loadMultiple($ids);
    $items = [];
    foreach ($nodes as $node) {
      $node = DraftPreview::resolve($node);
      if (!$preview && !$node->isPublished()) continue;
      if ($query !== '' && !str_contains(mb_strtolower($node->label() . ' ' . strip_tags((string) $node->body->value)), mb_strtolower($query))) continue;
      $image = $node->get('field_news_image')->entity;
      $news_date = $node->get('field_news_date')->value ?: date('Y-m-d', $node->getCreatedTime());
      $date = DrupalDateTime::createFromFormat('Y-m-d', $news_date);
      $youtube = trim((string) $node->get('field_news_youtube')->value);
      $youtube_embed = $this->youtubeEmbedUrl($youtube);
      $audio = $node->get('field_news_audio')->first();
      $items[] = [
        'id' => $node->id(),
        'heading' => $node->label(),
        'search_text' => mb_strtolower($node->label() . ' ' . strip_tags((string) $node->body->value)),
        'date' => $date ? $date->format('j F Y') : $news_date,
        'image' => $image ? \Drupal::service('file_url_generator')->generateString($image->getFileUri()) : NULL,
        'image_alt' => $image ? ($node->field_news_image->alt ?: $node->label()) : '',
        'youtube' => $youtube_embed,
        'image_position' => $node->get('field_news_image_position')->value ?: 'center',
        'youtube_position' => $node->get('field_news_youtube_position')->value ?: 'center',
        'audio' => $audio ? $audio->uri : NULL,
        'body' => ['#type' => 'processed_text', '#text' => $node->body->value, '#format' => $node->body->format, '#langcode' => $node->language()->getId()],
        'edit_url' => $node->access('update') ? $node->toUrl('edit-form')->toString() : NULL,
      ];
    }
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
      ? \Drupal\Core\Url::fromRoute('fnb_site.news_settings', [], ['query' => ['destination' => '/news']])->toString()
      : NULL;
    return [
      '#theme' => 'fnb_news_listing', '#items' => $items, '#query' => $query, '#sidebar' => $sidebar, '#edit_url' => $edit_url,
      '#attached' => ['library' => ['fnb/news']],
      '#cache' => ['max-age' => $preview ? 0 : -1, 'tags' => ['node_list', 'node_list:fnb_news', 'config:fnb_site.settings'], 'contexts' => ['url.query_args:q', 'user.permissions']],
    ];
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
