# Stage 1: Build Angular production bundle
FROM node:24-alpine AS builder

WORKDIR /app
COPY package.json package-lock.json* ./
RUN if [ -f package-lock.json ]; then npm ci; else npm install; fi

COPY angular.json tsconfig.json tsconfig.app.json eslint.config.mjs ./
COPY public ./public
COPY src ./src

RUN npm run build

# Stage 2: Serve static SPA + reverse-proxy /api to PHP backend
FROM nginx:1.27-alpine AS runtime

COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=builder /app/dist/forest-cover/browser /usr/share/nginx/html

EXPOSE 80

HEALTHCHECK --interval=15s --timeout=5s --start-period=10s --retries=4 \
    CMD wget -q -O /dev/null http://127.0.0.1/ || exit 1
