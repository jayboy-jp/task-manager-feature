# syntax=docker/dockerfile:1
#
# The `web` image: Vite build of the React SPA served by nginx, which also
# forwards /api/ to the PHP-FPM container.
#
# The build context is the REPOSITORY ROOT (docker-compose.yml: context ".") so
# that docker/nginx/ can be copied next to the SPA; only frontend/ and
# docker/nginx/ are used (see the root .dockerignore).

# ---- build ------------------------------------------------------------------
FROM node:22-alpine AS build
WORKDIR /app

# Dependencies first: this layer is cached until package-lock.json changes.
COPY frontend/package.json frontend/package-lock.json ./
RUN --mount=type=cache,target=/root/.npm \
    npm ci --no-audit --no-fund

COPY frontend/ ./
# The API types (src/lib/api-types.ts) are generated and committed, so the build
# does not need docs/openapi.yaml. `npm run build` type-checks, then bundles.
# The only configuration baked into the bundle (docker-compose.yml passes them, see .env.example).
ARG VITE_DEMO_MODE=false
ARG VITE_DEV_MAIL_URL=
ENV VITE_DEMO_MODE=$VITE_DEMO_MODE VITE_DEV_MAIL_URL=$VITE_DEV_MAIL_URL
RUN npm run build

# ---- runtime ----------------------------------------------------------------
FROM nginx:stable-alpine AS runtime

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/snippets/ /etc/nginx/snippets/
COPY --from=build /app/dist /usr/share/nginx/html

EXPOSE 80
HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=5 \
    CMD ["wget", "-q", "--spider", "http://127.0.0.1/healthz"]
