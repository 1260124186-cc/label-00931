# 聊天室系统

## How to Run

### Docker 部署（推荐）

#### 环境要求

- Docker 20.10+
- Docker Compose V2+
- 支持 ARM（Apple Silicon M1/M2/M3）和 X86（Intel/AMD）架构

#### 一键启动

```bash
# 克隆项目后，在根目录执行
docker-compose up --build -d
```

本项目默认使用 Docker Hub 官方镜像（`php:7.4-fpm`、`nginx:stable-alpine`）。国内拉取慢或出现 429 时，可在 `docker-compose.yml` 中将 `PHP_BASE`、`NGINX_BASE` 改为国内镜像，例如 `docker.xuanyuan.me/library/php:7.4-fpm` 与 `docker.xuanyuan.me/library/nginx:stable-alpine`。

启动后访问：
- **前台聊天室**：`http://localhost:8081`（用户注册/登录、聊天、红包、转账、商城等）
- **后台管理**：`http://localhost:8081/admin/`（未登录会跳转到 `http://localhost:8081/admin/login.html`）

首次访问会自动完成数据库建表和初始数据导入，无需手动导入 SQL。

#### 停止 / 重启

```bash
# 停止
docker-compose down

# 停止并清除数据卷（重置数据库）
docker-compose down -v

# 重启
docker-compose restart
```

#### 查看日志

```bash
# 查看所有服务日志
docker-compose logs -f

# 查看单个服务日志
docker-compose logs -f backend
docker-compose logs -f nginx
docker-compose logs -f mysql
docker-compose logs -f redis
```

本地未使用 Docker 时，在项目根目录下执行：

```bash
cd backend && php database/cleanup_duplicates.php
```

#### 验证镜像跨平台支持

```bash
# 验证 PHP 镜像支持 ARM
docker pull --platform linux/arm64 php:7.4-fpm

# 验证 Nginx 镜像支持 ARM
docker pull --platform linux/arm64 nginx:stable-alpine

# 验证 Redis 镜像支持 ARM
docker pull --platform linux/arm64 redis:7-alpine

# MySQL 5.7 官方不支持 ARM64，通过 docker-compose 中
# platform: linux/amd64 配置使用 Rosetta 2 模拟运行
docker pull --platform linux/amd64 mysql:5.7
```

#### Docker 服务架构

| 容器 | 镜像 | 端口 | 说明 |
|------|------|------|------|
| chatroom-nginx | nginx:stable-alpine | 8081 | Nginx 网关 + 前端静态文件 |
| chatroom-backend | php:7.4-fpm | 9000（内部） | PHP-FPM 后端 |
| chatroom-websocket | node:18-alpine | 8082（内部） | WebSocket 实时消息推送 |
| chatroom-mysql | mysql:5.7 | 3306 | MySQL 数据库（x86 模拟） |
| chatroom-redis | redis:7-alpine | 6379 | Redis 缓存 |

> **Mac 用户说明**：Mac 无法使用宝塔面板部署，请使用上述 Docker 方式部署。

---

## Services

| 服务 | 说明 | 地址 |
|------|------|------|
| 前台聊天室 | 用户端，聊天/红包/转账/商城 | `http://localhost:8081` |
| 后台管理 | 管理端，全局设置/用户/公告/商品管理；入口 `admin/`，登录页 `admin/login.html` | `http://localhost:8081/admin/` |
| API 接口 | RESTful API | `/api/*` |
| MySQL | 数据库 | `localhost:3306` |
| Redis | 缓存/限流/会话 | `localhost:6379` |

## 测试账号

| 角色 | 用户名 | 密码 | 说明 |
|------|--------|------|------|
| 管理员 | `admin` | `password` | 拥有后台管理权限，初始余额 ¥10000；请从 **后台登录页** `http://localhost:8081/admin/login.html` 登录 |

> 普通用户可通过前台 `http://localhost:8081` 注册页面自行注册，注册即赠送 ¥100 初始余额（金额可在后台「全局设置」中配置）。

## 题目内容

我需要开发一个聊天室 PHP版本 有红包转账 购买 等等一系列的功能

并且需要开发后台 需要全局控制网站参数   需要开发公告 后台可设置  信息尽量存储mysql  增加安全性防止接口被爬虫和抓包

使用访问域名 直接导入数据库不需要我手动导入

我使用的是宝塔面板  配置如下
Nginx 1.28.0   MySQL 5.7.44
phpMyAdmin 5.2
Redis 8.0.4  PHP 7.4.33      域名：gg.gmpanai.com      数据库账号gg_gmpanai_com密码Rhky9aA8ryyNZzzF

---

## 项目介绍

PHP 全栈在线聊天室系统，纯手写轻量框架，无第三方依赖，开箱即用。

### 技术栈

- **后端**：PHP 7.4 + 自研轻量 MVC 框架 + MySQL 5.7 + Redis
- **前端**：原生 JavaScript SPA（无框架依赖）
- **实时通信**：Node.js WebSocket 服务 + Redis Pub/Sub
- **服务器**：Nginx

### 项目结构

```
├── backend/                    # 后端 PHP 项目
│   ├── app/
│   │   ├── Controllers/        # 控制器层
│   │   │   ├── Admin/          # 后台管理控制器
│   │   │   │   ├── AnnouncementController.php
│   │   │   │   ├── DashboardController.php
│   │   │   │   ├── LogController.php
│   │   │   │   ├── OrderController.php
│   │   │   │   ├── RoomController.php
│   │   │   │   ├── SettingController.php
│   │   │   │   ├── ShopController.php
│   │   │   │   └── UserController.php
│   │   │   ├── AnnouncementController.php
│   │   │   ├── AuthController.php
│   │   │   ├── BaseController.php
│   │   │   ├── ChatController.php
│   │   │   ├── RedPacketController.php
│   │   │   ├── ShopController.php
│   │   │   ├── TransferController.php
│   │   │   └── WalletController.php
│   │   ├── Helpers/            # 工具类
│   │   │   ├── Database.php
│   │   │   ├── JWT.php
│   │   │   ├── Logger.php
│   │   │   ├── OperationLog.php
│   │   │   ├── RedisClient.php
│   │   │   ├── Request.php
│   │   │   ├── Response.php
│   │   │   ├── RsaHelper.php   # RSA 公钥/解密（登录密码加密传输）
│   │   │   ├── RsaKey.php      # RSA 密钥对管理
│   │   │   └── Router.php
│   │   └── Middleware/         # 中间件
│   │       ├── AdminMiddleware.php
│   │       ├── AuthMiddleware.php
│   │       └── SecurityMiddleware.php
│   ├── config/                 # 配置文件
│   │   ├── app.php
│   │   ├── database.php
│   │   └── routes.php
│   ├── database/               # SQL 建表脚本与数据维护
│   │   ├── schema.sql
│   │   └── cleanup_duplicates.php   # 清理重复默认数据（商品/公告/聊天室各保留一条）
│   ├── public/                 # Web 根目录（Nginx 指向此处）
│   │   ├── .htaccess
│   │   └── index.php           # 应用入口
│   ├── storage/                # 日志/上传/缓存（运行时写入）
│   │   ├── cache/
│   │   ├── keys/               # RSA 密钥对（首次获取公钥时自动生成）
│   │   ├── logs/
│   │   └── uploads/
│   ├── .dockerignore
│   ├── Dockerfile
│   ├── cli-install.php         # 命令行安装脚本（Docker 启动时调用）
│   ├── install.php             # 浏览器访问时自动安装
│   ├── nginx.conf              # 非 Docker 部署参考
│   └── wait-for-db.sh          # 等待 MySQL 就绪后启动 PHP-FPM
├── frontend-user/              # 前端用户端 + Nginx 网关
│   ├── index.html              # 聊天室入口（用户端 SPA）
│   ├── admin/
│   │   ├── index.html          # 后台管理 SPA 入口
│   │   └── login.html          # 后台管理员登录页
│   ├── assets/
│   │   ├── css/
│   │   │   ├── admin.css       # 后台样式
│   │   │   └── style.css       # 前台样式
│   │   ├── img/                # 图片资源
│   │   └── js/
│   │       ├── admin.js        # 后台业务逻辑
│   │       ├── admin-auth.js   # 后台认证与登录态
│   │       ├── api.js          # 通用 API 封装（含 RSA 加密）
│   │       └── app.js          # 前台聊天室逻辑
│   ├── websocket/              # WebSocket 实时推送服务
│   │   ├── server.js
│   │   ├── package.json
│   │   └── Dockerfile
│   ├── .dockerignore
│   ├── Dockerfile              # 前端静态 + Nginx 网关镜像
│   └── nginx.conf              # Nginx 配置（/api 转发后端、/ws 转发 WebSocket）
├── docs/
│   └── project_design.md       # 设计文档
├── docker-compose.yml
└── README.md
```

### 功能模块

**用户端**
- 用户注册/登录（JWT 认证）
- 多聊天室（加入/离开/创建）
- 实时消息（WebSocket 推送 + 轮询降级）
- 发红包（拼手气/普通）& 抢红包
- 用户间转账
- 商城购买
- 钱包余额 & 交易流水
- 公告展示

**后台管理**
- 仪表盘数据统计
- 用户管理（禁用/启用/调整余额）
- 聊天室管理（开放/关闭）
- 公告管理（CRUD，支持普通/紧急/滚动类型）
- 商品管理（CRUD）
- 订单管理
- 全局参数设置（网站名称、红包限额、转账限额、注册赠送金额、API 频率限制等）
- 操作日志

### 安全防护

- **登录/注册密码加密传输**：前端请求公钥后使用 RSA-OAEP 加密密码，仅传 `password_encrypted`，后端私钥解密后校验，避免明文抓包
- JWT Token 认证 + Redis 黑名单主动失效
- API 签名验证（`X-Sign = md5(timestamp + token + secret_key)`；未传 X-Sign 时后端跳过校验便于调试；登录/注册/公钥/公告列表等接口豁免签名）
- IP 频率限制（Redis 滑动窗口，次数/分钟由后台「全局设置」配置，默认 60 次/分钟）
- 密码 bcrypt 加密存储
- PDO 预处理防 SQL 注入
- XSS 过滤（htmlspecialchars）
- Nginx 禁止访问 config/database/storage/app 等敏感目录
- 全局异常处理 + 日志记录

### API 接口概览

| 模块 | 路径前缀 | 说明 |
|------|----------|------|
| 认证 | `/api/auth/*` | 公钥 `GET /api/auth/public-key`、注册/登录/退出/个人信息/更新资料 |
| 聊天 | `/api/chat/*` | 聊天室/消息/成员 |
| 红包 | `/api/redpacket/*` | 发红包/抢红包/详情/我发出的/我收到的 |
| 转账 | `/api/transfer/*` | 发起转账/记录 |
| 商城 | `/api/shop/*` | 商品列表/购买/订单 |
| 公告 | `/api/announcement/*` | 公告列表 `list`、详情 `{id}`（均无需登录） |
| 钱包 | `/api/wallet/*` | 余额/交易记录 |
| 后台 | `/api/admin/*` | 仪表盘/用户/设置/公告/商品/订单/日志管理 |
