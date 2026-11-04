<?php
namespace Drupal\site_content;

use Drupal\Core\PageCache\RequestPolicyInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Symfony\Component\HttpFoundation\Request;

/** Editor previews must bypass lookup as well as storage of dynamic pages. */
final class DraftPreviewRequestPolicy implements RequestPolicyInterface {
  public function __construct(private AccountProxyInterface $account) {}
  public function check(Request $request) {
    return $this->account->hasPermission('preview site drafts') ? static::DENY : NULL;
  }
}
