<?php
/** Environment-driven settings shared by Docker Compose and ECS. */
$project_root = dirname($app_root);
$settings['config_sync_directory'] = $project_root . '/config/sync';
$settings['file_public_path'] = 'sites/default/files';
$settings['file_private_path'] = getenv('DRUPAL_PRIVATE_PATH') ?: $project_root . '/private';
$settings['hash_salt'] = getenv('DRUPAL_HASH_SALT') ?: (is_readable($project_root . '/.secrets/hash_salt') ? trim(file_get_contents($project_root . '/.secrets/hash_salt')) : '');
foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DRUPAL_HASH_SALT', 'DRUPAL_TRUSTED_HOSTS'] as $required) {
  if (!getenv($required)) { throw new \RuntimeException('Missing required environment setting: ' . $required); }
}
$databases['default']['default'] = [
  'database' => getenv('DB_NAME'), 'username' => getenv('DB_USER'),
  'password' => getenv('DB_PASSWORD'), 'host' => getenv('DB_HOST'),
  'port' => getenv('DB_PORT') ?: '3306', 'driver' => 'mysql',
  'namespace' => 'Drupal\\mysql\\Driver\\Database\\mysql',
  'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
  'prefix' => '',
];
if (getenv('APP_ENV') !== 'local') {
  $ca = getenv('DB_SSL_CA') ?: '/app/docker/rds-global-bundle.pem';
  if (!is_readable($ca)) { throw new \RuntimeException('RDS CA certificate missing'); }
  $databases['default']['default']['pdo'] = [\PDO::MYSQL_ATTR_SSL_CA => $ca, \PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => TRUE];
}
$settings['trusted_host_patterns'] = array_map(static fn($host) => '^' . preg_quote(trim($host), '/') . '$', explode(',', getenv('DRUPAL_TRUSTED_HOSTS')));
if ($proxies = getenv('TRUSTED_PROXY_CIDRS')) {
  $settings['reverse_proxy'] = TRUE;
  $settings['reverse_proxy_addresses'] = array_map('trim', explode(',', $proxies));
  $settings['reverse_proxy_trusted_headers'] = \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_FOR | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_PROTO | \Symfony\Component\HttpFoundation\Request::HEADER_X_FORWARDED_PORT;
}
$config['automated_cron.settings']['interval'] = 0;
$config['system.logging']['error_level'] = 'hide';
