<?php
// ALB health probes use a target IP Host header, so avoid Drupal host validation here.
header('Content-Type: text/plain');
try {
  $options = [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
  if (getenv('APP_ENV') !== 'local') {
    $options[PDO::MYSQL_ATTR_SSL_CA] = getenv('DB_SSL_CA') ?: '/app/docker/rds-global-bundle.pem';
    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
  }
  $db = new PDO('mysql:host=' . getenv('DB_HOST') . ';port=' . (getenv('DB_PORT') ?: 3306) . ';dbname=' . getenv('DB_NAME'), getenv('DB_USER'), getenv('DB_PASSWORD'), $options);
  $db->query('SELECT 1 FROM key_value LIMIT 1');
  if (!is_writable(__DIR__ . '/sites/default/files')) { throw new RuntimeException('Storage unavailable'); }
  echo "ok\n";
} catch (Throwable $e) { http_response_code(503); echo "unavailable\n"; }
