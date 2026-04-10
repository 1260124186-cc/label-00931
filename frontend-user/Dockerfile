# ============================================
# Frontend + Nginx 网关 Dockerfile
# 跨平台镜像：同时支持 linux/amd64 和 linux/arm64
# 国内拉取失败时可在 docker-compose 中设置 NGINX_BASE 为镜像地址
# ============================================
ARG NGINX_BASE=nginx:stable-alpine
FROM ${NGINX_BASE}

# 删除默认配置
RUN rm -f /etc/nginx/conf.d/default.conf

# 复制 Nginx 配置
COPY nginx.conf /etc/nginx/conf.d/chatroom.conf

# 准备 web root 目录（与 backend/public 对应）
RUN mkdir -p /var/www/html/public

# 复制前端文件到 web root
COPY index.html /var/www/html/public/
COPY assets/ /var/www/html/public/assets/
COPY admin/ /var/www/html/public/admin/

EXPOSE 80

CMD ["nginx", "-g", "daemon off;"]
