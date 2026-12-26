# Deploy iPermit SC for free

**Setup:** one Render web service serves the website and the API on one address. The database is TiDB Cloud Starter (MySQL-compatible) and the uploaded photos go to Cloudflare R2. The mobile app uses the same address.

**Good to know before you start**
- Free tiers change. Check each pricing page when you sign up.
- Render's free service sleeps after 15 minutes without visitors. The first visit then takes about a minute.
- This is fine for a capstone defense or pilot. The system holds names, health certificates and photos, so for real use at the City Health Office ask the LGU about a proper server (Data Privacy Act).
- The backend tests pass (99), the website builds from a clean install, and the app ran through Apache with a fresh database in a test, including sign-in, the forced password change and the audit log. The Docker image itself, Render, TiDB and R2 could not be tried together, so do a trial deploy at least two days before your defense. The CI job "Deployment image builds" on GitHub also builds the image for you.

## 0. What was added to the project
- `Dockerfile` and `docker/render-entrypoint.sh`: build the website, install Laravel on **Apache** with production PHP settings, run the migrations, create the first administrator, then start. Local `docker compose up` is unchanged.
- `.github/workflows/ci.yml`: GitHub runs the backend tests, builds the website and builds the image on every push. Do not deploy a version where it shows a red cross.
- The audit log (Admin, Audit log), the forced change of temporary passwords, and the `backup:export` / `backup:restore` commands (section 8).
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
| `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | The first administrator. The password is temporary (at least 8 characters). You choose your own at the first sign-in |

3. Click **Apply**. The first build takes several minutes. In **Logs** you should see the migrations run and then "Server running".
4. If the web address Render shows differs from `APP_URL`, fix `APP_URL` and `SANCTUM_STATEFUL_DOMAINS` in **Environment** and redeploy.

## 5. Test it
1. Open your address and sign in with the `ADMIN_EMAIL` and temporary `ADMIN_PASSWORD`. The system asks you to choose your own password (at least 10 characters, letters and numbers) before anything else.
   For a trial or the defense only, you can set `SEED_DEMO` to `true` to load demo data and demo accounts (password `password`). Set it back to `false` afterwards and delete those accounts.
2. Check these: the GIS map and its pins, creating a health certificate with a photo, printing, and an establishment logo upload.
3. Restart the service (**Manual Deploy**, then **Clear build cache & deploy**). The uploaded photos must still show, which proves R2 works.

## 6. Mobile app
Build the APK pointing at your address, then share the `.apk` file with the inspectors:
```
flutter build apk --release --dart-define=API_BASE_URL=https://ipermit-sc.onrender.com/api
```
Inspectors sign in with the accounts you create for them in **Admin, Accounts** (each linked to an inspector in the personnel list).

## 7. Before real use
- `SEED_DEMO` must be `false`, and there must be no demo accounts (Admin, Accounts).
- Create the real accounts in **Admin, Accounts**. A new account gets a temporary password: the person must choose their own at the first sign-in. Inspector accounts are for the mobile app (give them their password directly).
- **Admin, Audit log** shows who created, changed or deleted what, and who signed in. A deleted record keeps its data there. Passwords are never recorded.

## 8. Backups
The database is the only thing that cannot be rebuilt. Take a backup every week, and before any big change or your defense.

On your computer, in the `backend` folder, with the TiDB details in `backend/.env` (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `MYSQL_ATTR_SSL_CA`):
```
php artisan backup:export
```
This writes `storage/app/backups/ipermit-DATE.jsonl.gz`. It includes the password hashes, so keep it private (not on GitHub), and copy it to another place, such as a USB drive or a private cloud folder.

To restore after a disaster: deploy again (the migrations create empty tables), then run
```
php artisan backup:restore storage/app/backups/ipermit-DATE.jsonl.gz --force
```
`--force` is needed because the first administrator and the audit log already exist in the new database. Uploaded photos and logos are not in the backup: they are in your R2 bucket, which keeps its own copies.

## 9. Defense day
- Open the site 5 minutes before you present so it is awake.
- Check beforehand that the TiDB quota is not used up.
- Bring a backup: the same project running locally with `docker compose up`, and a fresh `backup:export` file.

## Troubleshooting
| Problem | Check |
|---|---|
| Every page says "Choose a new password first" (403) | The account still has a temporary password: open Change password and set one |
| Login fails or says "CSRF token mismatch" (419) | `APP_URL` must be exactly your https address, and `SANCTUM_STATEFUL_DOMAINS` the same host without `https://` |
| Blank page | Read the build log. The website copy to `public/spa.html` may have failed |
| Error 500 | Read the Render log. Set `APP_DEBUG=true` for a minute only, then set it back to `false` |
| Database SSL error | `MYSQL_ATTR_SSL_CA` must be `/etc/ssl/certs/ca-certificates.crt`, and the TiDB public endpoint must be on |
| A migration fails on TiDB | The schema uses foreign keys. If TiDB rejects them, use another MySQL host and tell me the error |
| Photos or logos do not show | `R2_PUBLIC_URL` must be the bucket's public r2.dev address, with public access on |
| Site is slow after a while | Render's free service was asleep. Wait a minute |
