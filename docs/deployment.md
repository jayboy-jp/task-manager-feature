# Deployment (Task 6)

**Status: described and templated, NOT deployed.** No cloud account was used. What exists and has been exercised:
the container images (built and run by `docker compose` and by CI), the CI pipeline ([ci.yml](../.github/workflows/ci.yml)),
and the production safety checks of the API. What is a template only and has never been run:
[deploy/docker-compose.prod.yml](../deploy/docker-compose.prod.yml) (validated with `docker compose config`) and
[.github/workflows/deploy.yml](../.github/workflows/deploy.yml) (checked with `actionlint`). The cost figures below are
list-price estimates, not bills.

## 1. What gets deployed

Two images, built from this repository:

| Image | Dockerfile | Contents |
|---|---|---|
| `api` | `backend/Dockerfile`, target `prod` | PHP 8.3 FPM, production Composer dependencies only, no tests, entrypoint that waits for the database, migrates, then starts FPM |
| `web` | `frontend/Dockerfile` | nginx with the built SPA, the CSP and security headers, and the `/api/` FastCGI proxy to `api:9000` |

Plus a MySQL 8 database (managed). The browser talks to `web` only, so SPA and API share one origin: no CORS in
production and the refresh cookie stays `SameSite=Strict`.

## 2. AWS reference design (cheapest sensible)

| Piece | Service | Notes |
|---|---|---|
| Compute | **EC2 `t3.micro`** (free tier for the first 12 months) running `deploy/docker-compose.prod.yml` | one host is enough for the target load; ECS Fargate is the step up |
| Database | **RDS MySQL 8.4 `db.t4g.micro`**, 20 GB gp3, private subnet, security group open to the EC2 group only | `DB_SSL_CA` set to the RDS CA bundle forces TLS; automated backups 7 days |
| Registry | **GHCR** (free, used by the workflow) or **ECR** | the host pulls by tag |
| Secrets | **SSM Parameter Store** (SecureString, free) or Secrets Manager | `DB_PASSWORD`, `JWT_SECRET`, `MAIL_PASSWORD`, `ANTHROPIC_API_KEY`; rendered into the `.env` file on the host at deploy time, never stored in git or images |
| TLS and edge | **ALB + ACM certificate**, or **CloudFront** in front of the instance | terminates HTTPS; `web` listens on 127.0.0.1:8080 and the ALB targets it. Health check path `/healthz` |
| Mail | **SES** SMTP (`MAIL_HOST`, port 587, `MAIL_ENCRYPTION=tls`) | verify the sender domain (SPF, DKIM) |
| Backups | RDS snapshots + a nightly `mysqldump` to **S3** (lifecycle: 30 days) | restore drill = restore the snapshot to a new instance, point `DB_HOST` at it |
| Logs | Docker `awslogs` driver or CloudWatch agent | the API logs JSON to stderr in production, one object per request, with the request id |

Approximate monthly cost (eu-west-1, on demand): EC2 t3.micro 8 USD (0 in the free tier), RDS db.t4g.micro 13 USD + 20 GB
storage 2.5 USD, ALB 17 USD (skip it with Caddy or CloudFront for about 0-1 USD), S3 and logs under 1 USD, SES under 1 USD:
**about 25 USD per month without the ALB, 42 USD with it**.

## 3. GCP equivalent

| Piece | Service |
|---|---|
| Compute | **Cloud Run** x2 (`api` and `web`). The `web` image proxies to `api:9000` over FastCGI, so on Cloud Run run both containers in **one service** (multi-container, sidecar) or put `api` on a small GCE VM; Cloud Run services cannot speak FastCGI to each other |
| Database | **Cloud SQL for MySQL 8** (`db-f1-micro`), private IP, connected through a VPC connector or the Cloud SQL connector |
| Registry | **Artifact Registry** |
| Secrets | **Secret Manager**, mounted as environment variables on the Cloud Run revision |
| Edge | the Cloud Run HTTPS URL, or a global HTTPS load balancer with a managed certificate for a custom domain |
| CI/CD | **GitHub Actions with Workload Identity Federation** (`google-github-actions/auth`): no long-lived key, the workflow exchanges its OIDC token for a short-lived credential, pushes to Artifact Registry and runs `gcloud run deploy` |
| Cost | Cloud SQL micro about 10 USD, Cloud Run within the free tier at low traffic: **about 12-20 USD per month** |

## 4. Configuration and secrets

All configuration is environment variables (catalog: [architecture.md section 10](architecture.md), template:
[.env.example](../.env.example), production template: [deploy/.env.prod.example](../deploy/.env.prod.example)).
With `APP_ENV=production` the API **refuses to start** when `JWT_SECRET` is shorter than 32 characters or still a
development placeholder, when `DB_PASSWORD` is empty, when `APP_URL` is not an absolute http(s) URL, or when
`SEED_DEMO_DATA=true`. Create the first administrator with
`docker compose exec api php bin/console user:create --email=you@example.com --name="You" --role=admin` (a strong
password is generated and printed once). Rotating `JWT_SECRET` signs everyone out; rotating `DB_PASSWORD` needs a restart.

The frontend has no secrets: the only build-time values are `VITE_DEMO_MODE` and `VITE_DEV_MAIL_URL`, which the deploy
workflow forces to off and empty.

## 5. CI/CD flow

1. **Every push and pull request** ([ci.yml](../.github/workflows/ci.yml)): backend (composer validate and audit, PHPCS,
   PHPStan, PHPUnit on MySQL), frontend (lint, typecheck, tests, build), Node variant on PostgreSQL, OpenAPI lint, then a
   Docker Compose smoke test (build, health, headers, Playwright suite).
2. **Release** (template [deploy.yml](../.github/workflows/deploy.yml), manual `workflow_dispatch`): build and push
   `api` and `web` to GHCR tagged with the commit, then SSH to the server, set `IMAGE_TAG`, `docker compose pull` and
   `up -d --wait`. The `production` environment lets you require an approval. On GCP the last step is
   `gcloud run deploy --image ...` instead.
3. **Branch protection** should require the CI jobs before merge.

## 6. Migrations

The `api` entrypoint runs `php bin/console migrate` on every start. The migrator takes a MySQL **advisory lock**
(`GET_LOCK`), so several containers booting together apply each migration exactly once; it records a checksum per
file and refuses to run if an applied file was edited. Migrations are written to be re-runnable (MySQL DDL is not
transactional). Rule for zero-downtime releases: make schema changes backwards compatible (add, backfill, then remove in a
later release) because the old and new code run side by side for a moment. A destructive migration needs a backup first.

## 7. Rollback

Redeploy the previous image tag: set `IMAGE_TAG` to it and `docker compose up -d --wait` (images are immutable, tagged by
commit). Code rollbacks are safe as long as migrations stayed backwards compatible; there are no down-migrations, so a
bad migration is fixed forward or restored from the pre-release snapshot.

## 8. nginx and the real client IP

Rate limiting and the audit log use the address nginx gives PHP (`REMOTE_ADDR`); the application never reads
`X-Forwarded-For` itself. Behind an ALB or CDN, `REMOTE_ADDR` would be the balancer, so every user would share one rate-limit
bucket. Enable the commented block in [docker/nginx/default.conf](../docker/nginx/default.conf), trusting **only** the
balancer's subnet:

```nginx
set_real_ip_from 10.0.0.0/8;   # the VPC / load balancer range, nothing wider
real_ip_header   X-Forwarded-For;
real_ip_recursive on;
```

## 9. Scheduled jobs and backups

- **Token purge**: `docker compose exec api php bin/console tokens:purge` deletes expired refresh and reset tokens and old
  rate-limit windows. Run it daily from the host cron (`0 3 * * *`) or an EventBridge / Cloud Scheduler job. Without it
  the tables only grow; nothing breaks.
- **Backups**: RDS automated snapshots plus a nightly dump to S3 (`mysqldump --single-transaction`). Test a restore.

## 10. Hardening checklist

- [ ] HTTPS everywhere; `APP_URL` starts with `https://` (turns on `Secure` cookies and HSTS)
- [ ] `APP_ENV=production`, `SEED_DEMO_DATA=false`, a random `JWT_SECRET` (`openssl rand -base64 48`)
- [ ] Database in a private subnet, TLS on (`DB_SSL_CA`), a dedicated least-privilege user
- [ ] `real_ip` configured for the actual proxy; nothing but the proxy can reach `web`
- [ ] phpMyAdmin, Mailpit, Swagger UI and the dev profile are not deployed (the prod compose file omits them)
- [ ] Secrets in SSM / Secret Manager, not in the repository, images or CI logs
- [ ] `VITE_DEMO_MODE` off (the deploy workflow does this), `CORS_ALLOWED_ORIGINS` empty
- [ ] Rate limits left enabled; alerts on 5xx and on `auth.refresh_reuse_detected` audit entries
- [ ] OS and base images patched: rebuild weekly (`composer audit` runs in CI)
- [ ] Backups tested; token purge scheduled; log retention set
- [ ] First administrator created with `user:create`; the demo accounts do not exist
