<?php

namespace Drupal\fnb_site;

/** Helpers for copying content from firstnationsradio.org into FNR components. */
final class FnrSourceImport {

  private const P = 'First Nations Radio — ';

  /** Service card text as published on the source radio page. */
  public static function services(): array {
    return [
      'Music' => '<p>Playing leading Indigenous music around the clock and reaching at least 26 local Aboriginal communities including outer Darwin such as Belyuen, Acacia, Tiwi Islands communities throughout the Northern Territory.</p><p>If you would like your music played please get in touch.</p>',
      'Translation services' => '<p>We have the ability to translate over 40 Aboriginal and Torres Strait Islander languages and creole dialects.</p><p>Please get in touch for any enquiries.</p>',
      'Production' => '<p>We have state of art facilities for producing music and making public service announcements.</p>',
      'Interviews' => '<p>We have the privilege of regularly interviewing leading musicians, leaders and sports people, both Indigenous and non Indigenous.</p><p>Tune in to get an insight into what’s going on in not only Darwin but the whole Northern Territory and the rest of Australia.</p>',
      'News' => '<p>Tune in to get the latest news for Darwin, the Northern Territory and what’s going on around the rest of Australia.</p><p>Producing and circulating First Nations News to 90 Indigenous radio stations across Australia.</p>',
      'Community engagement' => '<p>Meeting with traditional owners and custodians around Australia producing and broadcasting First Nations languages.</p>',
      'Hourly weather updates' => '<p>Hourly updates to weather from around Australia with the Aboriginal and Torres Strait Islander names for all the capital cities.</p>',
    ];
  }

  /**
   * Orders page sections like the source page.
   *
   * Existing components keep their relative order unless the page still has
   * exactly the layout from update 11049; otherwise new ones are appended.
   */
  public static function order(array $current, array $added): array {
    $p = self::P;
    $seed = [
      $p . 'live-page introduction', NULL, $p . 'app and news', $p . 'broadcaster profile',
      $p . 'online safety', $p . 'safety video', $p . 'services',
      $p . 'television and programme guide', $p . 'learn more',
    ];
    $untouched = count($current) === count($seed);
    foreach ($seed as $i => $label) {
      if ($untouched && $label !== NULL && $current[$i] !== $label) $untouched = FALSE;
    }
    if (!$untouched) return array_merge($current, $added);
    $order = [
      $seed[0], $current[1], $seed[2], $p . 'news on Spotify', $seed[3], $seed[4], $seed[5],
      $p . 'listen live stations', $seed[7], $p . 'Radio and Television Pro video',
      $p . 'voice and contact', $seed[6], $seed[8], $p . 'sponsorship, supporters and disclaimer',
    ];
    return array_values(array_intersect($order, array_merge($current, $added)));
  }

  /** TRUE when a block has only the revision it was imported with. */
  public static function isUnedited($block): bool {
    $storage = \Drupal::entityTypeManager()->getStorage('block_content');
    return (int) $storage->getQuery()->accessCheck(FALSE)->allRevisions()
      ->condition('id', $block->id())->count()->execute() === 1;
  }

  /**
   * Extracts editorial markup, images and audio from a source page.
   *
   * @return array{markup: string, images: array<string, string>, audio: string[]}
   *   Images are keyed by URL with their alt text as the value.
   */
  public static function extract(string $html): array {
    $document = new \DOMDocument();
    $previous = libxml_use_internal_errors(TRUE);
    $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new \DOMXPath($document);
    $root = $xpath->query('//main')->item(0) ?? $xpath->query('//body')->item(0);
    $result = ['markup' => '', 'images' => [], 'audio' => []];
    if (!$root) return $result;

    $text = './/*[contains(concat(" ", normalize-space(@class), " "), " sqs-html-content ")]';
    $containers = $xpath->query($text, $root);
    if (!$containers->length) $containers = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " sqs-block-content ")]', $root);
    foreach ($containers as $container) {
      foreach ($container->childNodes as $child) $result['markup'] .= self::clean($child);
    }
    foreach ($xpath->query('.//img', $root) as $image) {
      $url = $image->getAttribute('data-src') ?: $image->getAttribute('src');
      if (str_starts_with($url, '//')) $url = 'https:' . $url;
      if (self::allowedAsset($url)) $result['images'][$url] = trim($image->getAttribute('alt'));
    }
    foreach ($xpath->query('.//@*', $root) as $attribute) {
      $url = $attribute->value;
      if (preg_match('~^https://[^\s"\'<>]+\.(mp3|m4a)(\?[^\s"\'<>]*)?$~i', $url) && !in_array($url, $result['audio'], TRUE)) $result['audio'][] = $url;
    }
    return $result;
  }

  /** Only Squarespace asset hosts are downloaded. */
  public static function allowedAsset(string $url): bool {
    $parts = parse_url($url);
    return ($parts['scheme'] ?? '') === 'https'
      && preg_match('~(^|\.)(squarespace-cdn\.com|squarespace\.com)$~', $parts['host'] ?? '') === 1;
  }

  /** Rebuilds a node using a small set of safe elements and links. */
  private static function clean(\DOMNode $node): string {
    if ($node instanceof \DOMText) return htmlspecialchars($node->textContent, ENT_NOQUOTES, 'UTF-8');
    if (!$node instanceof \DOMElement) return '';
    $tag = strtolower($node->tagName);
    if (in_array($tag, ['script', 'style', 'noscript', 'iframe', 'form'], TRUE)) return '';
    $inner = '';
    foreach ($node->childNodes as $child) $inner .= self::clean($child);
    if ($tag === 'br') return '<br>';
    if ($tag === 'h1') $tag = 'h2';
    if (!in_array($tag, ['h2', 'h3', 'h4', 'p', 'ul', 'ol', 'li', 'blockquote', 'strong', 'em', 'a'], TRUE)) return $inner;
    if (trim(str_replace("\u{00A0}", ' ', strip_tags($inner))) === '') return '';
    if ($tag !== 'a') return "<$tag>$inner</$tag>";
    $href = trim($node->getAttribute('href'));
    $href = preg_replace('~^(https?://(www\.)?firstnationsradio\.org)?/(about|sponsorship|contact|first-nations-radio)/?$~', '/fnr/$3', $href);
    if (!preg_match('~^(https?:|mailto:|tel:|/)~', $href)) return $inner;
    return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $inner . '</a>';
  }

}
