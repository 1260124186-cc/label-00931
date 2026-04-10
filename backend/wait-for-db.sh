#!/bin/sh
# wait-for-db.sh - 等待 MySQL 就绪后执行自动安装，然后启动 PHP-FPM
set -e

host="${DB_HOST:-mysql}"

echo "Waiting for MySQL at $host:3306 ..."

max_tries=30
count=0
until php -r "
  try {
    new PDO('mysql:host=$host;port=3306', '${DB_USERNAME}', '${DB_PASSWORD}', [PDO::ATTR_TIMEOUT => 3]);
    exit(0);
  } catch (Exception \$e) {
    exit(1);
  }
" 2>/dev/null; do
  count=$((count + 1))
  if [ $count -ge $max_tries ]; then
    echo "Error: MySQL not ready after ${max_tries} attempts, starting anyway..."
    break
  fi
  echo "MySQL not ready yet (attempt $count/$max_tries)... waiting 2s"
  sleep 2
done

echo "MySQL is ready!"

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
