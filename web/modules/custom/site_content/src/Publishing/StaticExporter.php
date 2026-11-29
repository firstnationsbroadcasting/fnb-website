<?php
namespace Drupal\site_content\Publishing;

use Drupal\Core\Session\AnonymousUserSession;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;

/** Exports anonymous published pages and their referenced public assets. */
final class StaticExporter {
  private array $pages = [];
  private array $assets = [];
  private array $hosts = [];
  private int $bytes = 0;
  private array $warnings = [];
  private array $alternates = [];
  public function __construct(private array $settings, private string $output) {
    foreach ([$settings['site']['public_url'], $settings['site']['source_url'], 'http://' . $settings['site']['source_host']] as $url) $this->hosts[] = parse_url($url, PHP_URL_HOST);
  }
  private function inventory(): array {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $storage->resetCache();
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('status', 1)->sort('nid')->execute();
    $result = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      if (!$node->isPublished() || !$node->access('view', new AnonymousUserSession())) continue;
      $translations=[];
      foreach($node->getTranslationLanguages() as $code=>$language) {
        $translation=$node->getTranslation($code);
        if($translation->isPublished() && $translation->access('view',new AnonymousUserSession())) $translations[$code]=$translation->toArray();
      }
      $result[$node->id()]=$translations;
    }
    // Shared component and configuration changes also invalidate an in-progress export.
    $db = \Drupal::database();
    $blocks = $db->select('block_content_field_data', 'b')->fields('b')->orderBy('id')->execute()->fetchAll();
    $config = $db->select('config', 'c')->fields('c')->orderBy('collection')->orderBy('name')->execute()->fetchAll();
    return [$result, hash('sha256', serialize([$result, $blocks, $config]))];
  }
  private function canonicalPath($node, $language): string {
    $url = \Drupal\site_content\Multilingual::url($node->toUrl('canonical'), $language);
    return rtrim(parse_url($url, PHP_URL_PATH) ?: '/', '/') ?: '/';
  }
  public function run(): array {
    [$nodes, $snapshot] = $this->inventory();
    $languages=\Drupal::languageManager()->getLanguages();
    $default=\Drupal::languageManager()->getDefaultLanguage()->getId();
    foreach ($nodes as $id => $translations) {
      $node=\Drupal::entityTypeManager()->getStorage('node')->load($id);
      $links=[];
      foreach($languages as $code=>$language) {
        if(!isset($translations[$code])) continue;
        $url=\Drupal\site_content\Multilingual::nodeUrl($node,$language);
        $path=parse_url($url,PHP_URL_PATH) ?: '/';
        $target=rtrim($path,'/') . '/';
        $links[$code]=$target;
        $this->pages[rtrim($path,'/') ?: '/']=$target;
        // Menus and body links use the alias, including for the front page.
        $this->pages[$this->canonicalPath($node, $language)]=$target;
        $prefix=\Drupal::config('language.negotiation')->get('url.prefixes.'.$code) ?: '';
        $this->pages[($prefix ? '/'.$prefix : '').'/node/'.$id]=$target;
        // Each editorial site also exposes its scoped entity routes, such as
        // /fnb/node/9. Map those to the same exported page as the base route.
        if ($node->hasField('field_site_id') && !$node->get('field_site_id')->isEmpty()) {
          $site_id = $node->get('field_site_id')->value;
          $site = (\Drupal::config('fnb_site.settings')->get('sites') ?: [])[$site_id] ?? NULL;
          $site_path = is_array($site) ? rtrim((string) ($site['path'] ?? ''), '/') : '';
          if ($site_path !== '') {
            $this->pages[$site_path.'/node/'.$id]=$target;
            $canonical_path = $this->canonicalPath($node, $language);
            if ($canonical_path !== $site_path && !str_starts_with($canonical_path, $site_path.'/')) {
              $this->pages[$site_path.($canonical_path === '/' ? '' : $canonical_path)]=$target;
            }
          }
        }
      }
      // A partially translated site must not export links to missing language
      // pages. Map those paths back to the published default language without exporting drafts.
      if(isset($links[$default])) foreach($languages as $code=>$language) {
        if(isset($links[$code]))continue;
        $fallback=\Drupal\site_content\Multilingual::nodeUrl($node,$language);
        $this->pages[rtrim(parse_url($fallback,PHP_URL_PATH) ?: '/', '/') ?: '/']=$links[$default];
        $this->pages[$this->canonicalPath($node, $language)]=$links[$default];
        $prefix=\Drupal::config('language.negotiation')->get('url.prefixes.'.$code) ?: '';
        $this->pages[($prefix ? '/'.$prefix : '').'/node/'.$id]=$links[$default];
      }
      foreach($links as $target) $this->alternates[$target]=$links;
    }
    // Keep the News path stable in static output even if alias discovery
    // changes; /news is now an editable page containing a News component.
    $this->pages['/news'] = '/news/';
    $targets = array_values(array_unique($this->pages));
    if (!in_array('/', $targets, TRUE) || count($targets) < $this->settings['publish']['minimum_pages'] || count($targets) > $this->settings['publish']['maximum_pages']) throw new \RuntimeException('Published page count or front page failed validation.');
    foreach ($targets as $path) {
      $html = $this->fetch($path, TRUE);
      $this->save($path . 'index.html', $this->html($html, $path));
    }
    if ($snapshot !== $this->inventory()[1]) throw new \RuntimeException('Content changed during export. Run the export again.');
    $base = $this->settings['site']['public_url'];
    $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">';
    foreach ($targets as $path) {
      $xml .= '<url><loc>' . htmlspecialchars($base . $path, ENT_XML1) . '</loc>';
      foreach($this->alternates[$path] ?? [] as $code=>$target) $xml.='<xhtml:link rel="alternate" hreflang="'.htmlspecialchars($code,ENT_XML1).'" href="'.htmlspecialchars($base.$target,ENT_XML1).'"/>';
      $xml.='</url>';
    }
    $this->save('/sitemap.xml', $xml . '</urlset>');
    $this->save('/robots.txt', "User-agent: *\nAllow: /\nSitemap: $base/sitemap.xml\n");
    $this->save('/404.html', '<!doctype html><html lang="en"><meta charset="utf-8"><title>Page not found</title><h1>Page not found</h1><a href="/">Return home</a></html>');
    return ['pages'=>count($targets), 'assets'=>count($this->assets), 'bytes'=>$this->bytes, 'warnings'=>array_values($this->warnings)];
  }
  private function fetch(string $path, bool $html = FALSE): string {
    try {
      $response = \Drupal::httpClient()->get($this->settings['site']['source_url'] . $path, ['headers'=>['Host'=>$this->settings['site']['source_host'], 'User-Agent'=>'SiteStaticPublisher/1.0'], 'allow_redirects'=>FALSE, 'http_errors'=>FALSE, 'timeout'=>60, 'cookies'=>FALSE, 'stream'=>TRUE]);
      if ($response->getStatusCode() !== 200) throw new \RuntimeException();
      $type = strtolower($response->getHeaderLine('Content-Type'));
      if ($html && !str_contains($type, 'text/html')) throw new \RuntimeException();
      if (!$html && str_contains($type, 'text/html')) throw new \RuntimeException();
      $data = '';
      $stream = $response->getBody();
      while (!$stream->eof()) {
        $data .= $stream->read(65536);
        if (strlen($data) > 64 * 1024 * 1024) throw new \RuntimeException();
      }
      $this->bytes += strlen($data);
      if ($this->bytes > 1024 * 1024 * 1024) throw new \RuntimeException();
      return $data;
    } catch (\Throwable $e) { throw new \RuntimeException('Could not export public resource: ' . strtok($path, '?')); }
  }
  private function save(string $path, string $data): void {
    if (str_contains($path, '..') || str_contains($path, "\0") || str_contains($path, '\\')) throw new \RuntimeException('Unsafe export path.');
    $file = $this->output . '/' . ltrim($path, '/');
    if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0700, TRUE)) throw new \RuntimeException('Cannot create export folder.');
    if (file_put_contents($file, $data) === FALSE) throw new \RuntimeException('Cannot write export file.');
  }
  private function url(string $value, string $base, bool $asset = FALSE, ?string $outputBase = NULL, bool $rootRelative = FALSE): string {
    $value = trim($value);
    if ($value === '' || $value[0] === '#' || preg_match('~^(?:data|mailto|tel|blob):~i', $value)) return $value;
    if (preg_match('~^(?:javascript|file):~i', $value)) return '#';
    $uri = UriResolver::resolve(new Uri($this->settings['site']['source_url'] . $base), new Uri($value));
    if (!in_array($uri->getHost(), $this->hosts, TRUE)) return $value;
    $path = $uri->getPath() ?: '/';
    $decoded = rawurldecode($path);
    if (str_starts_with($decoded, '/vendor/') || preg_match('~(?:^|/)(?:\.|\.\.|\.git|\.secrets|backups)(?:/|$)|[\x00-\x1f\\\\]~', $decoded)) throw new \RuntimeException('Unsafe local resource path: ' . $path);
    $key = rtrim($path, '/') ?: '/';
    if (!$asset && isset($this->pages[$key])) return $this->pages[$key] . ($uri->getFragment() !== '' ? '#' . $uri->getFragment() : '');
    if (preg_match('~^/(?:[a-z]{2,3}(?:-[a-z0-9]+)?/)?(?:admin|user|healthz\.php|update\.php|core/install\.php)(?:/|$)~', $path)) return '#';
    $extension = strtolower(pathinfo($decoded, PATHINFO_EXTENSION));
    if (!$asset && $extension === '') {
      // Preserve pre-existing missing links rather than inventing replacement content.
      $this->warnings[$path] = 'Unresolved page link (also absent from published nodes): ' . $path;
      return $path . ($uri->getFragment() !== '' ? '#' . $uri->getFragment() : '');
    }
    if (!in_array($extension, ['css','js','png','jpg','jpeg','gif','svg','webp','avif','ico','woff','woff2','ttf','eot','otf','pdf','mp4','webm','mp3','ogg','wav','json','txt','xml'], TRUE)) throw new \RuntimeException('Unresolved internal link: ' . $path);
    $request = $path . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');
    if (!isset($this->assets[$request])) {
      if (count($this->assets) >= $this->settings['publish']['maximum_assets']) throw new \RuntimeException('Asset limit exceeded.');
      // A stable filename per complete URL preserves image-style tokens and CSS variants.
      $target = '/static-assets/' . hash('sha256', $request) . '.' . $extension;
      $this->assets[$request] = $target;
      $data = $this->fetch($request);
      if ($extension === 'css') $data = $this->css($data, $path, $target);
      $this->save($target, $data);
    }
    if ($rootRelative) return $this->assets[$request] . ($uri->getFragment() !== '' ? '#' . $uri->getFragment() : '');
    // Resolve against the exported document, not the original Drupal CSS path.
    $relative = (string) UriResolver::relativize(new Uri('https://static.invalid' . ($outputBase ?? $base)), new Uri('https://static.invalid' . $this->assets[$request]));
    return $relative . ($uri->getFragment() !== '' ? '#' . $uri->getFragment() : '');
  }
  private function css(string $css, string $base, ?string $outputBase = NULL, bool $rootRelative = FALSE): string {
    $css = preg_replace_callback('~url\(\s*([\'"]?)(.*?)\1\s*\)~is', function ($m) use ($base, $outputBase, $rootRelative) {
      // Twig's CSS escaper writes "/" as "\2F ", so decode before resolving.
      $value = trim(preg_replace_callback('~\\\\(?:([0-9a-f]{1,6})[ \t\r\n\f]?|([^\r\n\f]))~i',
        fn($e) => isset($e[2]) ? $e[2] : (mb_chr(hexdec($e[1]), 'UTF-8') ?: "\u{FFFD}"), trim($m[2])));
      $url = $this->url($value, $base, TRUE, $outputBase, $rootRelative);
      // Leave data: and external references exactly as written.
      return $url === $value ? $m[0] : 'url("' . addcslashes($url, '"\\') . '")';
    }, $css);
    return preg_replace_callback('~(@import\s+)([\'"])(.*?)\2~i', fn($m) => $m[1] . '"' . $this->url($m[3], $base, TRUE, $outputBase) . '"', $css);
  }
  private function html(string $html, string $base): string {
    $doc = new \DOMDocument();
    $old = libxml_use_internal_errors(TRUE);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
    libxml_clear_errors(); libxml_use_internal_errors($old);
    $xpath = new \DOMXPath($doc);
    foreach ($xpath->query('//*[@id="toolbar-administration" or contains(concat(" ",normalize-space(@class)," ")," contextual ")]') as $node) $node->parentNode?->removeChild($node);
    foreach (iterator_to_array($doc->getElementsByTagName('a')) as $a) {
      $href = $a->getAttribute('href');
      $path = parse_url($href, PHP_URL_PATH) ?: '';
      if (preg_match('~^/(?:[a-z]{2,3}(?:-[a-z0-9]+)?/)?(?:user|admin)(?:/|$)~', $path)) { $a->parentNode?->removeChild($a); continue; }
      $a->setAttribute('href', $this->url($href, $base));
    }
    foreach ($doc->getElementsByTagName('form') as $form) {
      $action = $form->getAttribute('action');
      if (!$action || !parse_url($action, PHP_URL_HOST) || in_array(parse_url($action, PHP_URL_HOST), $this->hosts, TRUE)) throw new \RuntimeException('A Drupal form cannot be published statically: ' . $base);
    }
    foreach ($doc->getElementsByTagName('*') as $el) {
      foreach (['src','poster'] as $attr) if ($el->hasAttribute($attr)) $el->setAttribute($attr, $this->url($el->getAttribute($attr), $base, TRUE));
      if ($el->tagName === 'link' && $el->hasAttribute('href')) {
        if ($el->getAttribute('rel') === 'alternate' && $el->hasAttribute('hreflang')) {
          $path = parse_url($el->getAttribute('href'), PHP_URL_PATH) ?: '/';
          $el->setAttribute('href', $this->settings['site']['public_url'] . $this->url($path, $base));
        }
        elseif ($el->getAttribute('rel') === 'canonical') $el->setAttribute('href', $this->settings['site']['public_url'] . $base);
        elseif (in_array($el->getAttribute('rel'), ['shortlink','edit-form'], TRUE)) $el->removeAttribute('href');
        else $el->setAttribute('href', $this->url($el->getAttribute('href'), $base, TRUE));
      }
      // Browsers resolve url() in a custom property against the stylesheet that
      // uses it, not the page, so inline styles need root-relative asset paths.
      if ($el->hasAttribute('style')) $el->setAttribute('style', $this->css($el->getAttribute('style'), $base, NULL, TRUE));
      if ($el->hasAttribute('srcset') && !str_contains($el->getAttribute('srcset'), 'data:')) {
        $items = explode(',', $el->getAttribute('srcset'));
        foreach ($items as &$item) { $parts = preg_split('/\s+/', trim($item), 2); $item = $this->url($parts[0], $base, TRUE) . (isset($parts[1]) ? ' ' . $parts[1] : ''); } unset($item);
        $el->setAttribute('srcset', implode(', ', $items));
      }
      if ($el->tagName === 'style') $el->nodeValue = $this->css($el->textContent, $base);
    }
    return str_replace('<?xml encoding="UTF-8">', '', $doc->saveHTML());
  }
}
