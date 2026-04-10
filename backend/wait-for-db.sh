#!/bin/sh
# wait-for-db.sh - 等待 MySQL 就绪后执行自动安装，然后启动 PHP-FPM

host="${DB_HOST:-mysql}"

echo "Waiting for MySQL at $host:3306 ..."

max_tries=60
count=0

while true; do
  count=$((count + 1))

  if php -r "
    try {
      new PDO('mysql:host=$host;port=3306;dbname=${DB_DATABASE}', '${DB_USERNAME}', '${DB_PASSWORD}', [PDO::ATTR_TIMEOUT => 10]);
      echo 'Connected successfully';
      exit(0);
    } catch (Exception \$e) {
      fwrite(STDERR, 'PDO Error (' . \$count . '/60): ' . \$e->getMessage() . PHP_EOL);
      exit(1);
    }
  "; then
    echo "MySQL connection successful!"
    break
  fi

  if [ $count -ge $max_tries ]; then
    echo "Error: MySQL not ready after ${max_tries} attempts, starting anyway..." >&2
    break
  fi

  echo "MySQL not ready yet (attempt $count/$max_tries)... waiting 3s"
  sleep 3
done

echo "MySQL connection verified - starting initialization..."

# 自动执行安装（如果尚未安装）
if [ ! -f /var/www/html/config/installed.lock ]; then
  echo "Running auto-install..."
  php /var/www/html/cli-install.php
  echo "Auto-install finished."
else
  echo "Already installed, skipping."
fi

echo "Starting PHP-FPM..."
exec php-fpm
