<?php

namespace Drupal\fnb_site\CacheContext;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\Context\CacheContextInterface;
use Drupal\fnb_site\SiteContext;

/** Varies rendered pages by the active local site prefix. */
final class SiteCacheContext implements CacheContextInterface {
  public function __construct(private SiteContext $siteContext) {}

  public static function getLabel(): string {
    return 'Local site';
  }

  public function getContext(): string {
    return $this->siteContext->currentId() ?: 'none';
  }

  public function getCacheableMetadata(): CacheableMetadata {
    return new CacheableMetadata();
  }
}
