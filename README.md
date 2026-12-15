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

## Phase 5: Doctor dashboard, resubscription aur expiry system
Approved doctor login ke baad `/doctor/dashboard` par jata hai. Wahan
profile completeness, subscription card (joining date, ending date,
grace date, baaki din), rating aur reviews count nazar aata hai.

Doctor pages: `/doctor/profile` (profile edit, email change nahi hota),
`/doctor/availability` (din aur time slots), `/doctor/media` (profile
picture 2 MB, clinic image 5 MB, clinic video MP4 10 MB/15 seconds,
badalna aur hatana, purani file disk se delete ho jati hai),
`/doctor/reviews`, `/doctor/messages`, `/doctor/password` aur
`/doctor/resubscription`. Tamam pages English/Urdu aur RTL ke sath hain.

| Method | Endpoint | Kaam |
|---|---|---|
| GET | `/api/v1/doctor/dashboard` | Completeness, subscription, rating, banner messages |
| GET/PUT | `/api/v1/doctor/profile` | Apni profile dekho/badlo, email/role nahi |
| PUT | `/api/v1/doctor/availability` | Time slots poori tarah replace |
| POST/DELETE | `/api/v1/doctor/media/{type}` | profile_picture, clinic_image, clinic_video |
| GET | `/api/v1/doctor/reviews` | Mile hue reviews, chupaye gaye nahi dikhte |
| GET | `/api/v1/doctor/messages` | Admin messages, read/mark-all bhi hai |
| GET/POST | `/api/v1/doctor/resubscription` | Fee, accounts, screenshot submit |
| GET | `/api/v1/admin/payments` | Pending payments, renewal samait |
| POST | `/api/v1/admin/payments/{id}/approve-renewal` | Renewal approve, dates khud set |
| POST | `/api/v1/admin/payments/{id}/reject-renewal` | Renewal reject, reason lazmi |
| POST | `/api/v1/admin/doctors/{id}/message` | Doctor dashboard par top banner message |

Resubscription rule: doctor Rs. 1000 EasyPaisa/JazzCash account par
bhej kar screenshot upload karta hai. Screenshot private disk par rehta
hai, sirf Super Admin dekhta hai. Ek pending renewal ke hotay hue doosra
submit nahi hota. Admin ko notification milti hai aur doctor ko
confirmation email jati hai.

Renewal approve honay par dates is tarah set hoti hain:
- Expiry se pehle approve ho to naye 30 din purani ending date ke baad
  judte hain, baaki din zaya nahi hotay.
- Grace period ya account lock ke baad approve ho to nayi joining date
  approval wala din, ending 30 din baad aur grace 33 din baad hoti hai,
  account unlock ho jata hai aur profile patients ko dobara nazar aati hai.
- Reject par reason lazmi hai, doctor ko email aur dashboard message
  jata hai, aur woh dobara screenshot bhej sakta hai.

### Expiry scheduler (production par lazmi)
Artisan command `subscriptions:check` rozana 00:05 par schedule hai:
- Ending se 3 din pehle doctor ko reminder banner aur email.
- Ending date par Super Admin ko notification ke doctor ka month
  complete ho gaya, aur doctor ko grace warning banner.
- 3 din ki grace khatam honay par profile patients se chup jati hai,
  dashboard lock ho jata hai, lock screen par admin number
  (settings se, abhi 03205584403), Call, WhatsApp aur Resubscription
  button aata hai. Locked doctor sirf resubscription, admin messages
  aur logout kar sakta hai, profile edit nahi kar sakta.
- Ek hi reminder/notification dobara nahi banta, command do dafa
  chalane par duplicate nahi hota.

Production server par Laravel scheduler ka cron **lazmi** lagana hoga,
warna reminder, grace aur lock khud nahi chalenge. Server par ye ek
cron entry add karein (path apne project ke hisab se badlein):

```cron
* * * * * cd /path/to/doctor-patient-platform/backend && php artisan schedule:run >> /dev/null 2>&1
```

Manual check ke liye kabhi bhi chala sakte hain:

```bash
cd backend
php artisan subscriptions:check
php artisan schedule:list
```

## Phase 6: Patient doctor listing, profile aur reviews
Home page par asal featured/top-rated doctors, specialization cards aur
city cards backend se aate hain, sirf asal counts ke sath. Doctor na hon
to saaf khali message aata hai, koi fake doctor ya fake count nahi dikhta.
Search box smart hai (Phase 7): English, Urdu aur Roman Urdu ek hi box
mein samajhta hai, tafseel neeche Phase 7 section mein hai.

Patient ko sirf approved doctor nazar aata hai jis ki subscription active
hai ya grace period chal raha hai. Pending, rejected, suspended aur
expired/locked doctor listing aur profile dono mein kabhi nazar nahi aata.
Doctor ka email ya payment maloomat public jawab mein kabhi nahi jati,
profile par sirf Call/WhatsApp ke liye phone number jata hai.

| Method | Endpoint | Kaam |
|---|---|---|
| GET | `/api/v1/home` | Featured doctors, specializations aur cities asal counts ke sath |
| GET | `/api/v1/doctors` | Public listing, filters, sort, smart `q` search, pagination |
| GET | `/api/v1/doctors/{slug}` | Public profile, timings, media, reviews pagination |
| POST | `/api/v1/doctors/{slug}/reviews` | Login patient review de, dobara bhejne par purana update |
| PUT/DELETE | `/api/v1/doctors/{slug}/reviews/{review}` | Apna review badlo/hatao |
| GET | `/api/v1/patient/reviews` | Patient ke apne reviews |
| PUT/DELETE | `/api/v1/patient/reviews/{review}` | Dashboard se apna review badlo/hatao |

Listing filters: `specialization_id`, `city_id`, `province_id`,
`fee_min`, `fee_max`, `min_rating`, `consultation=online|in_clinic`,
`available_today=1` (aaj ka din Asia/Karachi se ginna jata hai).
Sort: `rating`, `fee_asc`, `fee_desc`, `experience`, `latest`.

Review rule: ek patient ek doctor ko ek hi review de sakta hai, dobara
submit karne par purana review update ho jata hai, naya nahi banta.
Doctor aur admin review nahi de sakte, guest ko login lazmi hai.
Rating 1-5 stars, comment zyada se zyada 1000 characters. Har create,
edit aur delete par doctor ki rating average/count dobara calculate
hoti hai. Admin ka chupaya gaya review public profile par nahi dikhta
aur patient ke edit se dobara visible nahi hota.

Frontend pages: `/doctors` (cards, filters, sort, skeleton loading,
mobile par band honay walay filters), `/doctors/{slug}` (profile, Call,
WhatsApp, Share, timings, clinic image/video, reviews, review form) aur
`/patient/dashboard` (apni maloomat, mere reviews edit/delete ke sath,
password change). Tamam text English/Urdu mein hain, Urdu mein doctor ka
Urdu naam, about aur specialization jahan maujood ho wahan dikhta hai.

## Phase 7: Multilingual smart search (English / Urdu / Roman Urdu)
Ek hi search box teeno zubanain mila hua samajhta hai, user ko language
select nahi karni parti. Lazmi examples test mein pass hain:

| Search | Matlab |
|---|---|
| `Dil ka doctor in Peshawar` | Cardiologist + Peshawar |
| `Skin Specialist in Islamabad` | Dermatologist + Islamabad |
| `Bachon ka doctor` | Pediatrician |
| `Dr Ahmed in Lahore` | Naam Ahmed + Lahore |
| `دل کا ڈاکٹر پشاور` | Cardiologist + Peshawar |

Kaise kaam karta hai (`backend/app/Services/SmartSearchService.php`):
- Query normalize hoti hai: English chote bare haroof ek jaisay, Urdu
  digits (۱۰۰۰) English digits mein, Arabic/Urdu haroof ke farq
  (ي/ی, ك/ک, ه/ہ) khatam, harakat aur nishan saaf.
- Specialization, city aur province alias tables se pehchane jate hain,
  lambe phrase pehle match hotay hain (`naak kaan gala` = ENT,
  `dil` = Cardiologist, `zanana` = Gynecologist, `aankh` = Eye,
  `dant wala` = Dentist, `Pishawar`/`پشاور` = Peshawar).
  Seeder mein 201 specialization alias aur 53 city alias hain, naye
  alias Super Admin panel ke catalog se kabhi bhi add ho sakte hain.
- Noise words (`ka`, `ki`, `in`, `mein`, `dr`, `doctor`, `specialist`,
  `کا`, `میں`, `ڈاکٹر` waghera) hat jate hain, baaki lafz doctor ka
  naam samjha jata hai. Naam English aur Urdu dono par milta hai aur
  aam spelling farq chalta hai (Ahmed/Ahmad/احمد ek hi doctor).
- Doctor ka `search_text` registration aur profile edit par naam,
  specialization aur city ke tamam alias ke sath normalized banta hai.
- Jawab mein `interpreted` maloomat aati hai (specialization, city,
  province, naam) jis se frontend chips dikhata hai, chip hatane par
  woh hissa search se nikal jata hai.
- Sakht match na mile to naram tareeqa: pehle city hata kar
  specialization ke doctors, phir specialization hata kar city ke
  doctors. Jawab mein `similar_results: true` aata hai aur frontend
  saaf batata hai ke exact doctor nahi mila, ye qareebi results hain.
  Ghair public doctor search mein kabhi nahi aata.
- Har search `search_logs` mein save hoti hai (query, pehchani
  maloomat, results count). Admin panel mein **Search Logs** page hai
  jahan zero-result searches alag dekh sakte hain aur wahan se catalog
  mein naye alias add karne ka link milta hai.

| Method | Endpoint | Kaam |
|---|---|---|
| GET | `/api/v1/doctors?q=...` | Smart search, Phase 6 filters/sort ke sath, `interpreted` aur `similar_results` jawab mein |
| GET | `/api/v1/search/suggestions?q=...` | Autocomplete: specialization, city, public doctor naam (max 10) |
| GET | `/api/v1/admin/search-logs?zero_only=1` | Admin search logs, summary aur top zero-result searches |

Search aur suggestions dono par rate limit lagi hai. Frontend par home
aur listing search box mein likhte hi suggestions aate hain (keyboard
up/down/enter ke sath), search URL mein rehti hai taake share aur back
button chale, aur zero result par spelling/city badalne ka mashwara aur
mashhoor searches ke button aate hain.


## Phase 8: Design polish, splash, hero aur animations

- **Design system:** tamam rang `frontend/src/App.css` ke shuru mein
  CSS variables mein hain (`--teal` #0e9aa7 primary, `--navy` gehra
  text, `--mint` halka background, `--accent` #f4a261, success/danger/
  warning status rang). **Brand rang badalna ho to sirf ye variables
  badlein**, poori site (header, buttons, cards, hero, splash, footer)
  khud update ho jayegi. Asal naam/logo aane par `frontend/public/logo.svg`
  badal dein, header/footer/splash/favicon sab wahi file use karte hain.
- **Splash screen:** session ki pehli dafa 1.8 second animated splash
  (logo, naam, Patient/Doctor button, Skip). Har page par nahi aata,
  aur reduced motion walon ke liye bilkul band hai.
- **Hero:** bara heading English/Urdu, apni banayi hui SVG illustration
  (koi bahir ki copyright tasveer nahi), smart search sab se numayan,
  mashhoor search buttons ("Dil ka doctor", "Bachon ka doctor",
  "Skin specialist"). Koi fake doctor, rating ya ginti nahi dikhti.
- **Home sections:** featured doctors, specialization icons ke sath,
  cities, "kaise kaam karta hai" patient aur doctor dono ke 3 steps,
  aur doctor join wala hissa Rs. 1000/month saaf likha hua. Khali data
  par saaf empty state message aata hai.
- **Header/Footer:** sticky header, logo, navigation, language toggle
  hamesha nazar aata hai, mobile par hamburger menu. Footer mein aham
  links aur medical disclaimer hai ke platform sirf doctor dhoondhne
  ke liye hai, ilaaj ka mashwara nahi deta.
- **Polish:** buttons/cards/inputs/badges/tables ka ek jaisa style,
  hover par halki shadow, keyboard focus par saaf ring, skeleton
  loaders, scroll par halki fade/slide animation (reduced motion par
  band), Urdu RTL har page par (phone number aur back arrow ki
  direction bhi theek), 360px mobile par koi cheez bahir nahi nikalti,
  tasveeron par lazy loading aur fix size taake page uchle nahi.
- Ek purana bug bhi theek kiya: `/doctor/profile` par ghalti se public
  profile page laga tha, ab doctor ka asal profile edit page khulta hai.
