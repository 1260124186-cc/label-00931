# ============================================
# WebSocket 服务 Dockerfile - Node.js
# ============================================
FROM node:18-alpine

WORKDIR /app

COPY package.json ./
RUN npm install --production

COPY server.js ./

EXPOSE 8082

CMD ["node", "server.js"]
