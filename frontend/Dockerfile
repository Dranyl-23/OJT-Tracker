# syntax=docker/dockerfile:1

# --- Stage 1: build the Vue SPA ---------------------------------------------
FROM node:22-alpine AS build

WORKDIR /app

COPY package.json package-lock.json ./

RUN npm ci --no-audit --no-fund

COPY . .

# Uses .env.production: VITE_API_BASE_URL=/api (same-origin via nginx below).
RUN npm run build

# --- Stage 2: serve static assets + proxy /api to the backend ----------------
FROM nginx:1.27-alpine

ENV NGINX_RESOLVER=127.0.0.11 \
    API_UPSTREAM=backend:8000 \
    NGINX_ENVSUBST_FILTER='^(NGINX_RESOLVER|API_UPSTREAM)$'

COPY nginx.conf.template /etc/nginx/templates/default.conf.template
COPY --from=build /app/dist /usr/share/nginx/html

EXPOSE 80
