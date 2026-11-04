<?php
namespace Drupal\site_content\Publishing;

final class PublishJobs {
  public static function root(): string {
    $root = getenv('STATIC_PUBLISH_WORK_DIR') ?: '/var/site-publish';
    if (!is_dir($root) && !mkdir($root, 0700, TRUE)) throw new \RuntimeException('Publishing workspace is unavailable.');
    return $root;
  }
  public static function path(string $id): string {
    if (!preg_match('/^[a-f0-9]{32}$/D', $id)) throw new \InvalidArgumentException('Invalid publication identifier.');
    return self::root() . '/' . $id;
  }
  public static function read(string $id): array {
    $path = self::path($id) . '/job.json';
    if (!is_file($path)) throw new \RuntimeException('Publication job not found.');
    return json_decode(file_get_contents($path), TRUE, 512, JSON_THROW_ON_ERROR);
  }
  public static function write(array $job): void {
    $path = self::path($job['id']) . '/job.json';
    $job['updated'] = time();
    file_put_contents($path . '.tmp', json_encode($job, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);
    chmod($path . '.tmp', 0600);
    rename($path . '.tmp', $path);
  }
  public static function all(): array {
    $jobs = [];
    foreach (glob(self::root() . '/*/job.json') as $path) $jobs[] = json_decode(file_get_contents($path), TRUE, 512, JSON_THROW_ON_ERROR);
    usort($jobs, fn($a,$b) => $b['created'] <=> $a['created']);
    return $jobs;
  }
  public static function enqueue(string $mode, array $settings, int $uid): string {
    if (!in_array($mode, ['export','publish'], TRUE)) throw new \InvalidArgumentException('Invalid publishing mode.');
    if ($mode === 'publish') PublishSettings::assertPublishable($settings);
    $lock = fopen(self::root() . '/queue.lock', 'c');
    flock($lock, LOCK_EX);
    try {
      foreach (self::all() as $job) if (in_array($job['status'], ['queued','running'], TRUE)) throw new \RuntimeException('A publication is already queued or running.');
      $id = bin2hex(random_bytes(16));
      mkdir(self::path($id), 0700);
      self::write(['id'=>$id, 'mode'=>$mode, 'uid'=>$uid, 'created'=>time(), 'status'=>'queued', 'message'=>'Waiting for the publishing worker.', 'settings_hash'=>PublishSettings::fingerprint($settings), 'destination'=>$mode === 'publish' ? PublishSettings::destination($settings) : 'Export only']);
      return $id;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
  }
}
