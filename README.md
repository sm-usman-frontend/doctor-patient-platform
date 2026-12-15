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

## Phase 4: Super Admin panel, approve/reject aur emails
Admin panel frontend par `/admin/login` se khulta hai. Sirf `admin` role
andar ja sakta hai, patient ya doctor ko saaf message milta hai aur backend
par tamam `/api/v1/admin/*` routes par 403 aata hai.

Admin account banane ka tareeqa upar "Super Admin banana" mein hai:
asal `backend/.env` mein `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`
set karo, phir `php artisan db:seed --class=SuperAdminSeeder` chalao.
Koi default password code mein nahi hai.

Panel mein ye hai:
- Dashboard: total/pending/approved/rejected/suspended doctors, patients,
  aaj ke reviews, pending payments, expiring soon aur grace period walay
  doctors, pending requests ki list.
- Doctor detail: saari tafseel, clinic image/video, availability, payment
  screenshot zoom karke dekhna. Screenshot private disk par rehta hai aur
  sirf admin ko authenticated route se milta hai, us ka path ya public URL
  kisi jawab mein nahi jata.
- Approve: sirf pending doctor, aur **payment screenshot lazmi hai**.
  Screenshot na ho to approve button band hota hai aur backend bhi reject
  karta hai. Approve par joining date aaj, ending date 30 din baad aur
  grace ending 33 din baad khud set hoti hai, payment verified ho jata hai.
- Reject reason ke sath, Request Info message ke sath, Suspend/Activate,
  PMDC Verified on/off.
- Settings page: EasyPaisa/JazzCash account number aur title, subscription
  fee, subscription din, grace din, admin contact phone. Yahan se badla gaya
  account doctor registration ke payment step par foran nazar aata hai.
- Doctors list status filter aur search ke sath, Patients list
  suspend/activate ke sath, Reviews hide/unhide ke sath (doctor rating
  dobara calculate hoti hai), Notifications, aur Specializations, Cities
  aur un ke aliases ka basic CRUD. Jo specialization ya city doctors use
  kar rahe hon woh delete nahi hoti.
- Har admin action ka audit log banta hai: approve, reject, suspend,
  activate, settings change, review hide, PMDC change waghera.
- Naya doctor register ho to admin notification banti hai.

Emails English aur Urdu dono mein hain, doctor ki preferred language ke
mutabiq: registration submission confirmation, approval (login email aur
login link ke sath, **password kabhi nahi**), rejection reason ke sath,
aur request-info. Emails queue par jati hain. Local par `MAIL_MAILER=log`
hai, asal SMTP launch par `.env` mein lagana hoga, aur queue worker
(`php artisan queue:work`) chalana hoga agar `QUEUE_CONNECTION=database` ho.
