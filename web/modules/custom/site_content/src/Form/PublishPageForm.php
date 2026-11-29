<?php
namespace Drupal\site_content\Form;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\site_content\Multilingual;
use Drupal\site_content\PagePublisher;

/** Explicit confirmation for the exact page/component revisions to publish. */
final class PublishPageForm extends ConfirmFormBase {
  protected ?NodeInterface $node = NULL;
  protected string $langcode = 'en';
  public function getFormId() { return 'site_publish_page_components'; }
  public function getQuestion() { return $this->t('Publish page and its components?'); }
  public function getConfirmText() { return $this->t('Publish listed drafts'); }
  public function getCancelUrl() { return $this->node->toUrl('canonical', ['language' => \Drupal::languageManager()->getLanguage($this->langcode)]); }
  public function getDescription() { return $this->t('Publishes the latest saved drafts in the selected language only. Nested components and the site-wide header/footer are included. Shared components change everywhere they are used. Unsaved edits are not included. This updates Drupal; it does not deploy to S3.'); }

  public static function access(NodeInterface $node, string $langcode, AccountInterface $account) {
    if (!$node->hasField('field_site_sections') || !\Drupal::languageManager()->getLanguage($langcode)) return AccessResult::forbidden()->setCacheMaxAge(0);
    return AccessResult::allowedIf(PagePublisher::canPublish($node, $account))->setCacheMaxAge(0);
  }

  public static function accessCurrentLanguage(NodeInterface $node, AccountInterface $account) {
    return self::access($node, Multilingual::language()->getId(), $account);
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL, ?string $langcode = NULL) {
    $langcode = $langcode ?: Multilingual::language()->getId();
    $this->node = $node; $this->langcode = $langcode;
    $form_state->set('publish_node_id', $node->id());
    $form_state->set('publish_langcode', $langcode);
    $form = parent::buildForm($form, $form_state);
    $form['#cache']['max-age'] = 0;
    $form['language'] = ['#weight' => -10, '#markup' => $this->t('Language: <strong>@language</strong>. Page: @page', ['@language' => \Drupal::languageManager()->getLanguage($langcode)->getName(), '@page' => $node->label()])];
    try {
      $publisher = new PagePublisher();
      $plan = $publisher->plan($node, $langcode, $this->currentUser());
      // Hidden inputs retain the reviewed GET values on POST. Sign them so they
      // cannot be substituted independently of this page, language and session.
      $form['reviewed_fingerprint'] = ['#type' => 'hidden', '#default_value' => $plan['fingerprint']];
      $form['reviewed_signature'] = ['#type' => 'hidden', '#default_value' => \Drupal::csrfToken()->get('site_publish:' . $node->id() . ':' . $langcode . ':' . $plan['fingerprint'])];
      $usage = $publisher->usage($langcode); $rows = [];
      foreach ($plan['drafts'] as $key => $entity) {
        $placements = isset($plan['sitewide'][$key]) ? 'Site-wide: all pages' : ($entity->getEntityTypeId() === 'node' ? 'This page' : implode(', ', $usage[$entity->id()] ?? [$node->label()]));
        $label = $entity->access('update') ? $entity->label() : 'Restricted component';
        $rows[] = [$label, $entity->getEntityTypeId() === 'node' ? 'Page' : 'Component', $entity->getRevisionId(), $placements, isset($plan['denied'][$key]) ? 'Permission required' : 'Ready'];
      }
      $form['drafts'] = ['#type' => 'table', '#header' => [$this->t('Draft'), $this->t('Type'), $this->t('Revision'), $this->t('Affected pages'), $this->t('Access')], '#rows' => $rows, '#empty' => $this->t('There are no saved drafts to publish for this page and language.')];
      if ($plan['missing']) $form['missing'] = ['#markup' => $this->t('<p>@count components have no translation in this language. Their published default-language fallback is retained; default-language drafts will not be published.</p>', ['@count' => count($plan['missing'])])];
      if ($plan['denied']) $form['denied'] = ['#markup' => $this->t('<p>You cannot publish all the listed drafts. Ask an administrator or the relevant content-area editor to publish the restricted components first. Nothing will be partially published.</p>')];
      $form['actions']['submit']['#disabled'] = !$plan['drafts'] || (bool) $plan['denied'];
    }
    catch (\RuntimeException $e) {
      $form['problem'] = ['#plain_text' => $e->getMessage()];
      $form['actions']['submit']['#disabled'] = TRUE;
    }
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->node = \Drupal::entityTypeManager()->getStorage('node')->load($form_state->get('publish_node_id'));
    $this->langcode = $form_state->get('publish_langcode');
    try {
      $fingerprint = (string) $form_state->getValue('reviewed_fingerprint');
      if (!\Drupal::csrfToken()->validate((string) $form_state->getValue('reviewed_signature'), 'site_publish:' . $this->node->id() . ':' . $this->langcode . ':' . $fingerprint)) throw new \RuntimeException('This confirmation expired. Reload the page and review the drafts again.');
      $count = (new PagePublisher())->publish($this->node, $this->langcode, $fingerprint, $this->currentUser());
      $this->messenger()->addStatus($this->t('Published @count drafts in @language. Other languages are unchanged.', ['@count' => $count, '@language' => \Drupal::languageManager()->getLanguage($this->langcode)->getName()]));
      $form_state->setRedirectUrl($this->getCancelUrl());
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
      $form_state->setRebuild();
    }
  }
}
