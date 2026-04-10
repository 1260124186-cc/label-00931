# ============================================
# Backend Dockerfile - PHP-FPM 7.4
# 跨平台镜像：同时支持 linux/amd64 和 linux/arm64
# 若拉取失败（网络/EOF），可指定镜像：docker-compose build --build-arg PHP_BASE=docker.m.daocloud.io/docker.io/library/php:7.4-fpm backend
# ============================================
ARG PHP_BASE=php:7.4-fpm
FROM ${PHP_BASE} AS base

# 安装系统依赖和 PHP 扩展
RUN apt-get update && apt-get install -y --no-install-recommends \
        libicu-dev \
        libonig-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-install \
        pdo_mysql \
        mbstring \
        opcache \
        intl \
    && pecl install redis-5.3.7 \
    && docker-php-ext-enable redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

# PHP 配置优化
RUN { \
        echo 'opcache.enable=1'; \
        echo 'opcache.memory_consumption=128'; \
        echo 'opcache.max_accelerated_files=10000'; \
        echo 'opcache.validate_timestamps=0'; \
    } > /usr/local/etc/php/conf.d/opcache.ini \
    && { \
        echo 'date.timezone=Asia/Shanghai'; \
        echo 'upload_max_filesize=10M'; \
        echo 'post_max_size=12M'; \
        echo 'memory_limit=256M'; \
        echo 'max_execution_time=60'; \
    } > /usr/local/etc/php/conf.d/custom.ini

WORKDIR /var/www/html

# 复制后端代码
COPY . /var/www/html/

# 创建必要目录并设置权限
RUN mkdir -p storage/logs storage/uploads storage/cache \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 storage/ config/ \
    && chmod +x wait-for-db.sh

EXPOSE 9000

CMD ["sh", "wait-for-db.sh", "mysql", "php-fpm"]
