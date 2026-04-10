# 聊天室系统 - 项目设计文档

## 1. 系统架构

```mermaid
flowchart TD
    subgraph Client["客户端"]
        A[浏览器 - 聊天室前端]
        B[浏览器 - 后台管理]
    end

    subgraph Nginx["Nginx 1.28"]
        C[反向代理 / 静态资源]
        D[WebSocket 代理]
    end

    subgraph PHP["PHP 7.4 应用层"]
        E[路由层 Router]
        F[中间件层 Middleware]
        G[控制器层 Controller]
        H[服务层 Service]
        I[模型层 Model/DAO]
    end

    subgraph Middleware["安全中间件"]
        F1[JWT 认证]
        F2[频率限制 Rate Limit]
        F3[签名验证 Anti-Tamper]
        F4[CSRF 防护]
    end

    subgraph Storage["数据存储"]
        J[(MySQL 5.7)]
        K[(Redis 8.0)]
    end

    A -->|HTTP/WS| C
    B -->|HTTP| C
    C --> E
    D --> E
    E --> F
    F --> F1 & F2 & F3 & F4
    F --> G
    G --> H
    H --> I
    I --> J
    H --> K
```

## 2. ER 图

```mermaid
erDiagram
    users {
        int id PK
        varchar username UK
        varchar password
        varchar nickname
        varchar avatar
        decimal balance
        int role
        int status
        varchar login_ip
        datetime login_at
        datetime created_at
        datetime updated_at
    }

    chat_rooms {
        int id PK
        varchar name
        varchar description
        int owner_id FK
        int max_members
        int status
        datetime created_at
    }

    chat_room_members {
        int id PK
        int room_id FK
        int user_id FK
        int role
        datetime joined_at
    }

    chat_messages {
        int id PK
        int room_id FK
        int user_id FK
        tinyint msg_type
        text content
        text extra_data
        int status
        datetime created_at
    }

    red_packets {
        int id PK
        int sender_id FK
        int room_id FK
        decimal total_amount
        int total_count
        int received_count
        decimal received_amount
        tinyint type
        varchar greeting
        tinyint status
        datetime expire_at
        datetime created_at
    }

    red_packet_records {
        int id PK
        int packet_id FK
        int user_id FK
        decimal amount
        datetime created_at
    }

    transfers {
        int id PK
        int from_user_id FK
        int to_user_id FK
        decimal amount
        varchar remark
        tinyint status
        datetime created_at
    }

    transactions {
        int id PK
        int user_id FK
        tinyint type
        decimal amount
        decimal balance_after
        varchar description
        varchar ref_type
        int ref_id
        datetime created_at
    }

    shop_items {
        int id PK
        varchar name
        varchar description
        varchar image
        decimal price
        int stock
        int sort_order
        tinyint status
        datetime created_at
    }

    orders {
        int id PK
        varchar order_no UK
        int user_id FK
        int item_id FK
        int quantity
        decimal total_price
        tinyint status
        datetime created_at
    }

    announcements {
        int id PK
        varchar title
        text content
        tinyint type
        int sort_order
        tinyint status
        datetime start_at
        datetime end_at
        int admin_id FK
        datetime created_at
    }

    site_settings {
        int id PK
        varchar group_name
        varchar key UK
        text value
        varchar description
        varchar type
        datetime updated_at
    }

    operation_logs {
        int id PK
        int user_id FK
        varchar action
        varchar module
        text detail
        varchar ip
        varchar user_agent
        datetime created_at
    }

    users ||--o{ chat_room_members : joins
    users ||--o{ chat_messages : sends
    users ||--o{ red_packets : creates
    users ||--o{ red_packet_records : receives
    users ||--o{ transfers : sends
    users ||--o{ transactions : has
    users ||--o{ orders : places
    chat_rooms ||--o{ chat_room_members : has
    chat_rooms ||--o{ chat_messages : contains
    chat_rooms ||--o{ red_packets : contains
    red_packets ||--o{ red_packet_records : has
    shop_items ||--o{ orders : ordered
```

## 3. 接口清单

### 3.1 认证模块 `/api/auth`
| 方法 | 路径 | 说明 |
|------|------|------|
| POST | /api/auth/register | 用户注册 |
| POST | /api/auth/login | 用户登录 |
| POST | /api/auth/logout | 退出登录 |
| GET  | /api/auth/profile | 获取个人信息 |
| PUT  | /api/auth/profile | 更新个人信息 |

### 3.2 聊天模块 `/api/chat`
| 方法 | 路径 | 说明 |
|------|------|------|
| GET  | /api/chat/rooms | 聊天室列表 |
| POST | /api/chat/rooms | 创建聊天室 |
| GET  | /api/chat/rooms/{id}/messages | 历史消息 |
| POST | /api/chat/rooms/{id}/messages | 发送消息 |
| GET  | /api/chat/rooms/{id}/members | 成员列表 |
| POST | /api/chat/rooms/{id}/join | 加入聊天室 |
| POST | /api/chat/rooms/{id}/leave | 离开聊天室 |

### 3.3 红包模块 `/api/redpacket`
| 方法 | 路径 | 说明 |
|------|------|------|
| POST | /api/redpacket/send | 发红包 |
| POST | /api/redpacket/grab/{id} | 抢红包 |
| GET  | /api/redpacket/{id}/detail | 红包详情 |
| GET  | /api/redpacket/my/sent | 我发出的红包 |
| GET  | /api/redpacket/my/received | 我收到的红包 |

### 3.4 转账模块 `/api/transfer`
| 方法 | 路径 | 说明 |
|------|------|------|
| POST | /api/transfer/send | 发起转账 |
| GET  | /api/transfer/records | 转账记录 |

### 3.5 商城模块 `/api/shop`
| 方法 | 路径 | 说明 |
|------|------|------|
| GET  | /api/shop/items | 商品列表 |
| POST | /api/shop/buy | 购买商品 |
| GET  | /api/shop/orders | 我的订单 |

### 3.6 公告模块 `/api/announcement`
| 方法 | 路径 | 说明 |
|------|------|------|
| GET  | /api/announcement/list | 公告列表 |
| GET  | /api/announcement/{id} | 公告详情 |

### 3.7 钱包模块 `/api/wallet`
| 方法 | 路径 | 说明 |
|------|------|------|
| GET  | /api/wallet/balance | 余额查询 |
| GET  | /api/wallet/transactions | 交易记录 |

### 3.8 后台管理 `/api/admin`
| 方法 | 路径 | 说明 |
|------|------|------|
| GET  | /api/admin/dashboard | 仪表盘数据 |
| GET  | /api/admin/users | 用户列表 |
| PUT  | /api/admin/users/{id}/status | 用户状态管理 |
| PUT  | /api/admin/users/{id}/balance | 调整余额 |
| GET  | /api/admin/settings | 获取全局设置 |
| PUT  | /api/admin/settings | 更新全局设置 |
| GET  | /api/admin/announcements | 公告管理列表 |
| POST | /api/admin/announcements | 创建公告 |
| PUT  | /api/admin/announcements/{id} | 编辑公告 |
| DELETE | /api/admin/announcements/{id} | 删除公告 |
| GET  | /api/admin/rooms | 聊天室管理 |
| PUT  | /api/admin/rooms/{id}/status | 聊天室状态 |
| GET  | /api/admin/shop/items | 商品管理列表 |
| POST | /api/admin/shop/items | 添加商品 |
| PUT  | /api/admin/shop/items/{id} | 编辑商品 |
| DELETE | /api/admin/shop/items/{id} | 删除商品 |
| GET  | /api/admin/orders | 订单管理 |
| GET  | /api/admin/logs | 操作日志 |

## 4. UI/UX 规范

### 色彩体系
- 主色调: `#2B6CB0` (深蓝)
- 辅助色: `#4299E1` (亮蓝)
- 成功色: `#38A169` (绿)
- 警告色: `#ECC94B` (黄)
- 危险色: `#E53E3E` (红)
- 红包色: `#E53E3E` / `#C53030`
- 背景色: `#F7FAFC` (浅灰蓝)
- 卡片色: `#FFFFFF`
- 文字主色: `#2D3748`
- 文字次色: `#718096`
- 边框色: `#E2E8F0`

### 字体
- 主字体: `'PingFang SC', 'Microsoft YaHei', -apple-system, sans-serif`
- 代码字体: `'Fira Code', 'Consolas', monospace`
- 标题: 18px bold / 16px bold / 14px bold
- 正文: 14px regular
- 辅助: 12px regular

### 圆角 & 阴影
- 卡片圆角: 12px
- 按钮圆角: 8px
- 输入框圆角: 8px
- 卡片阴影: `0 2px 12px rgba(0,0,0,0.08)`
- 弹窗阴影: `0 8px 32px rgba(0,0,0,0.12)`

### 间距
- 页面内边距: 24px
- 卡片内边距: 16px
- 元素间距: 8px / 12px / 16px / 24px

## 5. 安全策略

### 5.1 接口防爬
- 所有 API 请求需携带签名 Header: `X-Sign = md5(timestamp + token + secret_key)`
- 请求时间戳与服务器时间差超过 60s 拒绝
- 单 IP 频率限制: 60次/分钟 (Redis 滑动窗口)

### 5.2 防抓包
- 关键接口（红包、转账、购买）增加二次签名验证
- 敏感数据传输使用 AES 加密
- Token 绑定 IP + User-Agent 指纹

### 5.3 通用安全
- 密码 bcrypt 加密存储
- SQL 预处理防注入
- XSS 过滤 (htmlspecialchars)
- CORS 白名单控制
- JWT Token 有效期 24h，Redis 存储可主动失效
