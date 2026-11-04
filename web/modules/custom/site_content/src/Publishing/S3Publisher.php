<?php
namespace Drupal\site_content\Publishing;
use Symfony\Component\Process\Process;
final class S3Publisher {
  /** The injectable runner permits testing without contacting AWS. */
  public static function publish(array $c, string $output, ?callable $runner = NULL): bool {
    PublishSettings::assertPublishable($c);
    if (!is_file($output . '/index.html') || !is_file($output . '/sitemap.xml')) throw new \RuntimeException('Validated static export is missing.');
    $env = PublishSettings::credentials() + ['AWS_PAGER'=>'', 'AWS_EC2_METADATA_DISABLED'=>getenv('AWS_EC2_METADATA_DISABLED') ?: 'false'];
    $runner ??= static function(array $args) use ($env): bool {
      $process = new Process($args, NULL, $env);
      $process->setTimeout(1800);
      $process->disableOutput();
      return $process->run() === 0;
    };
    $args = ['aws','s3','sync',$output,PublishSettings::destination($c),'--no-follow-symlinks','--only-show-errors','--cache-control','public,max-age=300','--region',$c['aws']['region']];
    if (!$runner($args)) throw new \RuntimeException('S3 upload failed. Obsolete-file deletion was not started. Check AWS permissions and worker credentials.');
    if ($c['publish']['delete_obsolete_files'] && !$runner([...$args, '--delete'])) throw new \RuntimeException('Upload succeeded, but S3 cleanup failed. The destination may contain obsolete files; retry publishing.');
    if ($c['aws']['cloudfront_distribution_id'] !== '') return $runner(['aws','cloudfront','create-invalidation','--distribution-id',$c['aws']['cloudfront_distribution_id'],'--paths','/*','--region',$c['aws']['region']]);
    return TRUE;
  }
}
