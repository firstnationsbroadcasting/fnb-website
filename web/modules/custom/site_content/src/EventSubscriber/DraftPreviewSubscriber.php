<?php
namespace Drupal\site_content\EventSubscriber;

use Drupal\site_content\DraftPreview;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class DraftPreviewSubscriber implements EventSubscriberInterface {
  public static function getSubscribedEvents(): array {
    return [KernelEvents::REQUEST => ['onRequest', 31]];
  }
  public function onRequest(RequestEvent $event): void {
    if (!$event->isMainRequest() || !\Drupal::currentUser()->hasPermission('preview site drafts')) return;
    // A session-specific preview must never enter page or dynamic-page caches.
    \Drupal::service('page_cache_kill_switch')->trigger();
    $request = $event->getRequest();
    if ($request->attributes->get('_route') === 'entity.node.canonical' && ($node = $request->attributes->get('node')) instanceof \Drupal\node\NodeInterface) {
      $request->attributes->set('node', DraftPreview::resolve($node));
    }
  }
}
