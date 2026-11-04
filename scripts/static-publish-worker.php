<?php
use Drupal\site_content\Publishing\{PublishSettings, PublishJobs, StaticExporter, S3Publisher};
use Symfony\Component\Process\Process;
$lock = fopen(PublishJobs::root() . '/worker.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) return;
touch(PublishJobs::root() . '/heartbeat');
try {
  foreach (array_reverse(PublishJobs::all()) as $job) {
    if ($job['status'] === 'running') {
      $job['status'] = 'failed'; $job['message'] = 'Worker interrupted. Check destination and submit a new job.'; PublishJobs::write($job);
      continue;
    }
    if ($job['status'] !== 'queued') continue;
    try {
      $c = PublishSettings::load();
      if (PublishSettings::fingerprint($c) !== $job['settings_hash']) throw new RuntimeException('Publishing settings changed after submission. Submit a new job.');
      $job['status'] = 'running'; $job['message'] = 'Exporting and validating anonymous pages.'; PublishJobs::write($job);
      $dir = PublishJobs::path($job['id']);
      $job['result'] = (new StaticExporter($c, $dir . '/site'))->run();
      $tar = new Process(['tar','-czf',$dir . '/site.tar.gz','-C',$dir . '/site','.']);
      $tar->setTimeout(300); $tar->mustRun();
      if ($job['mode'] === 'publish') {
        $job['message'] = 'Export validated. Synchronizing S3.'; PublishJobs::write($job);
        $invalidated = S3Publisher::publish($c, $dir . '/site');
        $job['status'] = $invalidated ? 'published' : 'published_cache_pending';
        $job['message'] = $invalidated ? 'Published to S3.' : 'Published to S3, but CloudFront invalidation failed. Retry invalidation in AWS.';
      } else { $job['status'] = 'exported'; $job['message'] = 'Static export ready to download. No AWS changes made.'; }
    } catch (Throwable $e) {
      $job['status'] = 'failed';
      // Only controlled application errors reach the UI. Never expose process output or secrets.
      $job['message'] = get_class($e) === RuntimeException::class ? $e->getMessage() : 'Publishing failed. Check worker availability and configuration.';
    }
    PublishJobs::write($job);
    break;
  }
} finally { flock($lock, LOCK_UN); fclose($lock); }
