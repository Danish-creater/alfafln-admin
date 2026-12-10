# 07 · Deployment

## Pilot on AWS (free tier, no domain yet) — decided 2026-12-10
Region **Mumbai (ap-south-1)**. Smallest sizes. The API gets a free HTTPS name `<ip-with-dashes>.sslip.io` (sslip.io turns the name into the IP) and a free Let's Encrypt certificate, so passwords stay encrypted without a domain. When the domain arrives: point `api.<domain>` and `app.<domain>` at the same servers and re-run certbot / add the Amplify custom domain.

| Part | AWS service | Size |
|---|---|---|
| Website (React + teaching engine) | Amplify Hosting | — |
| API (CodeIgniter) | EC2, Ubuntu 24.04, Elastic IP | t3.micro, 20 GB |
| Database | RDS MySQL 8 | db.t4g.micro (or db.t3.micro), 20 GB, single AZ, 7-day backups |
| School list upload | S3 (private bucket) | — |

**Free-tier note:** AWS's free offer for new accounts has changed over time (credits and/or 12-month limits). Check *Billing → Free Tier* in your account and set a budget alert (step 0) so nothing is charged by surprise. A public IPv4 address / Elastic IP may cost a little.

### Step by step (the owner clicks; Claude wrote the scripts)
0. **Safety first** — sign in to AWS, switch the region (top right) to **Asia Pacific (Mumbai)**. *Billing → Budgets → Create budget → "Zero spend budget"* → your email.
1. **Code on GitHub** — on the laptop run `apply-update.bat` so GitHub has the latest version.
2. **Server (EC2)** — *EC2 → Launch instance*:
   - Name `alfafln-api` · Image **Ubuntu Server 24.04 LTS** · Type **t3.micro** (marked "Free tier eligible")
   - Key pair: **Proceed without a key pair** (we use the browser terminal)
   - Network: tick **Allow SSH**, **Allow HTTPS**, **Allow HTTP** from the internet · Storage **20 GB**
   - *Launch*. Then *EC2 → Elastic IPs → Allocate Elastic IP address → Allocate*, select it → *Actions → Associate* → instance `alfafln-api`.
   - Write down the Elastic IP, e.g. `13.233.10.20`. Your API address is `https://13-233-10-20.sslip.io/api/v1` (dots → dashes).
3. **Database (RDS)** — *Aurora and RDS → Create database → Standard create*:
   - Engine **MySQL** (8.0 or 8.4) · Template **Free tier** · Identifier `alfafln-db`
   - Master username `admin` · *Self managed* password → a strong one with **letters and numbers only** (no quotes or spaces), **write it down**
   - Instance **db.t4g.micro** (or db.t3.micro) · Storage 20 GB
   - Connectivity: **Connect to an EC2 compute resource → alfafln-api** (this opens the database to the server only) · Public access **No**
   - Additional configuration: Initial database name `alfafln` · backups 7 days → *Create database* (≈10 min). Copy the **Endpoint** from the database page.
4. **Website (Amplify)** — *AWS Amplify → Create new app → GitHub* → allow access → repo `GETI-EDU/alfafln-frontend`, branch `main`.
   - *Advanced settings → Environment variables*: `VITE_API_BASE_URL` = `https://13-233-10-20.sslip.io/api/v1` (your address) → *Save and deploy*.
   - *Hosting → Rewrites and redirects → Manage redirects → Add rewrite*: source `</^[^.]+$|\.(?!(css|gif|ico|jpg|jpeg|js|png|txt|svg|woff|woff2|ttf|map|json|webp|mp3|html|webmanifest)$)([^.]+$)/>`, target `/index.html`, type **200 (Rewrite)** → Save.
   - Copy the app address, e.g. `https://main.d1abc2def3.amplifyapp.com`.
   - *If GETI-EDU does not appear* (the org must approve the Amplify GitHub app, like Claude's): choose **Deploy without Git**, then on the laptop in `alfafln-frontend` run `build-for-amplify.bat https://13-233-10-20.sslip.io/api/v1` and drag the made `alfafln-web.zip` in. Add the same rewrite.
5. **School list** — *S3 → Create bucket* `alfafln-pilot-uploads-<anything>` (keep "Block all public access" on) → *Upload* `Documents\alfafln\schools.csv` → select it → *Object actions → Share with a presigned URL* → 60 minutes → copy the link.
6. **Set up the server** — *EC2 → Instances → alfafln-api → Connect → EC2 Instance Connect → Connect* (a terminal opens in the browser). Type, one line at a time:
   ```
   curl -o schools.csv "PASTE-THE-PRESIGNED-LINK-HERE"
   git clone https://github.com/GETI-EDU/alfafln-admin.git
   sudo bash alfafln-admin/deploy/ec2-setup.sh
   ```
   If `git clone` asks for a username/password: your GitHub username and a **personal access token** (GitHub → Settings → Developer settings → Personal access tokens) as the password.
   The script asks for: RDS endpoint, `admin`, the database password, the Amplify address, the super admin mobile/name, an email (optional). It ends with `API ready: https://…sslip.io/api/v1`.
7. **Try it** — open the Amplify address → sign in with the super admin mobile and `alfafln`. Then create officers / principals / teachers under *Accounts*.

### Updating later
- API: EC2 terminal → `cd /var/www/alfafln-admin && sudo bash deploy/deploy.sh main` (pulls, installs, migrates).
- Website: Amplify rebuilds by itself on every push to `main` (or run `build-for-amplify.bat` again and drag the zip in).
- Changed `.env` (e.g. the Amplify address in `alfa.corsOrigins`, MSG91 keys): `sudo nano /var/www/alfafln-admin/.env`, then `sudo systemctl reload php8.3-fpm`.

### Known limits of the pilot
- Forgot-password SMS is off until MSG91 keys are added (`alfa.msg91AuthKey`, `alfa.msg91TemplateId`); admins can reset passwords from *Accounts*.
- One server, one database without standby: fine for a pilot of a few hundred teachers. Production layout below.
- sslip.io certificates come from Let's Encrypt's shared limits; if a certificate is refused, retry later with `sudo certbot --nginx -d <host>`; a real domain removes this.

---

## Production layout (when the domain and scale come)

### Front end — AWS Amplify (`alfafln-frontend`)
1. Amplify console → *Host web app* → GitHub → `GETI-EDU/alfafln-frontend`; branches `main` (production) and `develop` (staging).
2. Build settings come from `amplify.yml` (`npm ci && npm run build`, output `dist/`).
3. Environment variable per branch: `VITE_API_BASE_URL = https://<api-domain>/api/v1`.
4. Rewrites and redirects → add the SPA rule from the comment in `amplify.yml` (200 rewrite to `/index.html`).
5. Custom domain (pending) → `app.<domain>`.

### Back end — EC2 (`alfafln-admin`)
1. Instance: Ubuntu 24.04 or Amazon Linux 2023, t3.small (staging) / t3.medium (production), in ap-south-1, IAM role with S3 access to the two buckets.
2. Packages: `nginx php8.3-fpm php8.3-{mysql,intl,mbstring,curl,xml,zip} git composer`.
3. `git clone https://github.com/GETI-EDU/alfafln-admin /var/www/alfafln-admin`; `chown -R www-data writable`.
4. `.env` from `env.example`: `CI_ENVIRONMENT = production`, `app.baseURL`, RDS credentials, `alfa.jwtSecret` (`openssl rand -hex 32`), `alfa.corsOrigins` (Amplify URLs, comma-separated), MSG91 keys, `alfa.otpDebug = false`. Keep secrets in SSM Parameter Store and write `.env` at boot.
5. Nginx: `deploy/nginx-alfafln-api.conf`; TLS on the ALB (ACM) or certbot for a single-instance pilot.
6. First release: `php spark migrate && php spark db:seed BaseDataSeeder && php spark schools:import schools.csv && php spark user:create superadmin <mobile> "<name>"`.
7. Later releases: `deploy/deploy.sh main` (pull, composer, migrate, reload PHP-FPM).

### Database — RDS MySQL 8
- `db.t4g.micro` staging / `db.t4g.small`+ Multi-AZ production, private subnets, security group open only to the EC2 security group.
- Parameter group: `character_set_server = utf8mb4`, `collation_server = utf8mb4_unicode_ci`, `time_zone = Asia/Kolkata`.
- Automated backups 14 days; take a manual snapshot before each migration in production.

### Storage — S3
- `alfa-content-{env}`: book pages, audio, images (public through CloudFront, immutable).
- `alfa-uploads-{env}`: private; presigned URLs only (voice notes, photos, certificates).

### CI
- `alfafln-admin`: GitHub Actions spins up MySQL 8, migrates, seeds, imports one school, creates a superadmin and runs `tests/smoke/smoke_api.py`.
- `alfafln-frontend`: lint + build on every push / PR; Amplify deploys on push.
