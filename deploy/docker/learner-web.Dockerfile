# syntax=docker/dockerfile:1.7
# Lumora learner app for the web (Expo static export). Build context: repository root.
FROM node:22-alpine AS build
WORKDIR /repo
RUN corepack enable
COPY package.json pnpm-workspace.yaml pnpm-lock.yaml .npmrc ./
COPY packages ./packages
COPY apps/learner/package.json apps/learner/package.json
RUN pnpm install --frozen-lockfile --filter @lumora/learner...
COPY apps/learner ./apps/learner
ARG EXPO_PUBLIC_API_URL
ENV EXPO_PUBLIC_API_URL=$EXPO_PUBLIC_API_URL CI=1
RUN pnpm --filter @lumora/learner run build

FROM nginx:1.27-alpine
COPY deploy/docker/learner-web.nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /repo/apps/learner/dist /usr/share/nginx/html
