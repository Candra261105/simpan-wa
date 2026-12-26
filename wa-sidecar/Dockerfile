FROM node:22-bookworm-slim

WORKDIR /app
ENV PUPPETEER_SKIP_DOWNLOAD=true \
    PUPPETEER_EXECUTABLE_PATH=/usr/bin/chromium
RUN apt-get update && apt-get install -y --no-install-recommends chromium ca-certificates fonts-liberation \
    && rm -rf /var/lib/apt/lists/*

COPY package*.json ./
# --ignore-scripts: postinstall mengunduh Chrome untuk host; Chromium tidak tersedia di image ini
RUN npm ci --omit=dev --ignore-scripts

COPY . .
RUN mkdir -p sessions logs && chown -R node:node /app
USER node

EXPOSE 3001

CMD ["node", "server.js"]
