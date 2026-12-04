<?php

namespace Drupal\fnb_site\PathProcessor;

use Drupal\Core\PathProcessor\InboundPathProcessorInterface;
use Drupal\fnb_site\SiteContext;
use Symfony\Component\HttpFoundation\Request;

final class SitePathProcessorInbound implements InboundPathProcessorInterface {
  public function __construct(private SiteContext $context) {}

  public function processInbound($path, Request $request) {
    $unprefixed = $this->context->unprefixPath($path);
    if ($unprefixed !== $path) {
      foreach ($this->context->definitions() as $id => $definition) {
        $prefix = '/' . trim((string) ($definition['path'] ?? '/' . $id), '/');
        if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
          $this->context->setCurrent($id);
          // A multisite page may share a friendly alias with an FNB page.
          // Resolve these URLs directly to their site-scoped nodes instead of
          // letting the global alias table select another site's page.
          $scoped_path = rtrim($this->context->unprefixPath($path), '/') ?: '/';
          $scoped_pages = [
            'darwinfm' => ['sponsorship', 'contact'],
            'fnr' => ['first-nations-radio', 'about', 'sponsorship', 'contact'],
          ];
          if (in_array($scoped_path, array_map(static fn($slug) => '/' . $slug, $scoped_pages[$id] ?? []), TRUE)) {
            $slug = substr($scoped_path, 1);
            $page_id = \Drupal::state()->get('fnb_site.page_ids.' . $id . '.' . $slug);
            $page = $page_id ? \Drupal\node\Entity\Node::load($page_id) : NULL;
            if ($page && $page->bundle() === 'fnb_page' && $page->hasField('field_site_id') && $page->get('field_site_id')->value === $id) {
              return '/node/' . $page_id;
            }
          }
          if ($unprefixed === '/' && in_array($id, ['fnr', 'darwinfm'], TRUE)) {
            $page_id = \Drupal::state()->get('fnb_site.site_page_ids.' . $id);
            $page = $page_id ? \Drupal\node\Entity\Node::load($page_id) : NULL;
            if ($page && $page->bundle() === 'fnb_page' && $page->hasField('field_site_id') && $page->get('field_site_id')->value === $id) {
              return '/node/' . $page_id;
            }
          }
          break;
        }
      }
    }
    return $unprefixed;
  }
}
