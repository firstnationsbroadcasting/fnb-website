<?php

namespace Drupal\fnb_site;

use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/** Resolves the active local site prefix and its shared site definition. */
final class SiteContext {
  public function __construct(private RequestStack $requestStack, private ConfigFactoryInterface $configFactory) {}

  public function definitions(): array {
    $configured = $this->configFactory->get('fnb_site.settings')->get('sites');
    return is_array($configured) && $configured ? $configured : [
      'fnb' => ['label' => 'First Nations Broadcasting', 'path' => '/fnb'],
      'fnr' => ['label' => 'First Nations Radio', 'path' => '/fnr'],
      'darwinfm' => ['label' => 'DarwinFM', 'path' => '/darwinfm'],
    ];
  }

  public function currentId(): ?string {
    $request = $this->requestStack->getCurrentRequest();
    if (!$request) return NULL;
    if ($request->attributes->has('fnb_site_id')) return $request->attributes->get('fnb_site_id');
    $path = parse_url((string) $request->server->get('REQUEST_URI'), PHP_URL_PATH) ?: $request->getPathInfo();
    $path = '/' . ltrim($path, '/');
    foreach ($this->definitions() as $id => $definition) {
      $prefix = '/' . trim((string) ($definition['path'] ?? '/' . $id), '/');
      if ($path === $prefix || str_starts_with($path, $prefix . '/')) return $id;
    }
    return NULL;
  }

  public function current(): ?array {
    $id = $this->currentId();
    if ($id === NULL) return NULL;
    $definition = $this->definitions()[$id] ?? [];
    $definition['id'] = $id;
    $definition['path'] = '/' . trim((string) ($definition['path'] ?? '/' . $id), '/');
    return $definition;
  }

  public function setCurrent(string $id): void {
    $request = $this->requestStack->getCurrentRequest();
    if ($request && isset($this->definitions()[$id])) $request->attributes->set('fnb_site_id', $id);
  }

  public function prefixPath(string $path): string {
    $site = $this->current();
    if (!$site || $path === '' || !str_starts_with($path, '/')) return $path;
    if ($path === $site['path'] || str_starts_with($path, $site['path'] . '/')) return $path;
    foreach ($this->definitions() as $id => $definition) {
      $prefix = '/' . trim((string) ($definition['path'] ?? '/' . $id), '/');
      if ($path === $prefix || str_starts_with($path, $prefix . '/')) return $path;
    }
    if (preg_match('~^/(?:admin|user|core|modules|themes|sites|quickroll4|healthz\.php)(?:/|$)~', $path)) return $path;
    return $site['path'] . ($path === '/' ? '' : $path);
  }

  public function unprefixPath(string $path): string {
    foreach ($this->definitions() as $id => $definition) {
      $prefix = '/' . trim((string) ($definition['path'] ?? '/' . $id), '/');
      if ($path === $prefix) return '/';
      if (str_starts_with($path, $prefix . '/')) return substr($path, strlen($prefix));
    }
    return $path;
  }
}
