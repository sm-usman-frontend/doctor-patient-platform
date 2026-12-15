# Doctor-Patient Platform - Project Plan

Date started: 2026-12-15
Owner: Usman (hacker)
Stack requested: PHP Laravel REST API (document mein 11, security advisories ki wajah se Laravel 12 use kiya gaya), MySQL 8, ReactJS (Vite) + Bootstrap 5, English + Urdu RTL + Roman Urdu search, Web + Android + iOS (Capacitor)

## Tool check on Muse computer (2026-12-15)
- Node v24.22.1: available
- npm 10.9.4: available
- Git 2.43.0: available
- Python 3.12.3, SQLite3, FFmpeg/ffprobe: available
- PHP: not installed yet, can be installed on this Linux machine
- Composer: not installed yet, can be installed
- MySQL: not installed yet, can use MariaDB/MySQL locally for dev or SQLite for early tests, MySQL 8 for production
- Visual Studio Code: not needed. Muse writes, runs and tests code directly on its own computer. Code lives in ~/workspace/doctor-patient-platform/ and can be delivered as ZIP or pushed to GitHub if user provides repo access.

## Important limits to tell user honestly
- iOS final build/signing needs macOS + Xcode + Apple Developer account. This Linux machine cannot produce a signed iOS App Store build. Capacitor iOS project can be prepared here, final build needs Mac / cloud Mac CI.
- Android build is possible on Linux with Android SDK + JDK, signing key and Google Play account needed for release.
- Production launch needs: domain, hosting/VPS, SSL, SMTP email, EasyPaisa/JazzCash account title+number, admin email, logo/app name, privacy policy/terms.
- This is a large multi-phase product, not a one-message build. Deliver phase by phase with runnable code and tests.

## Decisions needed from user (defaults proposed)
1. App/platform name + logo (default: placeholder name/logo until provided)
2. Payment: doctor can submit without screenshot but admin cannot approve until screenshot exists (recommended default)
3. EasyPaisa / JazzCash number + account title (can add later in admin settings, placeholders for dev)
4. Super Admin email (placeholder for dev, change before launch)
5. Delivery: ZIP download vs GitHub repo (default: ZIP + local workspace)
6. Hosting/domain for live launch (later phase)

## Phases
1. Setup: Laravel API + React Vite, DB migrations/seeders (provinces, cities, specializations, aliases)
2. Auth & roles: patient, doctor, admin, password reset
3. Doctor registration multi-step, uploads, payment screenshot, status lifecycle
4. Admin panel: approve/reject, emails, settings, audit log
5. Doctor dashboard
6. Patient listing, profile, reviews
7. Multilingual smart search (EN/Urdu/Roman Urdu) + tests for 5 sample queries
8. i18n/RTL polish, animations, hero
9. SEO, security hardening, tests
10. Capacitor Android/iOS project, Get App banner, store release prep

## Core rules from document
- Unique email, never plain-text passwords in DB/email/logs
- Only approved doctors visible to patients
- Image max 5 MB, clinic video max 15 sec / 10 MB, client + server check
- Payment screenshots private, admin only
- One review per user per doctor
- Search examples must pass: Dil ka doctor in Peshawar; Skin Specialist in Islamabad; Bachon ka doctor; Dr Ahmed in Lahore; Urdu query for cardiologist Peshawar
- Subscription renewal system (added 2026-12-15, full detail in `docs/subscription-renewal-system.md`): approved doctor gets joining date and ending date 30 days later, reminder 3 days before, Super Admin notification on expiry, admin message shown as top banner in doctor app/web, Resubscription button in doctor profile showing admin-set EasyPaisa/JazzCash accounts with payment screenshot upload, admin approval auto-sets new 30-day period and unlocks, expiry gets a 3-day grace period with warning banner (user decision 2026-12-15), then non-renewal hides listing and locks dashboard to a lock screen showing admin contact 03205584403 with call/WhatsApp and Resubscription buttons.

## Phase 1 status (2026-12-15)
- PHP 8.3, Composer, Laravel 12.77, Sanctum 4.5, React Vite frontend scaffold ho gaya.
- Core migrations aur seeders (provinces, cities, aliases, specializations, settings) ban gaye.
- Health endpoint: `GET /api/v1/health`.

## Phase 2 status (2026-12-15)
- Auth mukammal: patient/doctor registration, login, logout, /me, change password,
  forgot/reset password, role middleware, Super Admin seeder (.env se).
- Doctor registration par status pending, pending doctor login par Under Review screen.
- Public lookups: provinces, cities, specializations.
- Frontend pages: patient/doctor register aur login, forgot/reset, dashboards,
  protected routes, English/Urdu RTL.
- Tests: backend 17 passed, frontend build pass, migrate:fresh --seed SQLite pass.

## Phase 3 status (2026-12-15)
- Doctor registration multi-step form: Account, Profile, Clinic, Payment, Submit,
  progress bar, har step validation, success popup English/Urdu.
- Uploads: profile picture 2 MB, clinic image 5 MB, clinic video MP4 10 MB/15 sec
  (browser + server ffprobe check), payment screenshot 5 MB private disk par.
- Payment methods endpoint settings table se fee aur EasyPaisa/JazzCash account deta
  hai, account abhi khali hain, koi fake number nahi dikhta.
- Availability per day multiple slots, overlap aur ghalat time reject.
- Bina screenshot registration ho sakti hai, payment record tabhi banta hai jab
  method ya screenshot diya jaye. Admin approval Phase 4 mein screenshot lazmi karega.

## Phase 4 status (2026-12-15)
- Super Admin panel mukammal: dashboard stats, pending/expiring/grace lists,
  doctor detail media aur zoomable payment screenshot ke sath.
- Approve sirf payment screenshot ke sath, dates khud set: start aaj,
  end 30 din, grace end 33 din. Reject reason, request-info, suspend/activate,
  PMDC verified toggle.
- Settings page se EasyPaisa/JazzCash account, fee, din, grace din, admin
  phone badal sakte hain, public payment-methods par foran nazar aata hai.
- Users, reviews hide/unhide rating recalculation ke sath, notifications,
  specializations/cities/aliases CRUD delete guards ke sath, audit log.
- Emails English/Urdu: submission, approval, rejection, request-info.
  Password kabhi email nahi hota. Asal SMTP aur MySQL 8 test launch par.

## Phase 5 status (2026-12-15)
- Doctor dashboard mukammal: profile completeness, subscription card
  joining/ending/grace/baaki din ke sath, rating/reviews, admin banner
  messages, expiry reminder aur grace warning banners.
- Profile, availability aur media edit (purani file delete), password
  change, apne reviews aur admin messages. Doctor sirf apna data.
- Resubscription: EasyPaisa/JazzCash settings se, screenshot private,
  pending duplicate band, admin notification, doctor ko email.
- Admin renewal approve/reject: expiry se pehle dates purani ending ke
  baad judti hain, grace/lock ke baad nayi joining approval wala din,
  account unlock. Reject reason ke sath, dobara submit mumkin.
- Admin doctor ko top banner message bhej sakta hai, ready-made expiry
  reminder template ke sath, message hata bhi sakta hai.
- Scheduler `subscriptions:check` rozana 00:05: 3 din pehle reminder,
  expiry par admin notification, grace warning, grace ke baad lock aur
  listing hide, duplicate notification nahi banta. Production par
  scheduler cron lazmi hai, README mein hidayat hai.
- Locked screen par admin number 03205584403 settings se, Call,
  WhatsApp aur Resubscription button. Locked doctor profile edit nahi
  kar sakta, resubscription aur messages kar sakta hai.
- Tests: backend 44 passed, frontend build pass, migrate:fresh --seed
  SQLite pass. Asal SMTP aur MySQL 8 test launch par.

## Phase 6 status (2026-12-15)
- Patient public listing mukammal: sirf approved active/grace doctors,
  pending/rejected/suspended/expired kabhi nazar nahi aate, dates bhi
  check hoti hain taake scheduler se pehle bhi expired na dikhe.
- Filters specialization/city/province/fee/rating/consultation/
  available_today (Asia/Karachi), sort rating/fee/experience/latest,
  simple q search naam/specialization/city par. Smart Roman Urdu
  search Phase 7 mein aayegi.
- Home par asal featured doctors aur specialization/city counts,
  doctor na hon to khali message, fake data nahi.
- Doctor profile slug URL par: Call/WhatsApp/Share, about, clinic,
  timings, clinic image/video, reviews, sections sirf data honay par.
- Reviews: sirf login patient, 1-5 stars, ek patient ek doctor ek
  review, dobara submit par purana update, edit/delete par rating
  recalculate, doctor/admin/guest review nahi de sakte, chupaya
  review public nahi dikhta aur edit se visible nahi hota.
- Patient dashboard: apni maloomat, mere reviews, password change.
- Tests: backend 51 passed, frontend build pass, lint 0 errors,
  migrate:fresh --seed SQLite pass. Asal SMTP aur MySQL 8 test launch par.

## Phase 7 status (2026-12-15)
- Multilingual smart search mukammal: ek hi box English, Urdu aur
  Roman Urdu samajhta hai. 5 lazmi examples test mein pass hain
  (Dil ka doctor in Peshawar, Skin Specialist in Islamabad,
  Bachon ka doctor, Dr Ahmed in Lahore, دل کا ڈاکٹر پشاور).
- Normalization: case, Urdu digits, Arabic/Urdu haroof farq, harakat.
  Alias phrase lambe pehle match, noise words hataye jate hain, baaki
  lafz naam hai Ahmed/Ahmad/احمد variants ke sath.
- Seeder alias barhaye gaye: 201 specialization, 53 city.
  search_text registration/profile edit par tamam alias ke sath
  normalized banta hai.
- Interpreted chips frontend par, chip hatane se woh hissa nikal
  jata hai. Sakht match na mile to similar results flag ke sath
  qareebi doctors. Suggestions autocomplete keyboard ke sath.
- Search logs admin panel mein zero-result filter aur top zero
  searches ke sath, catalog se alias add karne ka link.
- Tests: backend 61 passed, frontend build pass, lint 0 errors,
  migrate:fresh --seed SQLite pass. Asal SMTP aur MySQL 8 test launch par.


## Phase 8 status (2026-12-15)
- Design polish mukammal: CSS variables wala design system
  (teal #0e9aa7, navy, mint, accent #f4a261), Urdu font stack aur
  zyada line height, sticky header mobile menu ke sath, footer
  medical disclaimer ke sath.
- Animated splash sirf session ki pehli dafa 1.8 second, skip aur
  role buttons ke sath, reduced motion par band.
- Hero apni SVG illustration, smart search aur mashhoor search
  buttons ke sath. Home par featured doctors, specialization icons,
  cities, kaise kaam karta hai (patient/doctor 3 steps) aur doctor
  join hissa Rs. 1000/month ke sath. Fake data bilkul nahi.
- Listing/profile/auth/multi-step/dashboard/admin ka ek jaisa saaf
  style, skeleton loaders, empty states, focus ring, scroll reveal
  animation, RTL aur 360px mobile check, lazy loading tasveerein,
  favicon/placeholder logo SVG.
- Bug fix: /doctor/profile par asal profile edit page lagaya.
- Tests: backend 61 passed, frontend build pass, lint 0 errors
  (6 purani warnings), migrate:fresh --seed SQLite pass.

## Phase 9 status (2026-12-15)
- SEO meta/OG/Twitter/canonical/hreflang, Schema.org JSON-LD, sitemap.xml, robots.txt aur city/specialization landing pages ban gaye.
- Security headers, report-only CSP, sakht CORS, named rate limits, Sanctum token expiry, EXIF stripping aur account deletion lag gaya.
- Privacy Policy, Terms aur Medical Disclaimer English/Urdu pages ban gaye, wakeel se check launch se pehle baaki hai.
- Sach ye hai ke React SPA ke SEO tags JavaScript ke baad bante hain, behtareen SEO/share preview ke liye launch par prerender ya SSR baaki hai.
- Tests: backend 72 passed, frontend build pass. MySQL 8 aur asal SMTP test launch par baaki hain.

## Phase 10 status (2026-12-15)
- Capacitor 9 lag gaya: core, cli, android, ios, app, status-bar,
  splash-screen, browser plugins. Android aur iOS native project
  tayyar, webDir dist, appId placeholder com.example.doctorpatient
  (launch se pehle badalna lazmi, store ke baad badla nahi ja sakta).
- Asal APK/AAB/IPA nahi bani: is Linux machine par Java/Android SDK
  nahi, iOS build ke liye Mac + Xcode + Apple Developer account
  chahiye. Android Studio/Xcode mein khol kar build hoga.
- Icon/splash placeholder logo se script
  (frontend/scripts/generate-app-icons.py) se bante hain, PNG binary
  Git mein nahi jate, clone ke baad npm run app:icons lazmi hai.
  Gradle wrapper jar bhi Git se bahir hai.
- Native: status bar teal, Android back button tasdeeq ke sath,
  WhatsApp/bahir ke link system browser mein, web splash app mein
  nahi aati. Get App banner website par, store link .env se, app
  ke andar banner nahi dikhta.
- Store guide docs/mobile-app-store-guide.md: signed AAB, keystore
  hifazat, Play/App Store tayyari, data safety, account deletion,
  aur payment policy warning ke Apple EasyPaisa/JazzCash par
  In-App Purchase maang sakta hai, mumkin hai doctor payment sirf
  website par rakhna pare.
