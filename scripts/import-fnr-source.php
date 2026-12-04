<?php

/**
 * Copies exact page text, images and audio from firstnationsradio.org.
 *
 * Preview: vendor/bin/drush php:script /app/scripts/import-fnr-source.php
 * Apply:   vendor/bin/drush php:script /app/scripts/import-fnr-source.php -- apply
 */

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\fnb_site\FnrSourceImport;

$apply = in_array('apply', $extra ?? [], TRUE);
$source = 'https://www.firstnationsradio.org/';
$state = \Drupal::state();
$types = \Drupal::entityTypeManager();
$blocks = $types->getStorage('block_content');
$nodes = $types->getStorage('node');
$http = \Drupal::httpClient();
$say = static function (string $line): void { print $line . PHP_EOL; };
$say($apply ? 'APPLYING changes.' : 'PREVIEW only. Add "-- apply" to save.');

$fetch = static function (string $url) use ($http, $say): ?string {
  try {
    return (string) $http->get($url, ['timeout' => 60])->getBody();
  }
  catch (\Throwable $error) {
    $say("  FAILED $url: " . $error->getMessage());
    return NULL;
  }
};

$save_file = static function (string $url) use ($fetch) {
  if (!FnrSourceImport::allowedAsset($url) || ($data = $fetch($url)) === NULL) return NULL;
  $name = preg_replace('~[^A-Za-z0-9._-]+~', '-', urldecode(basename((string) parse_url($url, PHP_URL_PATH))));
  $directory = 'public://site-components/fnr';
  \Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
  $file = \Drupal::service('file.repository')->writeData($data, $directory . '/' . substr(sha1($url), 0, 8) . '-' . $name, FileExists::Replace);
  $file->setPermanent();
  $file->save();
  return $file;
};

// About, Sponsorship and Contact: replace the paraphrased import with the
// source wording, only where the imported block has never been edited.
foreach ([
  'about' => 'About — First Nations Radio',
  'sponsorship' => 'Sponsorship — First Nations Radio',
  'contact' => 'Contact — First Nations Radio',
] as $slug => $label) {
  $say("\n/$slug");
  $matches = $blocks->loadByProperties(['type' => 'site_component', 'info' => $label, 'field_site_id' => 'fnr']);
  $block = $matches ? reset($matches) : NULL;
  if (!$block) { $say('  SKIPPED: imported block not found.'); continue; }
  if (!FnrSourceImport::isUnedited($block)) { $say('  SKIPPED: block has been edited (or already imported).'); continue; }
  if (($html = $fetch($source . $slug)) === NULL) continue;
  $page = FnrSourceImport::extract($html);
  $length = mb_strlen(strip_tags($page['markup']));
  $say("  found $length characters of text, " . count($page['images']) . ' image(s)');
  if ($length < 200) { $say('  SKIPPED: too little text found; the page structure was not recognised.'); continue; }
  if (!$apply) { $say($page['markup']); continue; }
  $markup = $page['markup'];
  $files = [];
  foreach ($page['images'] as $url => $alt) {
    if (str_contains($url, 'Eagle') || !($file = $save_file($url))) continue;
    $files[] = $file;
    $markup .= '<p><img loading="lazy" src="' . \Drupal::service('file_url_generator')->generateString($file->getFileUri()) . '" alt="' . htmlspecialchars($alt ?: 'First Nations Radio', ENT_QUOTES) . '"></p>';
  }
  $block->set('field_sc_content', ['value' => '<section class="feature-section">' . $markup . '</section>', 'format' => 'fnb_editorial'])->setNewRevision(TRUE);
  $block->setRevisionLogMessage('Imported the exact text and images from firstnationsradio.org.');
  $block->save();
  foreach ($files as $file) \Drupal::service('file.usage')->add($file, 'file', 'block_content', $block->id());
  $say('  saved.');
}

// Radio page images and audio.
$say("\n/first-nations-radio");
$page_id = $state->get('fnb_site.page_ids.fnr.first-nations-radio');
$node = $page_id ? $nodes->load($page_id) : NULL;
$html = $node ? $fetch($source . 'first-nations-radio') : NULL;
if ($html === NULL) { $say('  SKIPPED: page or source unavailable.'); return; }
$found = FnrSourceImport::extract($html);
$p = 'First Nations Radio — ';

foreach ([
  // file name fragment => [label, alt, link, section it follows]
  'FN+Radio+National' => ['National station logo', 'First Nations Radio National', 'http://stream.radiolarrakia.org:8000/airradio', 'listen live stations'],
  'FN+Radio+Digital' => ['Digital station logo', 'First Nations Radio Digital', 'http://stream.radiolarrakia.org:8000/firstnationsdigital', 'listen live stations'],
  'Sea-Eagle-Productions' => ['Sea Eagle Productions logo', 'Sea Eagle Productions', NULL, 'Radio and Television Pro video'],
  'NIAA_inline' => ['NIAA logo', 'National Indigenous Australians Agency', NULL, 'sponsorship, supporters and disclaimer'],
  'supply+nation' => ['Supply Nation logo', 'Supply Nation', NULL, 'sponsorship, supporters and disclaimer'],
] as $fragment => [$name, $alt, $link, $after]) {
  $urls = array_filter(array_keys($found['images']), static fn($url) => stripos($url, $fragment) !== FALSE || stripos(urldecode($url), str_replace('+', ' ', $fragment)) !== FALSE);
  if (!$urls) { $say("  NOT FOUND: $name"); continue; }
  $labels = array_map(static fn($c) => $c->label(), $node->get('field_site_sections')->referencedEntities());
  if (in_array($p . $name, $labels, TRUE)) { $say("  already present: $name"); continue; }
  $say("  image: $name");
  if (!$apply || !($file = $save_file(reset($urls)))) continue;
  $values = [
    'type' => 'site_photo', 'info' => $p . $name, 'langcode' => 'en', 'status' => 1,
    'moderation_state' => 'published', 'field_site_id' => 'fnr',
    'field_photo_image' => ['target_id' => $file->id(), 'alt' => $alt],
    'field_photo_position' => 'above', 'field_photo_size' => 35, 'field_sc_width' => '50',
    'field_photo_action' => $link ? 'link' : 'none',
  ];
  if ($link) $values['field_photo_link'] = ['uri' => $link];
  $photo = $blocks->create($values);
  $photo->save();
  \Drupal::service('file.usage')->add($file, 'file', 'block_content', $photo->id());
  // Place after the matching section and any logos already added there.
  $sections = $node->get('field_site_sections')->getValue();
  $position = count($sections);
  foreach (array_values($node->get('field_site_sections')->referencedEntities()) as $i => $component) {
    if ($component->label() === $p . $after) {
      $position = $i + 1;
      while (isset($sections[$position]) && ($next = $blocks->load($sections[$position]['target_id'])) && $next->bundle() === 'site_photo' && str_ends_with($next->label(), ' logo')) $position++;
      break;
    }
  }
  array_splice($sections, $position, 0, [['target_id' => $photo->id()]]);
  $node->set('field_site_sections', $sections)->set('moderation_state', 'published')->setNewRevision(TRUE);
  $node->setRevisionLogMessage('Added ' . $name . ' from firstnationsradio.org.');
  $node->save();
}

$say('  audio files found: ' . count($found['audio']));
foreach ($found['audio'] as $url) $say("    $url");
$matches = $blocks->loadByProperties(['type' => 'site_component', 'info' => $p . 'online safety', 'field_site_id' => 'fnr']);
$safety = $matches ? reset($matches) : NULL;
if ($apply && $found['audio'] && $safety && FnrSourceImport::isUnedited($safety)) {
  $markup = '<section class="feature-section"><h2>Listen now on how you can stay safe online</h2>';
  $files = [];
  foreach (array_values($found['audio']) as $i => $url) {
    if (!($file = $save_file($url))) continue;
    $files[] = $file;
    $markup .= '<h3>Act Now, Stay Secure ' . ($i + 1) . '</h3><audio controls preload="metadata" src="' . \Drupal::service('file_url_generator')->generateString($file->getFileUri()) . '"></audio>';
  }
  if ($files) {
    $safety->set('field_sc_content', ['value' => $markup . '</section>', 'format' => 'fnb_editorial'])->setNewRevision(TRUE);
    $safety->setRevisionLogMessage('Imported the online safety audio.');
    $safety->save();
    foreach ($files as $file) \Drupal::service('file.usage')->add($file, 'file', 'block_content', $safety->id());
    $say('  online safety audio saved. Check the titles match the recordings.');
  }
}
