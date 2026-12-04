<?php

namespace Drupal\fnb_site\PathProcessor;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\PathProcessor\OutboundPathProcessorInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\fnb_site\SiteContext;
use Symfony\Component\HttpFoundation\Request;

final class SitePathProcessorOutbound implements OutboundPathProcessorInterface {
  public function __construct(private SiteContext $context) {}

  public function processOutbound($path, &$options = [], Request $request = NULL, BubbleableMetadata $bubbleable_metadata = NULL) {
    if ($path === '' || !str_starts_with($path, '/') || ($options['external'] ?? FALSE)) return $path;
    return $this->context->prefixPath($path);
  }
}
