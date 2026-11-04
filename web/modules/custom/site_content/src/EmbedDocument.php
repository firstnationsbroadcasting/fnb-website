<?php
namespace Drupal\site_content;

/** Builds an isolated document; executable content is intentionally preserved. */
final class EmbedDocument {
  /** Recognize a standalone Google Form iframe, without executing pasted attributes. */
  public static function googleForm(string $code): ?array {
    if (!preg_match('~^\s*<iframe\b.*</iframe>\s*$~is', $code)) return NULL;
    $document = new \DOMDocument();
    $previous = libxml_use_internal_errors(TRUE);
    try {
      $document->loadHTML('<html><body>' . $code . '</body></html>', LIBXML_NONET);
      $body = $document->getElementsByTagName('body')->item(0);
      $frame = NULL;
      foreach ($body->childNodes as $node) {
        if ($node instanceof \DOMText && trim($node->textContent) === '') continue;
        if ($frame || !($node instanceof \DOMElement) || $node->tagName !== 'iframe') return NULL;
        $frame = $node;
      }
      if (!$frame || $frame->hasAttribute('srcdoc')) return NULL;
      $src = $frame->getAttribute('src');
      $url = parse_url($src);
      if (!$url || ($url['scheme'] ?? '') !== 'https' || ($url['host'] ?? '') !== 'docs.google.com'
          || isset($url['user']) || isset($url['pass']) || isset($url['port'])
          || !preg_match('~^/forms/d/(?:e/)?[a-zA-Z0-9_-]+/viewform$~D', $url['path'] ?? '')) return NULL;
      $width = $frame->getAttribute('width');
      $height = $frame->getAttribute('height');
      return ['url' => $src, 'title' => $frame->getAttribute('title') ?: 'Google Form',
        'width' => ctype_digit($width) ? max(100, min(3000, (int) $width)) : 640,
        'height' => ctype_digit($height) ? max(100, min(20000, (int) $height)) : NULL];
    }
    finally {
      libxml_clear_errors();
      libxml_use_internal_errors($previous);
    }
  }

  public static function build(string $code): string {
    $bridge = file_get_contents(__DIR__ . '/../js/embed-frame.js');
    return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><base target="_blank"><style>html{height:auto;min-height:0}body{margin:0;min-height:0;font-family:Arial,sans-serif;display:flow-root}*,*:before,*:after{box-sizing:border-box}img,video,iframe{max-width:100%}img,video{height:auto}iframe{border:0}</style><script>' . $bridge . '</script></head><body>' . $code . '</body></html>';
  }
}
