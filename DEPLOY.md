# Deploy iPermit SC for free

**Setup:** one Render web service serves the website and the API on one address. The database is TiDB Cloud Starter (MySQL-compatible) and the uploaded photos go to Cloudflare R2. The mobile app uses the same address.

**Good to know before you start**
- Free tiers change. Check each pricing page when you sign up.
- Render's free service sleeps after 15 minutes without visitors. The first visit then takes about a minute.
- This is fine for a capstone defense or pilot. The system holds names, health certificates and photos, so for real use at the City Health Office ask the LGU about a proper server (Data Privacy Act).
- I could not build or run this in my environment. Do a trial deploy at least a day before your defense.

## 0. What was added to the project
- `Dockerfile` and `docker/render-entrypoint.sh`: build the website, install Laravel, run the migrations, then start. Local `docker compose up` is unchanged.
- `render.yaml`: the Render settings, with a list of the secrets to fill in.
- Backend: uploads go to Cloudflare R2 when `R2_BUCKET` is set (`config/filesystems.php`, `app/Support/Files.php`). Laravel serves the built website (`routes/web.php`). It trusts the host's https proxy (`bootstrap/app.php`). `php artisan demo:seed-once` seeds the demo data only into an empty database.
- `frontend/src/lib/api.js`: an empty `VITE_API_URL` now means "same address as the website".

## 1. Put the project on GitHub
1. Create a **private** repository on github.com.
2. In the project folder (the one with `backend`, `frontend` and `render.yaml`):
   ```
   git add -A
   git commit -m "Deployment files"
   git remote add origin https://github.com/<you>/<repo>.git
   git push -u origin main
   ```
3. Check that no `.env` file, `vendor` or `node_modules` folder was uploaded. The `.gitignore` files already exclude them.

## 2. Database: TiDB Cloud Starter
1. Sign up at tidbcloud.com and create a **Starter** cluster (the free plan). Pick the region closest to you.
2. Open the cluster, choose **Connect**, then **Generate password**. Copy and save the **host**, **port** (4000), **username** (it looks like `abc123.root`) and **password**.
3. Open the SQL editor and run: `CREATE DATABASE ipermit;`
4. The free quota is 5 GiB of storage and 50 million request units a month. If it runs out, connections are refused until next month.

## 3. Uploads: Cloudflare R2
1. Sign up at cloudflare.com, open **R2 Object Storage** and create a bucket named `ipermit-uploads`. R2 may ask for a payment method. The free allowance is 10 GB of storage.
2. Open the bucket, go to **Settings**, then **Public access**, and enable the **r2.dev** address. Copy it (`https://pub-xxxx.r2.dev`). This is `R2_PUBLIC_URL`.
3. In R2, choose **Manage API tokens** and create a token with **Object Read & Write** for this bucket. Copy the **Access Key ID** and **Secret Access Key**.
4. Your **S3 endpoint** is `https://<account-id>.r2.cloudflarestorage.com`. The account id is shown on the R2 page. This is `R2_ENDPOINT`.

## 4. Render
1. Sign up at render.com with GitHub. Choose **New**, then **Blueprint**, pick your repository, and Render reads `render.yaml`.
2. Fill in the secrets it asks for:

| Variable | Value |
|---|---|
| `APP_KEY` | Make one: run `echo "base64:$(openssl rand -base64 32)"` in Git Bash, or run `docker compose exec backend php artisan key:generate --show` |
| `APP_URL` | `https://ipermit-sc.onrender.com` (if Render gives the service another name, correct this after the first deploy) |
| `SANCTUM_STATEFUL_DOMAINS` | `ipermit-sc.onrender.com` (no `https://`) |
| `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | From TiDB. `DB_DATABASE` is `ipermit` |
| `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_BUCKET`, `R2_ENDPOINT`, `R2_PUBLIC_URL` | From R2 |

3. Click **Apply**. The first build takes several minutes. In **Logs** you should see the migrations run and then "Server running".
4. If the web address Render shows differs from `APP_URL`, fix `APP_URL` and `SANCTUM_STATEFUL_DOMAINS` in **Environment** and redeploy.

## 5. Test it
1. Open your address and log in with `admin@example.com` / `password` (demo data, loaded because `SEED_DEMO=true`).
2. Check these: the GIS map and its pins, creating a health certificate with a photo, printing, and an establishment logo upload.
3. Restart the service (**Manual Deploy**, then **Clear build cache & deploy**). The uploaded photos must still show, which proves R2 works.

## 6. Mobile app
Build the APK pointing at your address, then share the `.apk` file with the inspectors:
```
flutter build apk --release --dart-define=API_BASE_URL=https://ipermit-sc.onrender.com/api
```
Inspector demo logins: `inspector1@example.com` / `password`.

## 7. Before real use
- Set `SEED_DEMO` to `false` and remove the demo accounts. Create real accounts. To run `php artisan inspector:create`, run it on your computer with your TiDB details in `backend/.env`.
- Change every password. The demo password is `password`.

## 8. Defense day
- Open the site 5 minutes before you present so it is awake.
- Check beforehand that the TiDB quota is not used up.
- Bring a backup: the same project running locally with `docker compose up`.

## Troubleshooting
| Problem | Check |
|---|---|
| Login fails or says "CSRF token mismatch" (419) | `APP_URL` must be exactly your https address, and `SANCTUM_STATEFUL_DOMAINS` the same host without `https://` |
| Blank page | Read the build log. The website copy to `public/spa.html` may have failed |
| Error 500 | Read the Render log. Set `APP_DEBUG=true` for a minute only, then set it back to `false` |
| Database SSL error | `MYSQL_ATTR_SSL_CA` must be `/etc/ssl/certs/ca-certificates.crt`, and the TiDB public endpoint must be on |
| A migration fails on TiDB | The schema uses foreign keys. If TiDB rejects them, use another MySQL host and tell me the error |
| Photos or logos do not show | `R2_PUBLIC_URL` must be the bucket's public r2.dev address, with public access on |
| Site is slow after a while | Render's free service was asleep. Wait a minute |
