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

COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist /usr/share/nginx/html

EXPOSE 80
