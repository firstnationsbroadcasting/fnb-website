<?php
namespace Drupal\site_content;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;

/** Plans and atomically publishes one language of a page and its dependencies. */
final class PagePublisher {
  private array $loaded = [];

  private function latest(string $type, int $id, string $lang): ?ContentEntityInterface {
    $key = "$type:$id:$lang";
    if (array_key_exists($key, $this->loaded)) return $this->loaded[$key];
    $storage = \Drupal::entityTypeManager()->getStorage($type);
    $base = $storage->load($id);
    if (!$base) return $this->loaded[$key] = NULL;
    $revision = $storage->getLatestTranslationAffectedRevisionId($id, $lang);
    if ($revision && ($entity = $storage->loadRevision($revision)) && $entity->hasTranslation($lang)) {
      return $this->loaded[$key] = $entity->getTranslation($lang);
    }
    // Missing target translations use the published source, never its draft.
    return $this->loaded[$key] = $base->getUntranslated();
  }

  public static function canPublish(ContentEntityInterface $entity, AccountInterface $account): bool {
    if (!$entity->access('update', $account) || !$entity->hasField('moderation_state')) return FALSE;
    if (!\Drupal::service('content_moderation.moderation_information')->isModeratedEntity($entity)) return FALSE;
    foreach (\Drupal::service('content_moderation.state_transition_validation')->getValidTransitions($entity, $account) as $transition) {
      if ($transition->to()->id() === 'published') return TRUE;
    }
    return FALSE;
  }

  public function plan(NodeInterface $node, string $lang, AccountInterface $account): array {
    $this->loaded = [];
    $plan = ['drafts' => [], 'missing' => [], 'denied' => [], 'versions' => [], 'sitewide' => []];
    $seen = [];
    $walk = function(string $type, int $id, bool $sitewide = FALSE) use (&$walk, &$plan, &$seen, $lang, $account): void {
      $key = "$type:$id";
      if ($sitewide) $plan['sitewide'][$key] = TRUE;
      if (isset($seen[$key])) return;
      $seen[$key] = TRUE;
      $entity = $this->latest($type, $id, $lang);
      if (!$entity) throw new \RuntimeException("A referenced $type item ($id) no longer exists. Repair the page references before publishing.");
      $plan['versions'][$key] = [$entity->getRevisionId(), $entity->language()->getId()];
      $target = $entity->language()->getId() === $lang;
      if (!$target) $plan['missing'][$key] = $entity;
      $field = $type === 'node' ? 'field_site_sections' : 'field_sc_items';
      if ($entity->hasField($field)) foreach ($entity->get($field) as $item) {
        if ($item->target_id) $walk('block_content', (int) $item->target_id, $sitewide);
      }
      if ($target && $entity->hasField('moderation_state') && $entity->get('moderation_state')->value === 'draft') {
        $plan['drafts'][$key] = $entity;
        if (!self::canPublish($entity, $account)) $plan['denied'][$key] = TRUE;
      }
    };
    $walk('node', (int) $node->id());
    foreach (['header_id', 'footer_id'] as $state) {
      if ($id = \Drupal::state()->get('site_content.' . $state)) { $seen = []; $walk('block_content', (int) $id, TRUE); }
    }
    if (isset($plan['missing']['node:' . $node->id()])) throw new \RuntimeException('This page has no translation in the selected language. Create it before publishing.');
    // All dependencies first, page last, within one database transaction.
    $key = 'node:' . $node->id();
    if (isset($plan['drafts'][$key])) {
      $page = $plan['drafts'][$key]; unset($plan['drafts'][$key]); $plan['drafts'][$key] = $page;
    }
    $plan['fingerprint'] = hash('sha256', serialize([$lang, $plan['versions'], array_keys($plan['drafts']), array_keys($plan['sitewide'])]));
    return $plan;
  }

  /** Existing published placements, plus latest selected-language draft placements. */
  public function usage(string $lang): array {
    $usage = [];
    $walk = function($entity, $page, array &$seen) use (&$walk, &$usage, $lang): void {
      $field = $entity->getEntityTypeId() === 'node' ? 'field_site_sections' : 'field_sc_items';
      if (!$entity->hasField($field)) return;
      foreach ($entity->get($field) as $item) {
        $id = (int) $item->target_id;
        if (!$id || isset($seen[$id])) continue;
        $seen[$id] = TRUE; $usage[$id][$page->id()] = $page->label();
        $storage = \Drupal::entityTypeManager()->getStorage('block_content');
        foreach ([$storage->load($id), $this->latest('block_content', $id, $lang)] as $block) if ($block) $walk($block, $page, $seen);
      }
    };
    foreach (\Drupal::entityTypeManager()->getStorage('node')->loadMultiple() as $node) {
      if (!$node->hasField('field_site_sections') || !$node->access('view')) continue;
      foreach ([$node, $this->latest('node', (int) $node->id(), $lang)] as $page) {
        $seen = []; $walk($page, $page, $seen);
      }
    }
    return $usage;
  }

  public function publish(NodeInterface $node, string $lang, string $fingerprint, AccountInterface $account): int {
    $lock = \Drupal::lock();
    if (!$lock->acquire('site_page_publish', 120)) throw new \RuntimeException('Another page publication is in progress. Please try again shortly.');
    $transaction = \Drupal::database()->startTransaction();
    try {
      foreach (['node', 'block_content'] as $type) \Drupal::entityTypeManager()->getStorage($type)->resetCache();
      $plan = $this->plan($node, $lang, $account);
      if (!hash_equals($fingerprint, $plan['fingerprint'])) throw new \RuntimeException('The page or its components changed. Reload this confirmation to review the latest drafts.');
      $page = $this->latest('node', (int) $node->id(), $lang);
      if (!self::canPublish($page, $account) || $plan['denied']) throw new \RuntimeException('You need editing and publication permission for every draft listed. Nothing was published.');
      foreach ($plan['drafts'] as $entity) {
        $storage = \Drupal::entityTypeManager()->getStorage($entity->getEntityTypeId());
        $revision = $storage->createRevision($entity, FALSE);
        $revision->set('moderation_state', 'published');
        $revision->setRevisionLogMessage('Publish page and components: node ' . $node->id() . ', language ' . $lang . '.');
        $revision->save();
      }
      unset($transaction);
      return count($plan['drafts']);
    }
    catch (\Throwable $e) {
      if (isset($transaction)) $transaction->rollBack();
      foreach (['node', 'block_content'] as $type) \Drupal::entityTypeManager()->getStorage($type)->resetCache();
      throw $e;
    }
    finally { $lock->release('site_page_publish'); }
  }
}
