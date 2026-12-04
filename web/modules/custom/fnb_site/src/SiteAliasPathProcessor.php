<?php

namespace Drupal\fnb_site;

use Drupal\Core\PathProcessor\InboundPathProcessorInterface;
use Drupal\path_alias\AliasManagerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Resolves aliases stored with a site prefix, such as /fnr/about.
 *
 * Sites share page names, so removing the prefix first would open the FNB page
 * that owns the unprefixed alias.
 */
final class SiteAliasPathProcessor implements InboundPathProcessorInterface {

  public function __construct(private SiteContext $context, private AliasManagerInterface $aliases) {}

  public function processInbound($path, Request $request) {
    foreach ($this->context->definitions() as $id => $definition) {
      $prefix = '/' . trim((string) ($definition['path'] ?? '/' . $id), '/');
      if (str_starts_with($path, $prefix . '/')) return $this->aliases->getPathByAlias(rtrim($path, '/'));
    }
    return $path;
  }

}
