<?php
namespace Drupal\site_content\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Routing\LocalRedirectResponse;
use Symfony\Component\HttpFoundation\Request;

final class PreviewMode extends ControllerBase {
  public function switchMode(string $mode, Request $request): LocalRedirectResponse {
    $request->getSession()->set('site_draft_preview', $mode === 'draft');
    // Drupal's redirect subscriber handles and validates the local destination.
    $response = new LocalRedirectResponse('/');
    $response->headers->set('Cache-Control', 'private, no-store');
    return $response;
  }
}
