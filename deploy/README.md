# deploy/

**Templates, never executed.** Nothing here has been run against a real server or cloud account. They exist so the
deployment story of [docs/deployment.md](../docs/deployment.md) (Task 6) is concrete and reviewable.

| File | Purpose |
|---|---|
| `docker-compose.prod.yml` | Production-shaped stack: registry images, external MySQL, no phpMyAdmin or Mailpit, restart policies, loopback-only port |
| `.env.prod.example` | The variables that file requires (secrets left empty) |
| `../.github/workflows/deploy.yml` | Manual (`workflow_dispatch`) workflow: build and push both images to GHCR, then deploy over SSH |

Validate the compose template without a server:

```bash
REGISTRY_IMAGE_PREFIX=ghcr.io/x/y APP_URL=https://t.example.com DB_HOST=h DB_USERNAME=u DB_PASSWORD=p \
JWT_SECRET=$(openssl rand -base64 48) MAIL_HOST=smtp MAIL_FROM_ADDRESS=a@b.c \
docker compose -f deploy/docker-compose.prod.yml config --quiet
```

The `api` container migrates the database on start (advisory lock), refuses to start with a development secret or demo
seeding in production, and logs JSON to stderr. Put a TLS-terminating proxy in front of `web` and read
"nginx real client IP" in the deployment guide before exposing it.
