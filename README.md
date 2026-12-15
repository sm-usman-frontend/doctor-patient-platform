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

## Phase 2: Auth aur Registration
Tamam API jawab ek hi format mein hain: `success`, `message`, `data`, aur
ghalti par `errors`. Login ke baad Sanctum Bearer token milta hai.

| Method | Endpoint | Kaam |
|---|---|---|
| POST | `/api/v1/auth/register-user` | Patient signup |
| POST | `/api/v1/auth/register-doctor` | Doctor signup, status `pending` bane ga |
| POST | `/api/v1/auth/login` | Login, pending doctor ko status bhi mile ga |
| POST | `/api/v1/auth/logout` | Mojooda token khatam (login lazmi) |
| GET | `/api/v1/me` | Apni profile (login lazmi) |
| PUT | `/api/v1/me` | Name, phone, language badlo, email/role nahi |
| POST | `/api/v1/auth/change-password` | Password badlo, baaki devices logout |
| POST | `/api/v1/auth/forgot-password` | Reset link email, jawab hamesha generic |
| POST | `/api/v1/auth/reset-password` | Token se naya password, token ek dafa chale ga |
| GET | `/api/v1/provinces` | Provinces dropdown |
| GET | `/api/v1/cities` | Cities dropdown |
| GET | `/api/v1/specializations` | Specializations dropdown |
| GET | `/api/v1/admin/me` | Sirf admin role ke liye |

Frontend pages: `/patient/register`, `/patient/login`, `/doctor/register`,
`/doctor/login`, `/forgot-password`, `/reset-password`,
`/patient/dashboard`, `/doctor/dashboard`. Pending doctor ko login ke baad
Under Review screen nazar aayegi.

### Super Admin banana
Koi default admin password code mein nahi hai. Apni asal `backend/.env`
file mein ye teenon set karo (asal password GitHub par kabhi mat bhejo):

```bash
ADMIN_NAME="Super Admin"
ADMIN_EMAIL=apki-admin-email@example.com
ADMIN_PASSWORD=ek-mazboot-password
```

Phir chalao:

```bash
cd backend
php artisan db:seed --class=SuperAdminSeeder
```

Agar ye teenon set na hon to seeder admin nahi banaye ga aur saaf message de ga.
Password reset email ke link ke liye `.env` mein `FRONTEND_URL` bhi set rakho,
maslan `FRONTEND_URL=http://localhost:5173`.

## Rule
Password, token ya asal `.env` file kabhi code, chat ya GitHub par nahi bhejna.
Payment account numbers Super Admin panel ki settings se aayenge, code mein hardcode nahi honge.

## Phase 3: Doctor multi-step registration, uploads aur payment
Doctor register page ab 5 steps mein hai: Account, Profile, Clinic,
Payment, Submit. Upar progress bar hai aur har step par validation hoti hai.

| Method | Endpoint | Kaam |
|---|---|---|
| GET | `/api/v1/settings/payment-methods` | Fee aur EasyPaisa/JazzCash account, settings table se |
| POST | `/api/v1/auth/register-doctor` | Multipart doctor registration, files samait |

Upload limits, client aur server dono par check hotay hain:
- Profile picture: JPG/PNG/WebP, zyada se zyada 2 MB
- Clinic image: JPG/PNG/WebP, zyada se zyada 5 MB
- Clinic video: MP4, zyada se zyada 10 MB aur 15 seconds. Duration browser
  mein bhi check hoti hai aur server par **ffprobe** se dobara check hoti hai,
  is liye production server par ffmpeg/ffprobe install hona lazmi hai.
  Agar ffprobe kisi aur jagah ho to `.env` mein `FFPROBE_PATH` set karein.
- Payment screenshot: JPG/PNG/WebP, zyada se zyada 5 MB. Ye **private disk**
  par save hota hai, is ka koi public URL nahi banta aur registration ke
  jawab mein is ka path bhi nahi aata. Sirf Super Admin dekh sakega (Phase 4).

Payment rule: doctor bina screenshot bhi registration submit kar sakta hai,
lekin admin tab tak approve nahi karega jab tak payment screenshot na mil
jaye. EasyPaisa/JazzCash account number aur title settings table se aate
hain, code mein hardcode nahi hain. Jab tak Super Admin account set nahi
karta, payment step par saaf message aata hai ke account jald add hoga,
koi fake number nahi dikhta.

Availability: har din ke liye alag time slots bhej sakte hain, maslan
Monday 09:00-13:00 aur 17:00-21:00. End time start se baad hona chahiye
aur ek din ke slots overlap nahi honay chahiyein.
