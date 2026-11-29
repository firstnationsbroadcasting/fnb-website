<?php

namespace Drupal\fnb_site\Controller;

use Drupal\Core\Controller\ControllerBase;

final class SiteSelectorController extends ControllerBase {
  public function selector(): array {
    $sites = \Drupal::service('fnb_site.context')->definitions();
    $items = [];
    foreach ($sites as $id => $site) {
      $items[] = ['id' => $id, 'label' => $site['label'] ?? ucfirst($id), 'path' => '/' . trim((string) ($site['path'] ?? '/' . $id), '/')];
    }
    return ['#theme' => 'fnb_site_selector', '#sites' => $items, '#cache' => ['tags' => ['config:fnb_site.settings']]];
  }
}
