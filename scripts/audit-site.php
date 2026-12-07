<?php

/**
 * Read-only audit of the site's content blocks and image files. Changes nothing.
 *
 * Run: ./scripts/compose exec app vendor/bin/drush php:script /app/scripts/audit-site.php
 *
 * Reports:
 *  1. Content blocks that no page, block, header or footer uses.
 *  2. Wrapper blocks (container layout) holding exactly one block and no content of their own.
 *  3. Theme images (assets/source) that no saved content refers to.
 * Check each result in the admin before removing anything.
 */

$types = \Drupal::entityTypeManager();
$blocks = $types->getStorage('block_content')->loadMultiple();
$nodes = $types->getStorage('node')->loadByProperties(['type' => 'fnb_page']);
$state = \Drupal::state();

$used = [];
foreach ($state->get('site_content.header_ids', []) as $id) $used[(int) $id] = TRUE;
foreach ($state->get('site_content.footer_ids', []) as $id) $used[(int) $id] = TRUE;
foreach ([$state->get('site_content.header_id'), $state->get('site_content.footer_id')] as $id) if ($id) $used[(int) $id] = TRUE;
foreach ($nodes as $node) {
  if ($node->hasField('field_site_sections')) foreach ($node->get('field_site_sections') as $item) $used[(int) $item->target_id] = TRUE;
}
foreach ($blocks as $block) {
  if ($block->hasField('field_sc_items')) foreach ($block->get('field_sc_items') as $item) $used[(int) $item->target_id] = TRUE;
}

echo "== 1. Blocks not used anywhere ==\n";
foreach ($blocks as $id => $block) {
  if (isset($used[(int) $id]) || $block->bundle() === 'site_news_item') continue;
  printf("%5d  %-14s %s\n", $id, $block->bundle(), $block->label());
}

echo "\n== 2. Wrapper blocks holding one block and nothing else ==\n";
foreach ($blocks as $id => $block) {
  if (!$block->hasField('field_sc_items') || $block->get('field_sc_items')->count() !== 1) continue;
  if (!$block->get('field_sc_content')->isEmpty() && trim(strip_tags((string) $block->get('field_sc_content')->value)) !== '') continue;
  $extras = [];
  foreach (['field_sc_background', 'field_sc_tone'] as $field) if ($block->hasField($field) && !$block->get($field)->isEmpty()) $extras[] = $field;
  printf("%5d  %-12s %s%s\n", $id, (string) $block->get('field_sc_layout')->value, $block->label(), $extras ? '  [has ' . implode(', ', $extras) . ' - keep]' : '');
}

echo "\n== 3. Theme images no saved content refers to ==\n";
$text = '';
foreach (array_merge($blocks, $nodes) as $entity) {
  $text .= json_encode($entity->toArray());
}
foreach (glob(DRUPAL_ROOT . '/themes/custom/fnb/assets/source/*') as $path) {
  $name = basename($path);
  if ($name === 'README.md') continue;
  $css = @file_get_contents(DRUPAL_ROOT . '/themes/custom/fnb/css/site.css') ?: '';
  if (!str_contains($text, $name) && !str_contains($css, $name)) echo "  $name\n";
}
echo "\nNothing was changed.\n";
