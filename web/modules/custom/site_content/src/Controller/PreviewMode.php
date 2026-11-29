<?php
namespace Drupal\site_content\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\Request;

final class PreviewMode extends ControllerBase {
  public static function accessPage(NodeInterface $node, string $mode, AccountInterface $account): AccessResult {
    return AccessResult::allowedIf($node->bundle() === 'fnb_page')
      ->cachePerPermissions()
      ->addCacheableDependency($node);
  }

  public function switchPageMode(NodeInterface $node, string $mode, Request $request): LocalRedirectResponse {
    $request->getSession()->set('site_draft_preview', $mode === 'draft');
    $response = new LocalRedirectResponse($node->toUrl('canonical')->toString());
    $response->headers->set('Cache-Control', 'private, no-store');
    return $response;
  }
}
