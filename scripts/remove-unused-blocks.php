<?php

/**
 * Deletes content blocks that nothing uses. Preview by default; add `-- apply` to delete.
 *
 * A block counts as unused only if no page or block refers to it in ANY saved revision (published or
 * draft), it is not a site header or footer, and it is not a news item. Deletion cannot be undone,
 * so take a backup first: ./backup.sh
 *
 * Preview: ./scripts/compose exec app vendor/bin/drush php:script /tmp/remove-unused-blocks.php
 * Apply:   ./scripts/compose exec app vendor/bin/drush php:script /tmp/remove-unused-blocks.php -- apply
 */

$apply = in_array('apply', $extra ?? [], TRUE);
$db = \Drupal::database();
$state = \Drupal::state();
$storage = \Drupal::entityTypeManager()->getStorage('block_content');

$used = [];
foreach (array_merge(array_values($state->get('site_content.header_ids', [])), array_values($state->get('site_content.footer_ids', [])), [$state->get('site_content.header_id'), $state->get('site_content.footer_id')]) as $id) {
  if ($id) $used[(int) $id] = TRUE;
}
foreach ([
  ['node__field_site_sections', 'field_site_sections_target_id'],
  ['node_revision__field_site_sections', 'field_site_sections_target_id'],
  ['block_content__field_sc_items', 'field_sc_items_target_id'],
  ['block_content_revision__field_sc_items', 'field_sc_items_target_id'],
] as [$table, $column]) {
  if (!$db->schema()->tableExists($table)) continue;
  foreach ($db->select($table, 't')->fields('t', [$column])->distinct()->execute()->fetchCol() as $id) $used[(int) $id] = TRUE;
}

$delete = [];
foreach ($storage->loadMultiple() as $id => $block) {
  if (isset($used[(int) $id]) || $block->bundle() === 'site_news_item') continue;
  $delete[$id] = $block;
  printf("%5d  %-14s %s\n", $id, $block->bundle(), $block->label());
}
printf("\n%d unused block(s).\n", count($delete));
if (!$apply) {
  echo "Preview only. Nothing deleted. Back up, then re-run with: -- apply\n";
  return;
}
$storage->delete($delete);
echo "Deleted.\n";
