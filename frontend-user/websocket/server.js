/**
 * WebSocket 实时消息推送服务
 *
 * 架构：
 * - 订阅 Redis 频道 chatroom:ws:broadcast
 * - PHP 后端发消息时 PUBLISH 到该频道
 * - 本服务将消息实时推送给对应房间的 WebSocket 客户端
 * - 支持 JWT 认证，复用 PHP 后端的 jwt_secret
 */

const { WebSocketServer } = require('ws');
const Redis = require('ioredis');
const jwt = require('jsonwebtoken');
const http = require('http');
const url = require('url');

// ========== 配置 ==========
const WS_PORT = parseInt(process.env.WS_PORT || '8082');
const REDIS_HOST = process.env.REDIS_HOST || '127.0.0.1';
const REDIS_PORT = parseInt(process.env.REDIS_PORT || '6379');
const REDIS_PASSWORD = process.env.REDIS_PASSWORD || '';
const REDIS_PREFIX = process.env.REDIS_PREFIX || 'chatroom:';
const JWT_SECRET = process.env.JWT_SECRET || 'ChatRoom_JWT_Secret_2024_Kx9mP2vL!@#$';
const HEARTBEAT_INTERVAL = 30000; // 30秒心跳检测

// ========== Redis 连接 ==========
const redisConfig = {
    host: REDIS_HOST,
    port: REDIS_PORT,
    password: REDIS_PASSWORD || undefined,
    retryStrategy: (times) => Math.min(times * 200, 5000),
};

// 订阅用的 Redis 连接（subscribe 模式下不能执行其他命令）
const redisSub = new Redis(redisConfig);
// 普通命令用的 Redis 连接
const redisClient = new Redis(redisConfig);

// ========== 房间管理 ==========
// rooms: Map<roomId, Set<ws>>
const rooms = new Map();

function addToRoom(roomId, ws) {
    if (!rooms.has(roomId)) rooms.set(roomId, new Set());
    rooms.get(roomId).add(ws);
}

function removeFromRoom(roomId, ws) {
    const room = rooms.get(roomId);
    if (room) {
        room.delete(ws);
        if (room.size === 0) rooms.delete(roomId);
    }
}

function broadcastToRoom(roomId, data, excludeWs = null) {
    const room = rooms.get(roomId);
    if (!room) return;
    const payload = typeof data === 'string' ? data : JSON.stringify(data);
    for (const client of room) {
        if (client !== excludeWs && client.readyState === 1) {
            client.send(payload);
        }
    }
}

// ========== JWT 验证 ==========
function verifyToken(token) {
    try {
        const decoded = jwt.verify(token, JWT_SECRET);
        return decoded;
    } catch (e) {
        return null;
    }
}

// ========== HTTP 服务器 + WebSocket ==========
const server = http.createServer((req, res) => {
    // 健康检查端点
    if (req.url === '/health') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({
            status: 'ok',
            connections: countConnections(),
            rooms: rooms.size,
            uptime: process.uptime(),
        }));
        return;
    }
    res.writeHead(404);
    res.end();
});

const wss = new WebSocketServer({ server });

function countConnections() {
    let count = 0;
    for (const room of rooms.values()) count += room.size;
    return count;
}

// ========== WebSocket 连接处理 ==========
wss.on('connection', (ws, req) => {
    const params = url.parse(req.url, true).query;
    const token = params.token;

    // 验证 JWT
    const user = verifyToken(token);
    if (!user) {
        ws.send(JSON.stringify({ type: 'error', message: '认证失败' }));
        ws.close(4001, 'Unauthorized');
        return;
    }

    ws.userId = user.user_id || user.sub;
    ws.nickname = user.nickname || '';
    ws.currentRoom = null;
    ws.isAlive = true;

    // 发送连接成功
    ws.send(JSON.stringify({
        type: 'connected',
        data: { user_id: ws.userId, nickname: ws.nickname },
    }));

    // 心跳 pong
    ws.on('pong', () => { ws.isAlive = true; });

    // 消息处理
    ws.on('message', async (raw) => {
        try {
            const msg = JSON.parse(raw.toString());
            await handleClientMessage(ws, msg);
        } catch (e) {
            ws.send(JSON.stringify({ type: 'error', message: '消息格式错误' }));
        }
    });

    // 断开连接
    ws.on('close', () => {
        if (ws.currentRoom) {
            removeFromRoom(ws.currentRoom, ws);
            // 从 Redis 在线集合中移除
            redisClient.srem(`${REDIS_PREFIX}room:online:${ws.currentRoom}`, String(ws.userId)).catch(() => {});
            // 广播用户离线
            broadcastToRoom(ws.currentRoom, {
                type: 'user_offline',
                data: { user_id: ws.userId, nickname: ws.nickname },
            });
        }
    });
});

// ========== 客户端消息处理 ==========
async function handleClientMessage(ws, msg) {
    switch (msg.type) {
        case 'join_room': {
            const roomId = parseInt(msg.room_id);
            if (!roomId) return;

            // 离开旧房间
            if (ws.currentRoom && ws.currentRoom !== roomId) {
                removeFromRoom(ws.currentRoom, ws);
                redisClient.srem(`${REDIS_PREFIX}room:online:${ws.currentRoom}`, String(ws.userId)).catch(() => {});
                broadcastToRoom(ws.currentRoom, {
                    type: 'user_offline',
                    data: { user_id: ws.userId, nickname: ws.nickname },
                });
            }

            // 加入新房间
            ws.currentRoom = roomId;
            addToRoom(roomId, ws);

            // Redis 在线集合
            await redisClient.sadd(`${REDIS_PREFIX}room:online:${roomId}`, String(ws.userId));
            await redisClient.expire(`${REDIS_PREFIX}room:online:${roomId}`, 300);

            // 获取在线人数
            const count = await redisClient.scard(`${REDIS_PREFIX}room:online:${roomId}`);

            ws.send(JSON.stringify({
                type: 'room_joined',
                data: { room_id: roomId, online_count: count },
            }));

            // 广播用户上线
            broadcastToRoom(roomId, {
                type: 'user_online',
                data: { user_id: ws.userId, nickname: ws.nickname, online_count: count },
            }, ws);
            break;
        }

        case 'heartbeat': {
            if (ws.currentRoom) {
                await redisClient.sadd(`${REDIS_PREFIX}room:online:${ws.currentRoom}`, String(ws.userId));
                await redisClient.expire(`${REDIS_PREFIX}room:online:${ws.currentRoom}`, 300);
                const count = await redisClient.scard(`${REDIS_PREFIX}room:online:${ws.currentRoom}`);
                ws.send(JSON.stringify({
                    type: 'heartbeat_ack',
                    data: { online_count: count },
                }));
            }
            break;
        }

        case 'ping': {
            ws.send(JSON.stringify({ type: 'pong' }));
            break;
        }
    }
}

// ========== Redis Pub/Sub 订阅 ==========
const CHANNEL = `${REDIS_PREFIX}ws:broadcast`;

redisSub.subscribe(CHANNEL, (err) => {
    if (err) {
        console.error('[Redis] 订阅失败:', err.message);
        process.exit(1);
    }
    console.log(`[Redis] 已订阅频道: ${CHANNEL}`);
});

redisSub.on('message', (channel, message) => {
    if (channel !== CHANNEL) return;
    try {
        const data = JSON.parse(message);
        const roomId = data.room_id;
        if (roomId) {
            broadcastToRoom(roomId, {
                type: data.type || 'new_message',
                data: data.data || data,
            });
        }
    } catch (e) {
        console.error('[Redis] 消息解析失败:', e.message);
    }
});

// ========== 心跳检测（清理死连接） ==========
const heartbeatCheck = setInterval(() => {
    wss.clients.forEach((ws) => {
        if (!ws.isAlive) {
            if (ws.currentRoom) {
                removeFromRoom(ws.currentRoom, ws);
                redisClient.srem(`${REDIS_PREFIX}room:online:${ws.currentRoom}`, String(ws.userId)).catch(() => {});
            }
            return ws.terminate();
        }
        ws.isAlive = false;
        ws.ping();
    });
}, HEARTBEAT_INTERVAL);

wss.on('close', () => clearInterval(heartbeatCheck));

// ========== 启动 ==========
server.listen(WS_PORT, '0.0.0.0', () => {
    console.log(`[WebSocket] 服务已启动，端口: ${WS_PORT}`);
    console.log(`[WebSocket] Redis: ${REDIS_HOST}:${REDIS_PORT}`);
    console.log(`[WebSocket] 健康检查: http://0.0.0.0:${WS_PORT}/health`);
});

// 优雅退出
process.on('SIGTERM', () => {
    console.log('[WebSocket] 收到 SIGTERM，正在关闭...');
    wss.close();
    redisSub.disconnect();
    redisClient.disconnect();
    server.close(() => process.exit(0));
});

process.on('SIGINT', () => {
    console.log('[WebSocket] 收到 SIGINT，正在关闭...');
    wss.close();
    redisSub.disconnect();
    redisClient.disconnect();
    server.close(() => process.exit(0));
});
