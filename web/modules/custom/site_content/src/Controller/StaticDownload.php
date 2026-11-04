<?php
namespace Drupal\site_content\Controller;
use Drupal\site_content\Publishing\PublishJobs;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
final class StaticDownload {
  public function download(string $id): BinaryFileResponse {
    $path = PublishJobs::path($id) . '/site.tar.gz';
    if (!is_file($path)) throw new NotFoundHttpException();
    $response = new BinaryFileResponse($path);
    $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'site-static-' . $id . '.tar.gz');
    $response->headers->set('Content-Type', 'application/gzip');
    $response->headers->set('Cache-Control', 'private, no-store');
    return $response;
  }
}
