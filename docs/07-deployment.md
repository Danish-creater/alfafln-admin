# 07 · Deployment

## Live server: EC2 + Apache (decided 2026-12-31) — current
The API runs on the same EC2 box as chapter-challenge, Apache serving `/var/www/html`, as its own folder:

| Part | Where | Address |
|---|---|---|
| API (CodeIgniter) | `/var/www/html/alfa-fln`, served from `public/` | `https://api-jbacademy.alfaway.net/alfa-fln/public/` (API: `…/alfa-fln/public/api/v1`) |
| Database | MySQL on the same box, database **`alfa-fln`**, its own user (not root) | — |
| Website (React) | Amplify, repo `GETI-EDU/alfafln-frontend`, custom domain **`alfa.guru`** (DNS in Route 53) | `https://alfa.guru` |

**Deploys itself.** Every push to `main` runs `.github/workflows/deploy.yml`: it copies the code to `/var/www/html/alfa-fln` with rsync and runs `php spark migrate` on the server. The server's `.env` and `writable/` are never touched; `.htaccess` at the project root blocks every path outside `public/`. The workflow uses the EC2 secrets `EC2_HOST`, `EC2_USERNAME`, `EC2_SSH_KEY` (same as chapter-challenge). Not copied to the server: `.git`, `.github`, `tests/`, `docs/`, `tools/`, `docker/`, `deploy/`, `Dockerfile`, `render.yaml`, the `*.bat` files.

**One-time setup on the server (by hand):**
1. Create the database `alfa-fln` (utf8mb4, `utf8mb4_unicode_ci`) and a user that can use only that database.
2. Create `/var/www/html/alfa-fln/.env` (the workflow only copies code; without `.env` it copies and warns):
   ```
   CI_ENVIRONMENT = production
   app.baseURL = 'https://api-jbacademy.alfaway.net/alfa-fln/public/'
   app.indexPage = ''
   app.appTimezone = 'Asia/Kolkata'

   database.default.hostname = <MySQL host>
   database.default.database = alfa-fln
   database.default.username = <database user>
   database.default.password = '<database password>'
   database.default.DBDriver = MySQLi
   database.default.port = 3306
   database.default.charset = utf8mb4
   database.default.DBCollat = utf8mb4_unicode_ci

   alfa.jwtSecret = <openssl rand -hex 32>
   alfa.corsOrigins = 'https://alfa.guru,https://www.alfa.guru'
   alfa.defaultPassword = 'alfafln'
   alfa.otpDebug = false
   alfa.msg91AuthKey = <when MSG91 is approved>
   alfa.msg91TemplateId = <when MSG91 is approved>
   ```
   Then `chmod 640`, group = the web server's group (the workflow fixes owners on each deploy).
3. Run the workflow again (Actions → *Deploy to EC2* → *Run workflow*): it migrates the empty database.
4. On the server, as the web server's user (`apache` on Amazon Linux, `www-data` on Ubuntu), from `/var/www/html/alfa-fln`:
   ```
   sudo -u apache php spark db:seed BaseDataSeeder
   sudo -u apache php spark schools:import /full/path/to/schools.csv
   sudo -u apache php spark user:create superadmin 9936231000 "<name>"
   ```
   The super admin signs in with that mobile and the default password `alfafln`; change it at first sign-in.
5. Never run `demo:accounts` on the live database.

**Website (Amplify):** connect `GETI-EDU/alfafln-frontend`, branch `main`. Environment variable `VITE_API_BASE_URL = https://api-jbacademy.alfaway.net/alfa-fln/public/api/v1`. Rewrite rule from the comment in `amplify.yml` (200 rewrite to `/index.html`). Custom domain `alfa.guru` (and `www`) in Amplify; add the records Amplify shows in Route 53.

**Known limits:** forgot-password sends an OTP by SMS through MSG91, which stays off until its keys are set; admins reset passwords from *Accounts* until then.

## Show it on other PCs from the laptop (no cloud) — v0.4.3
For reviews and demos, before any cloud hosting. The laptop runs everything; others only need a browser.
1. Keep the API running: `alfafln-admin\start-api.bat` (Laragon terminal). Close any `start-local.bat` window.
2. In `alfafln-frontend` run `share-app.bat`. The website then sends API calls through itself (`/api/v1`, Vite proxy to port 8080), so only port 5173 is used. Allow Node.js through the Windows firewall when asked.
3. **Same Wi-Fi / office network:** other PCs open one of the `http://<laptop-IP>:5173` addresses it prints.
4. **From anywhere:** download `cloudflared-windows-amd64.exe` from Cloudflare's official releases (github.com/cloudflare/cloudflared → Releases → latest), rename it `cloudflared.exe`, put it in `alfafln-frontend`, run `share-app.bat` again. A second window shows `https://<random>.trycloudflare.com` — send that link. It changes every time and works only while the laptop and both windows are open.
Anyone with the link reaches the sign-in page, and accounts still use the default password `alfafln`: share the link only with reviewers and close the windows afterwards.


## Render + TiDB Cloud (free live pilot) — current choice, decided 2026-12-10
| Part | Where | Plan |
|---|---|---|
| Website (React + teaching engine) | Render **Static Site** `alfafln-web` (`alfafln-frontend/render.yaml`) | free |
| API (CodeIgniter, Docker: `Dockerfile` + `docker/entrypoint.sh`) | Render **Web Service** `alfafln-api`, Singapore (`alfafln-admin/render.yaml`) | free — sleeps after ~15 min idle; the first visit then takes up to a minute |
| Database | **TiDB Cloud** free cluster (MySQL-compatible; Aiven had no free MySQL for this account) | free |
The API sets itself up on every start: writes `.env` from its environment variables, waits for the database, creates it, migrates (tables + teaching content), seeds, creates the super admin, imports schools once from `SCHOOLS_CSV_URL`. On TiDB the unused FULLTEXT index on school names is skipped (InitialSchema). Not yet tried against TiDB from Claude's workspace (no network to it): if the first start fails, read the Render log.
Free plans change; check Render's and TiDB Cloud's pages. Upgrade before daily use by teachers.

### Steps (the owner clicks; Claude prepared the files)
1. **Code where Render can read it** — done: `Danish-creater/alfafln-admin` and `Danish-creater/alfafln-frontend` (`push-to-my-github.bat`; `apply-update.bat` keeps them updated).
2. **Database (TiDB Cloud).** tidbcloud.com → sign up → create a cluster on the **free** plan (shown as *Starter*/*Serverless*), cloud **AWS**, region **Singapore** (or Mumbai if offered) → *Create*. Open it → **Connect** → *Connect with: General* → **Generate password** → copy **HOST, PORT (4000), USERNAME (looks like `abc123.root`), PASSWORD** to Notepad.
3. **School list link.** Upload `schools.csv` to Google Drive → *Share → Anyone with the link* → take the id from `/d/<ID>/` → `https://drive.google.com/uc?export=download&id=<ID>`. Turn sharing off after the first start (head-teacher names).
4. **API (Render).** dashboard.render.com → *New → Blueprint* → `Danish-creater/alfafln-admin` → fill in `DB_HOST`, `DB_PORT` = 4000, `DB_USER`, `DB_PASSWORD`, leave `DB_SSL_CA` empty, `SUPERADMIN_MOBILE` = 9000000001, `SCHOOLS_CSV_URL`, `APP_URL` = `https://alfafln-api.onrender.com/`, `CORS_ORIGINS` = `https://alfafln-web.onrender.com` → *Apply*. First build ≈5–10 min; the log ends with `API listening on port …`. Check `https://alfafln-api.onrender.com/api/v1/health` shows `"database": true`.
5. **Website (Render) — the one address everyone uses.** *New → Blueprint* → `Danish-creater/alfafln-frontend` → *Apply* (nothing to fill in). The website passes `/api/*` on to the API service (route in `render.yaml`), so students, teachers, principals, officers and the admin all use only `https://alfafln-web.onrender.com`. If the API service got a different address, change the `/api/*` rewrite's destination under *alfafln-web → Redirects/Rewrites*.
6. **Share.** Send viewers the website address. For demo logins of every role add `DEMO_ACCOUNTS` = `true` to the API's environment (creates 9100000001–06 and parent 9100000077, password alfafln). Sign in as the super admin (9000000001 / alfafln), create accounts for viewers or share demo logins. Remove `SCHOOLS_CSV_URL` from the API afterwards.
7. **Master data (schools + teacher logins), optional.** Either sign in as super admin and import `schools-master.csv` (Places → Schools) then `teachers-master.csv` (Accounts → Import teachers), or give the API `MASTER_SCHOOLS_CSV_URL` and `MASTER_TEACHERS_CSV_URL` (direct-download links that return the CSV itself, not a web page) and `MASTER_IMPORT` = `true`, then *Manual Deploy*. The log shows `schools: {…}` and `teachers: {…}`. Teachers arrive switched off; remove the three variables afterwards and turn the links' sharing off (the files have names and mobiles).
(Aiven instead of TiDB: same steps with Aiven's Host/Port/User/Password and its CA certificate in `DB_SSL_CA`; Aiven's Developer plan is about $5/month.)

### Updating
Push to the repo Render watches (`apply-update.bat` does it) → Render rebuilds both by itself; the API migrates on start.

### Pilot limits
- Free API sleeps when idle; free Aiven MySQL is small (fine for the school list, content and a pilot).
- Forgot-password SMS is off until MSG91 keys are added (`MSG91_AUTH_KEY`, `MSG91_TEMPLATE_ID` in the API's environment).
- Register photos/voice and media stay as today (S3 comes with the AWS layout or a later Render disk/bucket).

---

## AWS pilot (alternative, kept for later)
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
