<?php
namespace Drupal\site_content\Publishing;

use Symfony\Component\Yaml\Yaml;

final class PublishSettings {
  public static function load(?string $path = NULL): array {
    try { $c = Yaml::parseFile($path ?? dirname(DRUPAL_ROOT) . '/config/static-publish.yml'); }
    catch (\Throwable $e) { throw new \RuntimeException('Cannot read config/static-publish.yml. Check its YAML syntax.'); }
    if (!is_array($c)) throw new \RuntimeException('Publishing configuration must be a YAML mapping.');
    $keys = ['aws' => ['region','bucket','prefix','cloudfront_distribution_id'], 'site' => ['public_url','source_url','source_host'], 'publish' => ['enabled','delete_obsolete_files','allow_bucket_root','minimum_pages','maximum_pages','maximum_assets']];
    foreach ($c as $section => $values) {
      if (!isset($keys[$section]) || !is_array($values) || array_diff(array_keys($values), $keys[$section])) throw new \RuntimeException('Unknown publishing setting. Credentials belong only in the private override or AWS environment.');
    }
    $c = array_replace_recursive(['aws'=>['region'=>'ap-southeast-2','bucket'=>'','prefix'=>'','cloudfront_distribution_id'=>''], 'site'=>['public_url'=>'','source_url'=>'http://app:8080','source_host'=>'localhost'], 'publish'=>['enabled'=>FALSE,'delete_obsolete_files'=>TRUE,'allow_bucket_root'=>FALSE,'minimum_pages'=>1,'maximum_pages'=>2000,'maximum_assets'=>10000]], $c);
    foreach (['public_url','source_url','source_host'] as $key) {
      if ($value = getenv('STATIC_PUBLISH_' . strtoupper($key))) $c['site'][$key] = $value;
    }
    foreach (['aws','site'] as $section) foreach ($c[$section] as $value) if (!is_string($value) || preg_match('/[\x00-\x20]/', $value)) throw new \RuntimeException('Publishing URLs and destination settings must be strings without whitespace.');
    foreach (['enabled','delete_obsolete_files','allow_bucket_root'] as $key) if (!is_bool($c['publish'][$key])) throw new \RuntimeException('Publishing switches must be YAML true or false.');
    foreach (['minimum_pages','maximum_pages','maximum_assets'] as $key) if (!is_int($c['publish'][$key]) || $c['publish'][$key] < 1 || $c['publish'][$key] > 50000) throw new \RuntimeException('Invalid publishing count limit.');
    foreach (['public_url','source_url'] as $key) {
      $u = parse_url($c['site'][$key]);
      if (!$u || !in_array($u['scheme'] ?? '', ['http','https'], TRUE) || empty($u['host']) || isset($u['user']) || isset($u['pass']) || isset($u['query']) || isset($u['fragment']) || !in_array($u['path'] ?? '', ['', '/'], TRUE)) throw new \RuntimeException('Public and source URLs must be absolute HTTP(S) origins without paths or credentials.');
      $c['site'][$key] = rtrim($c['site'][$key], '/');
    }
    if (!preg_match('/^[A-Za-z0-9.:-]+$/D', $c['site']['source_host'])) throw new \RuntimeException('Invalid source Host header.');
    if (!preg_match('/^[a-z]{2}(?:-[a-z0-9]+)+-\d+$/D', $c['aws']['region'])) throw new \RuntimeException('Invalid AWS region.');
    if ($c['aws']['bucket'] !== '' && !preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/D', $c['aws']['bucket'])) throw new \RuntimeException('Invalid S3 bucket name.');
    $prefix = $c['aws']['prefix'];
    if ($prefix !== '' && (!preg_match('~^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*/?$~D', $prefix) || array_intersect(explode('/', $prefix), ['.','..']))) throw new \RuntimeException('S3 prefix must be a relative folder path, without wildcards or dot segments.');
    $c['aws']['prefix'] = trim($prefix, '/');
    if ($c['aws']['cloudfront_distribution_id'] !== '' && !preg_match('/^[A-Z0-9]+$/D', $c['aws']['cloudfront_distribution_id'])) throw new \RuntimeException('Invalid CloudFront distribution ID.');
    return $c;
  }

  public static function destination(array $c): string {
    return 's3://' . $c['aws']['bucket'] . '/' . ($c['aws']['prefix'] === '' ? '' : $c['aws']['prefix'] . '/');
  }
  public static function assertPublishable(array $c): void {
    if (!$c['publish']['enabled'] || $c['aws']['bucket'] === '') throw new \RuntimeException('S3 publishing is disabled or no bucket is configured. Export-only is still available.');
    if ($c['aws']['prefix'] === '' && !$c['publish']['allow_bucket_root']) throw new \RuntimeException('Whole-bucket publishing requires allow_bucket_root: true for a dedicated site bucket.');
  }
  public static function fingerprint(array $c): string { return hash('sha256', json_encode($c, JSON_THROW_ON_ERROR)); }

  /** Credentials are never returned to the admin form, job files or export. */
  public static function credentials(?string $file = NULL): array {
    if ((bool) getenv('AWS_ACCESS_KEY_ID') !== (bool) getenv('AWS_SECRET_ACCESS_KEY')) throw new \RuntimeException('Both AWS credential environment variables are required when either is set.');
    if (getenv('AWS_ACCESS_KEY_ID') && getenv('AWS_SECRET_ACCESS_KEY')) return [];
    $file ??= getenv('STATIC_PUBLISH_PRIVATE_CONFIG') ?: dirname(DRUPAL_ROOT) . '/.secrets/static-publish.yml';
    if (!is_file($file)) return [];
    try { $private = Yaml::parseFile($file); }
    catch (\Throwable $e) { throw new \RuntimeException('Cannot parse the private publishing override.'); }
    $values = $private['aws']['credentials'] ?? NULL;
    if (!is_array($values) || array_diff(array_keys($values), ['access_key_id','secret_access_key','session_token'])) throw new \RuntimeException('Private override requires aws.credentials with access_key_id, secret_access_key and optional session_token.');
    foreach ($values as $v) if (!is_string($v) || trim($v) === '' || preg_match('/[\x00-\x1f]/', $v)) throw new \RuntimeException('Invalid credential format in private override.');
    if (empty($values['access_key_id']) || empty($values['secret_access_key'])) throw new \RuntimeException('Private override must supply both credential keys.');
    // A complete environment credential pair always takes precedence as a unit.
    if (getenv('AWS_ACCESS_KEY_ID') || getenv('AWS_SECRET_ACCESS_KEY')) {
      if (!getenv('AWS_ACCESS_KEY_ID') || !getenv('AWS_SECRET_ACCESS_KEY')) throw new \RuntimeException('Both AWS credential environment variables are required when either is set.');
      return [];
    }
    return ['AWS_ACCESS_KEY_ID'=>$values['access_key_id'], 'AWS_SECRET_ACCESS_KEY'=>$values['secret_access_key'], 'AWS_SESSION_TOKEN'=>$values['session_token'] ?? FALSE];
  }
}
