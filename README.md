# alfafln-admin

REST API for ALfA FLN, built with **CodeIgniter 4** (PHP 8.3). Runs on **EC2**, data in **RDS MySQL 8**, files in **S3**. The React app for every login lives in [alfafln-frontend](https://github.com/GETI-EDU/alfafln-frontend); this repo serves only `/api/v1`.

Start with [`docs/MEMORY.md`](docs/MEMORY.md) and [`docs/README.md`](docs/README.md). ER diagram: [`docs/database/er-diagram.md`](docs/database/er-diagram.md).

## Run locally
```bash
composer install
cp env.example .env                 # set DB credentials and alfa.jwtSecret (openssl rand -hex 32)
php spark migrate
php spark db:seed BaseDataSeeder
php spark schools:import path/to/schools.csv   # from tools/content/extract_prototype.py
php spark user:create superadmin 9XXXXXXXXX "Programme Admin"
php spark serve                     # http://localhost:8080/api/v1/health
python3 tests/smoke/smoke_api.py http://localhost:8080 9XXXXXXXXX
```

## Logins
Username = 10-digit mobile, default password `alfafln`, forgot password by OTP over SMS (MSG91; `alfa.otpDebug = true` shows the OTP until MSG91 is approved).
Roles: superadmin · state_admin · district_admin · block_admin · cluster_admin · principal · teacher · student (family login on the parent's mobile). Each account belongs to a place in the hierarchy state → district → block → cluster → school and sees only that area.

## Main endpoints
`POST /auth/login|refresh|logout|forgot-password|reset-password` · `GET/PATCH /me` · `POST /me/password` · `GET /lookups/{level}` · `/users` (CRUD, reset-password) · `/masters/{states|districts|blocks|clusters|schools|programmes|subjects|academic-years}` (CRUD) · `GET /reports/overview`. Details: [`docs/03-api.md`](docs/03-api.md).

## Deploy
See [`docs/07-deployment.md`](docs/07-deployment.md), `deploy/nginx-alfafln-api.conf`, `deploy/deploy.sh`.
