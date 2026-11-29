<?php

namespace Drupal\fnb_site\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/** Confirms permanent deletion of expired News items for the current site. */
final class DeleteExpiredNewsForm extends ConfirmFormBase {

  public function getFormId(): string {
    return 'fnb_site_delete_expired_news';
  }

  public function getQuestion(): string {
    $count = count($this->expiredItems());
    return $this->t('Delete @count expired News item(s)? This action cannot be undone.', ['@count' => $count]);
  }

  public function getDescription(): string {
    return $this->t('Only News items for the current site with an expiration date before today will be deleted.');
  }

  public function getCancelUrl(): Url {
    return Url::fromUserInput('/fnb/news');
  }

  public function getConfirmText(): string {
    return $this->t('Delete expired');
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $items = $this->expiredItems();
    $ids = array_map(static fn($item) => (string) $item->id(), $items);
    $transaction = \Drupal::database()->startTransaction();
    try {
      if ($ids) {
        $storage = \Drupal::entityTypeManager()->getStorage('block_content');
        $component_ids = $storage->getQuery()->accessCheck(FALSE)
          ->condition('type', 'site_component')
          ->condition('field_sc_items.target_id', $ids, 'IN')
          ->execute();
        foreach ($storage->loadMultiple($component_ids) as $component) {
          if (!$component->hasField('field_sc_items')) continue;
          $references = array_values(array_filter($component->get('field_sc_items')->getValue(), static fn(array $reference): bool => !in_array((string) ($reference['target_id'] ?? ''), $ids, TRUE)));
          if (count($references) !== count($component->get('field_sc_items')->getValue())) {
            $component->set('field_sc_items', $references)->setNewRevision(TRUE)->save();
          }
        }
      }
      foreach ($items as $item) {
        if ($item->access('delete')) $item->delete();
      }
    }
    catch (\Throwable $exception) {
      $transaction->rollBack();
      throw $exception;
    }
    unset($transaction);
    $this->messenger()->addStatus($this->formatPlural(count($items), 'Deleted 1 expired News item.', 'Deleted @count expired News items.'));
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

  /** Loads expired News items belonging to the selected site. */
  private function expiredItems(): array {
    $site_id = \Drupal::service('fnb_site.context')->currentId() ?: 'fnb';
    $timezone = new \DateTimeZone(\Drupal::config('system.date')->get('timezone.default') ?: date_default_timezone_get());
    $today = (new \DateTimeImmutable('@' . \Drupal::time()->getCurrentTime()))->setTimezone($timezone)->format('Y-m-d');
    $ids = \Drupal::entityTypeManager()->getStorage('block_content')->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'site_news_item')
      ->condition('field_news_expiration.value', $today, '<')
      ->execute();
    $items = [];
    foreach (\Drupal::entityTypeManager()->getStorage('block_content')->loadMultiple($ids) as $item) {
      $item_site_id = $item->hasField('field_site_id') ? (string) $item->get('field_site_id')->value : '';
      if ($item_site_id === $site_id || ($item_site_id === '' && $site_id === 'fnb')) $items[] = $item;
    }
    return $items;
  }
}
