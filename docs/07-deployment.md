# 07 · Deployment

## Front end — AWS Amplify (`alfafln-frontend`)
1. Amplify console → *Host web app* → GitHub → `GETI-EDU/alfafln-frontend`; branches `main` (production) and `develop` (staging).
2. Build settings come from `amplify.yml` (`npm ci && npm run build`, output `dist/`).
3. Environment variable per branch: `VITE_API_BASE_URL = https://<api-domain>/api/v1`.
4. Rewrites and redirects → add the SPA rule from the comment in `amplify.yml` (200 rewrite to `/index.html`).
5. Custom domain (pending) → `app.<domain>`.

## Back end — EC2 (`alfafln-admin`)
1. Instance: Ubuntu 24.04 or Amazon Linux 2023, t3.small (staging) / t3.medium (production), in ap-south-1, IAM role with S3 access to the two buckets.
2. Packages: `nginx php8.3-fpm php8.3-{mysql,intl,mbstring,curl,xml,zip} git composer`.
3. `git clone https://github.com/GETI-EDU/alfafln-admin /var/www/alfafln-admin`; `chown -R www-data writable`.
4. `.env` from `env.example`: `CI_ENVIRONMENT = production`, `app.baseURL`, RDS credentials, `alfa.jwtSecret` (`openssl rand -hex 32`), `alfa.corsOrigins` (Amplify URLs, comma-separated), MSG91 keys, `alfa.otpDebug = false`. Keep secrets in SSM Parameter Store and write `.env` at boot.
5. Nginx: `deploy/nginx-alfafln-api.conf`; TLS on the ALB (ACM) or certbot for a single-instance pilot.
6. First release: `php spark migrate && php spark db:seed BaseDataSeeder && php spark schools:import schools.csv && php spark user:create superadmin <mobile> "<name>"`.
7. Later releases: `deploy/deploy.sh main` (pull, composer, migrate, reload PHP-FPM).

## Database — RDS MySQL 8
- `db.t4g.micro` staging / `db.t4g.small`+ Multi-AZ production, private subnets, security group open only to the EC2 security group.
- Parameter group: `character_set_server = utf8mb4`, `collation_server = utf8mb4_unicode_ci`, `time_zone = Asia/Kolkata`.
- Automated backups 14 days; take a manual snapshot before each migration in production.

## Storage — S3
- `alfa-content-{env}`: book pages, audio, images (public through CloudFront, immutable).
- `alfa-uploads-{env}`: private; presigned URLs only (voice notes, photos, certificates).

## CI
- `alfafln-admin`: GitHub Actions spins up MySQL 8, migrates, seeds, imports one school, creates a superadmin and runs `tests/smoke/smoke_api.py`.
- `alfafln-frontend`: lint + build on every push / PR; Amplify deploys on push.
