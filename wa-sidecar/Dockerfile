FROM node:20-alpine

WORKDIR /app

COPY package*.json ./
# --ignore-scripts: postinstall mengunduh Chrome untuk host; Chromium tidak tersedia di image ini
RUN npm ci --omit=dev --ignore-scripts

COPY . .

EXPOSE 3001

CMD ["node", "server.js"]
