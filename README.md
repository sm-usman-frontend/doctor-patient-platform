# Doctor-Patient Platform

Bilingual English + Urdu RTL doctor listing platform. Roman Urdu search bhi support hogi.

Stack: Laravel API, MySQL 8, React Vite, Bootstrap 5, Capacitor Android/iOS.

> Note: Document mein Laravel 11 tha, lekin December 2026 mein Laravel 11 par
> 35 security advisories hain aur Composer usay install karne se rokta hai.
> Is liye mehfooz aur supported Laravel 12 use kiya gaya hai.

## Folder
- `backend/` Laravel API (Sanctum, `/api/v1`)
- `frontend/` React web app, isi se Android/iOS app bane gi
- `docs/` project documents
- `PROJECT-PLAN.md` pura plan aur phases

## VS Code mein code lena
1. VS Code mein `Ctrl + Shift + P` dabao, `Git: Clone` select karo.
2. Ye address paste karo: `https://github.com/sm-usman-frontend/doctor-patient-platform.git`
3. Folder select karo, phir `doctor-patient-platform.code-workspace` file khol lo.
4. Baad mein naya code lene ke liye VS Code terminal mein `git pull` chalao.

## Backend chalana
Zaroori: PHP 8.2 ya zyada, Composer, MySQL 8 (ya local test ke liye SQLite).

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

`.env` mein apni MySQL settings likho. Local test ke liye SQLite bhi chalega:
`.env` mein `DB_CONNECTION=sqlite` kar do aur `database/database.sqlite` file bana lo.

```bash
php artisan migrate:fresh --seed
php artisan serve
```

API health check: `http://localhost:8000/api/v1/health`
Backend tests: `php artisan test`

## Frontend chalana
Zaroori: Node.js 20 ya zyada.

```bash
cd frontend
npm install
cp .env.example .env
npm run dev
```

Frontend aam tor par `http://localhost:5173` par khulega.
Production build check: `npm run build`

## Rule
Password, token ya asal `.env` file kabhi code, chat ya GitHub par nahi bhejna.
Payment account numbers Super Admin panel ki settings se aayenge, code mein hardcode nahi honge.
