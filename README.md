# CHO Sanitary Station

Sanitary permits, health cards, inspections, sanitary orders, GIS map and summary reports for the
City Health Office, San Carlos City. Laravel 12 API (`backend/`) + React/Vite app (`frontend/`).
Built from your sketches, using the iPermit project as the reference for structure and SCIMS lookups. The interface is a custom design: top navigation, label-left forms, and the sanitation standard scale as its signature element.

## Run it

Requirements: PHP 8.2+, Composer, Node 18+.

```bash
# 1. API
cd backend
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite        # or set DB_* for MySQL in .env
php artisan migrate --seed            # --seed = DEMO data + demo logins
                                      # upgrading an older copy? the schema was rewritten (sanitary_permit, sanitary_healthcard,
                                      # sanitary_inspection, receipt_info): run  php artisan migrate:fresh --seed  (this erases the old data)
php artisan storage:link              # business logos
php artisan serve                     # http://localhost:8000

# 2. App (new terminal)
cd frontend
npm install
cp .env.example .env
npm run dev                           # http://localhost:5173
```

### Or with Docker (nothing else to install)

Install Docker Desktop, then from the project folder:

```bash
docker compose up                                        # API on :8000, app on :5173 (first start takes a few minutes)
docker compose exec backend php artisan migrate:fresh --seed   # once, for the demo data and logins
docker compose down                                      # stop (the database is kept in a Docker volume; `down -v` erases it)
```

Demo logins (seeder, password `password`): `admin@example.com`, `staff@example.com`.
Do not run `--seed` on a real database; create users with `php artisan tinker` instead.
Tests: `cd backend && php artisan test` (22 tests: numbering, one permit per year, scoring, filters, batch print, roles, SCIMS mapping).

## What it does (by your sketches)

| Sketch | Where | Notes |
|---|---|---|
| New Sanitary Permit (Tab 1) | Sanitary Permits > New | Registration no. `SP-YYYY-00000` auto; date issued = today; expiry = Dec 31; Type of application New/Renewal; Select Juridical (SCIMS) with "Name / Entity No / Etracs ID / Status" option format; Type of establishment Food/Non-food; Nature of business locked when it comes from the juridical; inspector and physician pickers (head preselected); address (barangay from the PSGC API); receipt info; business logo; optional map pin. Renewal searches establishments already in the system. |
| Employees | Establishment page > Employees | From SCIMS (copied when the permit is issued, "Sync from SCIMS" to refresh) or added by hand. Tap a row to open the employee's health certificate page (or, if none yet, confirm to issue one). |
| Health certificate | Health certificates | Issued to **any person, no establishment needed**. New health certificate: Select individual (SCIMS) or type by hand, age, sex, nationality, optional place of work (type it or pick a registered establishment, which also adds the person to its employee list), inspector and physician. Number `HC-YYYY-00000`, issued today, valid to Dec 31. Filter by establishment / no establishment; tap a row to open its page (Certificate and History tabs); print one or many. |
| Permit list (Image 10) | Sanitary Permits | Date issued, entity no., business, nature, type, address; Options: View, Print > Sanitary permit / Health cards; **Batch printing** of selected rows; latest year per establishment (or pick a year). |
| Create Inspection | Inspections > New | No. of personnel / certificates (default from employees / health cards, editable), inspector, aides (max 4), dates, violations. Food: demerit table (add/delete rows, each item = 5 demerits, rating = 100 - demerits, standard Excellent 90-100 / Very Satisfactory 70-89 / Satisfactory 50-69). Non-food: counts and violations only. |
| Sanitary inspection form (food) | Inspections > Form | Prints the 20-item form. |
| Inspection report logbook | Inspections > Print inspection report | Food / non-food columns, permit no., # health cards, violations, inspector/aides; filter by dates first. |
| Sanitary orders | Sanitary Orders | Prefilled from an inspection ("Order" button); 1st/2nd/3rd order numbering; up to 5 inspectors; head inspector + physician; prints the order. |
| Dashboard analytics | Dashboard | Permit counts and status, per month, food vs non-food, ratings, by barangay, inspections, expiring, not yet renewed, lowest ratings. |
| Summary report + batch print | Summary Reports | Year / type / barangay filters, by-barangay table, tick establishments and batch print permits or health cards, print the summary. |
| GIS mapping | GIS Map | Pins colored by permit status, filters, popups. Pins are set on the permit form or establishment > Edit. |

One health certificate per person per year. A certificate keeps its own copy of the person's details, so it stays correct even if the establishment changes. For employees it is created when first viewed/printed.
Roles: `staff` does the daily work; `admin` can also delete records and manage Personnel.

## Inspector mobile app

`mobile/` is the inspector's Flutter app (from your iPermit Inspector project, adapted). The office schedules an
inspection on the web (Inspections > Schedule inspection), the inspector completes it on the phone with GPS, photos and the
owner's signature, and it appears on the web with its score and evidence. See `mobile/README.md` for setup.

- Server: `php artisan migrate`, `php artisan storage:link`, `php artisan inspector:create <email> "<inspector name>"`.
- Demo logins for the phone: `inspector1@example.com` / `inspector2@example.com` (password `password`). Inspectors cannot sign in to the web app.
- API for the phone: `POST /api/mobile/login`, `GET /api/inspector/inspections`, `POST /api/inspector/inspections/{id}/submit`, `GET /api/inspector/staff`.

## Left out on purpose (present in the reference)
Owner portal, online payments, seminars, notifications, certificate scan/templates, barangay boundary uploads,
user management screens, trash/restore, activity logs.

## SCIMS
`SCIMS_ENABLED=false` by default: the permit form then offers "Enter details manually". To connect, set the `SCIMS_*`
values in `backend/.env` (same ones the reference used). The client reads business fields and the `employees` list
tolerantly; if your SCIMS names differ, adjust the aliases at the top of `backend/app/Services/ScimsClient.php`.
This part was tested only against a simulated SCIMS response, not your real server.

## Assumptions to confirm
- "Sanitary" column in the logbook is shown as the establishment's sanitary permit no. ("None" if absent).
- Water refilling stations are seeded as Food; change per your office's rule.
- The sanitary permit and health certificate (EHS Form No. 102-A) follow your photos. Put the official city seal and Kalusugan logo in `frontend/public/` as `seal.png` and `kalusugan.png`; they print automatically (until then the spots stay blank). Age, sex and nationality are filled from SCIMS when it has them, or typed in the health certificate form. The inspection form, order and logbook layouts are my own versions; adjust `frontend/src/lib/print.js` to match.
- To print the permit's green background too, set `PERMIT_PAPER` in `print.js` (for example `'#8be15a'`). By default it assumes green paper stock.
- Barangays come from `psgc.gitlab.io` (code in `frontend/.env`: `VITE_PSGC_CITY_CODE`); if unreachable, type the barangay.
- Printing opens a new window; allow pop-ups.
