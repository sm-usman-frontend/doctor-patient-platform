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

## Ek click mein localhost par chalana (Windows)
Project folder mein `start-local.bat` par double click karein. Pehli dafa
ye backend/frontend packages install karega, SQLite database banayega,
admin password poochega (admin email `admin@test.com`), phir backend aur
frontend alag window mein start karke browser mein
`http://localhost:5173` khol dega. Zaroori: PHP 8.2+, Composer aur
Node.js 20+ pehle se install hon, warna file saaf bata degi ke kya
missing hai. Band karne ke liye dono kaali window band kar dein.

Admin login na ho ya password bhool jayein to project folder mein
`reset-admin.bat` par double click karein. Ye naya admin password
poochega, `admin@test.com` ka account database mein bana/update karke
khud verify karega aur "Admin login tayyar hai: admin@test.com" likh
kar dikhayega.

### Asal email Gmail par bhejna (Windows localhost)
Pehli dafa local email `MAIL_MAILER=log` par hoti hai, is liye password
reset email Gmail par nahi jati, sirf `backend/storage/logs/laravel.log`
mein jati hai. Asal email chalane ke liye project folder mein
`setup-email.bat` par double click karein. Ye Gmail address aur Gmail
**App Password** poochega, `backend/.env` mein Gmail SMTP setting
(`smtp.gmail.com`, port 587, TLS) save karega, phir usi Gmail par test
email bhej kar verify karega. Test email mil jaye to Backend/Frontend
window band karke `start-local.bat` dobara chalain; `start-local.bat`
SMTP setting ko kabhi overwrite nahi karta.

**Gmail ka aam password mat lagain, sirf App Password lagain.**
App Password bananay ke steps:

1. Google Account kholein: `myaccount.google.com`
2. **Security** mein jayein
3. **2-Step Verification** ON karein
4. **App passwords** kholein
5. Naya app password banayein, naam `Doctor-Patient Platform` rakhein
6. Jo 16 harf ka App Password mile, woh `setup-email.bat` mein likhein

App Password sirf apne computer ki `backend/.env` mein rehta hai.

Email setting check karne ke liye `check-email.bat` chalain. Ye mailer,
transport, host, bhejne wali email aur password set hai ya nahi (password khud
kabhi nahi dikhata) saaf dikhata hai, aur pooch kar kisi bhi address
par professional test email bhejta hai. Agar setting `log` par ho to
ye saaf likhta hai ke email Gmail par nahi jayegi, pehle
`setup-email.bat` chalain.

Agar `Unsupported mail transport []` error aaye to ye App Password
ka masla nahi hai, email setting ka masla hai: `MAIL_URL` khaali
string par ho to Laravel transport khaali kar deta hai. `MAIL_URL`
hamesha `null` rakhein aur `setup-email.bat` dobara chalain, woh
purani duplicate/khaali MAIL_ lines saaf karke sahi setting likh deta hai.

**Saaf sach:** localhost se Gmail SMTP par bheji gayi email ke
Inbox/All Mail mein janay aur Spam/Junk mein na janay ki guarantee
koi nahi de sakta. Gmail apne filter se faisla karta hai. Tamam
emails professional template (HTML aur plain-text dono, saaf subject,
bhejne walay ka naam Doctor-Patient Platform) se jati hain, lekin
asal professional delivery live domain par hoti hai:

1. Apna domain lein, masalan `doctorpatient.pk`
2. Bhejne wali email domain ki rakhein, masalan `noreply@doctorpatient.pk`
3. Resend, Brevo ya Mailgun jaisi email service lein aur us ki SMTP
   setting production `.env` mein lagain
4. Domain par service ke diye gaye **SPF**, **DKIM** aur **DMARC**
   DNS records lagain, is se Gmail ko tasdeeq hoti hai ke email asal
   website se aayi hai aur Inbox mein janay ke imkaan bohat barh jate hain
5. Localhost par Gmail App Password sirf test ke liye hai, live
   website par domain wali email service hi istemal karein

Usay chat, code ya GitHub par kabhi mat bhejein. Password reset email
na mile to Inbox ke sath Spam/Junk folder bhi check karein. Local log
driver par reset link `backend/storage/logs/laravel.log` mein saaf
likha milta hai taake localhost test ho sakay; production mein token
response mein kabhi nahi diya jata.

Doctor ki image/video profile par dikhne ke liye `start-local.bat` har
dafa `php artisan storage:link` chalane ki koshish karta hai. Windows
par symlink na banay to bhi koi masla nahi: backend ka mehfooz fallback
route `/storage/...` se sirf public media (doctor/clinic image aur
video) serve kar deta hai. Private payment screenshot is route se kabhi
nahi milta, woh sirf Super Admin ko authenticated route se milta hai.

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
aur request-info. Emails queue par jati hain. Local par pehle
`MAIL_MAILER=log` hota hai; asal Gmail email ke liye upar wala
`setup-email.bat` chalain. Production SMTP launch par `.env` mein
lagana hoga, aur queue worker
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
| POST | `/api/v1/doctors/{slug}/reviews` | Registered patient ek doctor ko sirf ek dafa rating/review de |
| PUT/DELETE | `/api/v1/doctors/{slug}/reviews/{review}` | Rating ek dafa ke baad locked hai, edit/delete 403 |
| GET | `/api/v1/patient/reviews` | Patient ke apne reviews |
| PUT/DELETE | `/api/v1/patient/reviews/{review}` | Rating ek dafa ke baad locked hai, edit/delete 403 |

Listing filters: `specialization_id`, `city_id`, `province_id`,
`fee_min`, `fee_max`, `min_rating`, `consultation=online|in_clinic`,
`available_today=1` (aaj ka din Asia/Karachi se ginna jata hai).
Sort: `rating`, `fee_asc`, `fee_desc`, `experience`, `latest`.

Review rule (17 December 2026 ko hacker ki hidayat se update): har
registered/login patient kisi bhi approved public doctor ko rating aur
review de sakta hai, appointment accept hona lazmi nahi. Ek patient
account (ek Gmail) ek doctor ko sirf ek dafa rating de sakta hai; dusri
koshish par saaf English/Urdu message aata hai aur purani rating nahi
badalti. Rating denay ke baad patient usay edit ya delete bhi nahi kar
sakta. Rating/review doctor profile par publicly nazar aata hai aur
listing card par average rating/reviews count update hota hai. Jis
patient ki appointment accept ya complete hui ho us ke review par
"Verified Patient" badge aata hai, baqi reviews baghair badge ke public
nazar aate hain. Doctor aur admin review nahi de sakte, guest ko
login/register ka message milta hai. Rating 1-5 stars, comment zyada se
zyada 1000 characters. Super Admin ghalat/abusive review hide kar sakta
hai; hide honay par woh public se ghayab ho jata hai aur rating
average/count dobara calculate hoti hai. Purane reviews delete nahi
hote.

Frontend pages: `/doctors` (cards, filters, sort, skeleton loading,
mobile par band honay walay filters), `/doctors/{slug}` (profile, Call,
WhatsApp, Share, timings, clinic image/video, reviews, review form) aur
`/patient/dashboard` (apni maloomat, meri di hui ratings/reviews ke sath,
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

## Phase 9: SEO aur security hardening

### SEO jo lag gaya
- Home, doctors listing, doctor profile, city landing page
  (`/doctors/city/peshawar`) aur specialization landing page
  (`/doctors/specialization/cardiologist`) ka alag title aur meta
  description English/Urdu ke hisab se banta hai. Doctor profile ke
  title mein naam, specialization aur city aata hai.
- Canonical link, `hreflang` English/Urdu (`?lang=en`, `?lang=ur`),
  Open Graph aur Twitter card tags lag gaye hain. Share par doctor ki
  profile tasveer istemal hoti hai, tasveer na ho to placeholder logo.
- Schema.org JSON-LD: home par `WebSite` + `SearchAction`, listing par
  `CollectionPage` + `ItemList`, doctor profile par `Physician` aur
  clinic ho to `MedicalClinic`. `AggregateRating` sirf tab jata hai
  jab asal visible reviews hon, asal average/count ke sath. Koi fake
  rating nahi banti.
- Backend `GET /sitemap.xml` home, listing, legal pages, tamam public
  doctor profiles, tamam city aur specialization pages `lastmod` ke
  sath deta hai. Pending/rejected/suspended/expired doctor sitemap
  mein kabhi nahi aata. Tamam URL backend `.env` ke `FRONTEND_URL` se
  bante hain.
- Backend `GET /robots.txt` public pages allow karta hai aur admin,
  dashboards, login, password aur `/api/` disallow karta hai, sitemap
  ka mukammal URL bhi deta hai. Frontend `public/robots.txt` bhi hai.
- Frontend `.env` mein `VITE_SITE_URL` asal website domain par rakhein,
  backend `.env` mein `FRONTEND_URL` bhi wohi domain ho.

**Sach baat, prerender/SSR:** ye React SPA hai. SEO tags JavaScript
chalne ke baad bante hain. Google aam taur par JavaScript chala kar
index kar leta hai, lekin WhatsApp/Facebook share preview aksar
JavaScript nahi chalate, is liye doctor profile share par har dafa
sahi tasveer/naam ki guarantee nahi hai. Behtareen SEO ke liye launch
par public pages (home, listing, city, specialization, doctor
profile) ke liye prerender ya SSR lazmi lagayein, masalan build-time
prerender service, Laravel se crawler ke liye meta HTML, ya public
pages ko SSR framework par le jana. Is phase mein jhooti ranking ya
share-preview guarantee nahi di gayi. Production server par frontend
domain ke `/sitemap.xml` aur `/robots.txt` ko Laravel backend ke inhi
routes par proxy karein taake asal domain wala sitemap mile.

### Security jo lag gayi
- Security headers har backend jawab par: `X-Content-Type-Options`,
  `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`.
  HSTS sirf production HTTPS par lagta hai.
- CSP pehle `Content-Security-Policy-Report-Only` hai
  (`CSP_REPORT_ONLY=true`) taake asal domain, storage, fonts aur
  video dekh kar policy theek ki ja sakay aur site achanak toote nahi.
  Launch ke baad browser reports saaf hon to `.env` mein
  `CSP_REPORT_ONLY=false` karke asal CSP on karein. Frontend alag
  static hosting par ho to yehi headers wahan web server/CDN se bhi
  lagayein, Laravel headers sirf backend jawab par aate hain.
- CORS sakht hai: sirf `CORS_ALLOWED_ORIGINS` mein likhi frontend
  origins ko browser se API milegi. Ye khali ho to `FRONTEND_URL`
  istemal hota hai. Production mein `*` kabhi mat rakhein.
- Rate limits: login 5/minute email+IP aur 20/minute IP, registration
  5/minute email+IP, forgot password 3/minute email+IP, password
  change/delete 5/minute, search 60/minute, suggestions 120/minute,
  reviews 10/minute, resubscription 5/minute.
- Sanctum token expiry `.env` se hai:
  `SANCTUM_TOKEN_EXPIRATION_MINUTES=10080` yani 7 din. Password change
  par doosre tamam tokens khatam ho jate hain, password reset par bhi.
- Role/IDOR audit: admin routes sirf admin, doctor routes sirf apna
  doctor record, patient review sirf apna, doctor message sirf apna.
  Suspended patient dobara login karke naya token nahi le sakta.
- Tamam upload tasveerein (profile, clinic, payment screenshot) GD se
  dobara encode hoti hain, is liye EXIF/GPS/camera metadata hat jata
  hai. File naam random rehta hai. Payment screenshot hamesha private
  disk par rehta hai aur sirf admin dekh sakta hai. Animated
  WebP/PNG sanitized honay par pehla frame ban sakta hai.
- Frontend mein `dangerouslySetInnerHTML` istemal nahi hota, doctor/
  patient ka likha text React escape karke dikhata hai. JSON-LD bhi
  `JSON.stringify` se banta hai, user ka HTML nahi chalta.

### Account deletion aur legal pages
- Patient dashboard aur doctor password page par **Delete account**
  hai. `DELETE /api/v1/me` password confirm ke baghair kaam nahi
  karta. Super Admin is tareeqay se delete nahi ho sakta.
- Patient delete ho to login, tokens aur us ke reviews hat jate hain,
  mutasir doctors ki rating dobara calculate hoti hai.
- Doctor delete ho to public profile, media, timings, messages,
  reviews aur payment screenshots hat jate hain. Sirf ghair-shakhsi
  payment record (amount, method, status, period) accounting ke liye
  rehta hai, naam/email/phone/password/screenshot nahi rehte.
- Privacy Policy (`/privacy-policy`), Terms (`/terms`) aur Medical
  Disclaimer (`/medical-disclaimer`) English/Urdu mein hain aur footer
  se linked hain. Payment EasyPaisa/JazzCash aur screenshot sirf admin
  ke dekhne ki baat privacy page par saaf likhi hai.
- **Ye legal text qanooni mashwara nahi hai.** Launch se pehle
  Pakistan ke wakeel se privacy policy, terms, medical disclaimer,
  refund/renewal rules aur data retention lazmi check karwayein.

### Production launch checklist
1. `APP_ENV=production`, `APP_DEBUG=false`, mazboot `APP_KEY`, asal
   `APP_URL`, `FRONTEND_URL`, `CORS_ALLOWED_ORIGINS` aur frontend
   `VITE_SITE_URL` HTTPS domain par rakhein.
2. Poori site HTTPS par ho, HTTP se HTTPS redirect ho. HSTS tabhi
   asar karega. `.env` file web root se bahir/private ho, Git mein
   kabhi na jaye, file permissions sakht hon.
3. MySQL 8 par `migrate:fresh --seed` aur poora test asal database par
   launch se pehle chalain. Abhi tests SQLite par hain, MySQL 8 test
   baaki hai.
4. Asal SMTP lagakar registration, approval, rejection, renewal aur
   password reset emails test karein. Abhi mail log/array par test hui
   hai, asal SMTP test baaki hai.
5. Queue worker hamesha chale (`php artisan queue:work`) aur scheduler
   cron har minute chale: `* * * * * php artisan schedule:run`.
   Is ke baghair emails, reminder, grace aur lock waqt par nahi honge.
6. Database backup rozana automatic ho, backup alag jagah rakhein aur
   restore test bhi karein. Uploaded public/private files ka backup
   bhi shamil ho.
7. Server par PHP GD + EXIF, ffmpeg/ffprobe, sahi upload limits aur
   private storage ki hifazat check karein. Private disk web se direct
   accessible bilkul na ho.
8. Logs rozana dekhein, failed jobs, 5xx errors, login rate-limit aur
   zero-result searches par nazar rakhein. Log mein password ya payment
   screenshot path kabhi na likhein.
9. Super Admin mazboot password rakhe, EasyPaisa/JazzCash account
   admin settings se bharein, aur CSP reports dekh kar
   `CSP_REPORT_ONLY=false` karein.
10. Public pages ke liye prerender/SSR aur sitemap/robots proxy launch
    se pehle mukammal karein, phir Google Search Console mein sitemap
    submit karke indexing check karein.

## Phase 10: Mobile app (Capacitor Android / iOS)

Wohi React website Capacitor se Android aur iOS app ban jati hai.
Native project `frontend/android` aur `frontend/ios` mein tayyar hai.
**Asal APK/AAB/IPA yahan nahi bani:** Android build ke liye Android
Studio (JDK + Android SDK) aur iOS build ke liye Mac + Xcode + Apple
Developer account chahiye. Poori hidayat
`docs/mobile-app-store-guide.md` mein hai, woh lazmi parhein.

### App chalana / build karna

```bash
cd frontend
npm install
pip install Pillow     # icon/splash banane ke liye, sirf pehli dafa
npm run app:icons      # icon/splash PNG banata hai (Git mein nahi hote)
npm run cap:sync       # web build + native projects mein copy
npm run cap:android    # Android Studio mein kholta hai
npm run cap:ios        # Xcode mein kholta hai (sirf Mac par)
```

### Lazmi baatein

- **App ID abhi placeholder hai:** `frontend/capacitor.config.json`
  mein `com.example.doctorpatient`. Launch se pehle asal app ID
  rakhein, ek dafa store par chala gaya to badla nahi ja sakta.
  App naam bhi abhi placeholder hai.
- **API address:** app build se pehle `frontend/.env` mein
  `VITE_API_BASE_URL` asal server ke HTTPS address par rakhein,
  app mein `localhost` nahi chalta. Backend `.env` ke
  `CORS_ALLOWED_ORIGINS` mein app origins
  (`http://localhost,capacitor://localhost`) bhi shamil karein.
- **Icon/splash aur gradle wrapper** binary hain, Git mein nahi
  hain. Clone ke baad `npm run app:icons` chalain, gradle wrapper
  Android Studio khud theek kar leta hai.
- **Keystore** (Android signing) kabhi Git mein na dalen, mehfooz
  jagah backup ke sath rakhein.
- App mein status bar teal hai, Android back button peeche le jata
  hai aur pehle page par tasdeeq ke baad app band karta hai,
  WhatsApp/bahir ke link system browser mein khulte hain, web wali
  splash app mein dobara nahi aati.
- Website par **Get App banner** hai. Store link
  `frontend/.env` ke `VITE_GOOGLE_PLAY_URL` aur
  `VITE_APP_STORE_URL` se aate hain, khali hon to "jald aa raha hai"
  likha aata hai. App ke andar banner nazar nahi aata.
- **Payment policy ki warning:** Apple digital service ki payment
  par apna In-App Purchase maang sakta hai, EasyPaisa/JazzCash wala
  tareeqa App Store review mein ruk sakta hai. Google Play ki policy
  bhi check karein. Tafseel store guide mein hai.
- Version badalna ho to `frontend/package.json`,
  `frontend/android/app/build.gradle` (`versionName`/`versionCode`)
  aur Xcode (Version/Build) teeno jagah badlein.

## Localhost feedback fixes (16 December 2026)

Hacker ki localhost testing ke baad ye tabdeeliyan hui hain:

- **Image/video har aam format mein:** profile picture, clinic image,
  payment screenshot par JPG, JPEG, PNG, WebP, GIF, BMP, SVG, AVIF,
  HEIC, HEIF aur TIFF accept hain. Clinic video par MP4, MOV, WebM,
  AVI, MKV, M4V, 3GP, WMV aur FLV accept hain. Size limits wohi hain
  (2 MB / 5 MB / 5 MB / 10 MB). Video ki 15 second check sirf tab
  lagti hai jab ffprobe duration parh sakay. Executable/script file
  (php, exe, js, html) kabhi accept nahi hoti. SVG mein se script
  saaf kar diya jata hai. Jo format browser na chala sakay (masalan
  HEIC tasveer ya MKV video) wahan open/download link aata hai.
- **Payment account select karte hi show:** EasyPaisa select karne
  par title USMAN ABBAS QURESHI aur number 03148009273, JazzCash
  select karne par title USMAN ABBAS QURESHI aur number 03205584403
  saaf box mein copy button ke sath dikhta hai, registration aur
  resubscription dono par. Ye values settings mein hain, Super Admin
  Settings page se badal sakta hai. Purani database par sirf
  `git pull` aur `start-local.bat` dobara chalane se migration khali
  settings khud bhar degi.
- **Login/Register chooser:** header ke Login aur Create account par
  pehle screen aati hai: Login/Register as Patient aur Login/Register
  as Doctor, do bare card. Puranay direct routes
  (`/patient/login`, `/doctor/register` waghera) bhi chalte hain.
- **Poore Pakistan ke shehar:** 400 se zyada shehar, district
  headquarters aur qasbay database mein hain, har ek ke province aur
  district ke sath. Doctor registration, profile edit aur patient
  listing filter mein city typeahead hai: type karte hi milte julte
  naam aate hain, select karne par province khud set ho jata hai.
  Shehar list mein na ho to doctor khud naam likh kar province select
  kar sakta hai, backend woh city bana leta hai. Smart search naye
  shehron ko bhi pehchanta hai.
  City suggestions endpoint: `GET /api/v1/cities/suggestions?q=Gujr`
- **Custom specialization:** specialization list ke sath
  "Other (write your own)" option hai. Doctor apni specialization
  khud likh sakta hai, backend usay bana leta hai aur profile,
  listing aur search mein wohi dikhti hai.
- **App download on hai (PWA):** website installable PWA hai
  (manifest, icons, service worker). Get App banner mein enabled
  **Install App** button hai jo browser ka install prompt kholta
  hai, prompt na mile to Add to Home Screen ki hidayat dikhti hai.
  Asal Play/App Store link abhi nahi hain, is liye store ke liye
  "coming soon" saaf likha hai, koi fake link nahi. App ke andar
  banner chhupa rehta hai.

## Localhost feedback round 2 (16 December 2026)

- **GD na ho to bhi image upload:** kuch XAMPP installs mein PHP ki GD
  extension band hoti hai, jis se
  `Call to undefined function App\Services\imagecreatefromjpeg()`
  error aata tha. Ab tamam GD functions check karke use hote hain:
  GD na ho to image asal file ki surat mein randomized naam se save
  ho jati hai, upload kabhi crash nahi hota. EXIF/GPS stripping sirf
  GD honay par hoti hai, is liye production server par GD on rakhna
  behtar hai.
- **File remove button:** doctor registration ke tamam file fields
  (profile picture, clinic image, clinic video, payment screenshot),
  doctor media edit aur resubscription screenshot par preview ke sath
  saaf **✕ Remove file** button hai. Dabane se file clear ho jati hai
  aur dobara select kar sakte hain.
- **Nayi splash animation:** dil ki dharkan wali ECG line chalti hai,
  logo heartbeat ki tarah pulse karta hai, peeche rangon ke halke
  gole tairte hain aur naam ke harf ek ek karke aate hain.
  Patient/Doctor button aur Skip waisa hi hai, takreeban 1.8 second,
  reduced-motion par splash nahi aata.
- **Specialization typeahead:** ab "Other" select karne ki zaroorat
  nahi. Doctor specialization likhna shuru kare to milti julti
  specializations suggestions mein aati hain, aur jo naam woh likhe
  wohi accept ho jata hai (`specialization_name`), chahe list mein
  ho ya na ho. Registration aur profile edit dono par. Purana
  `specialization_id` aur `custom_specialization` bhi chalta hai.


## Phase A: Appointment, Live Availability, Verified Review, Near Me (17 December 2026)

Marham ke gaps walay plan ka Phase A aur hacker ki Near Me hidayat
mukammal hai. Video consultation, lab tests aur medicine delivery
abhi nahi banaye, woh Phase C (baad ka) hai.

- **Appointment request:** patient doctor profile se date, time,
  in-clinic/online, phone aur note ke sath request bhejta hai. Doctor
  dashboard se Accept / Reject (wajah lazmi) / Complete / Cancel karta
  hai, patient bhi cancel kar sakta hai. Har status (pending,
  accepted, rejected, cancelled, completed) dono dashboards mein saaf
  dikhta hai, dono ko email (English/Urdu) aur dashboard notification
  jati hai. Super Admin tamam appointments dekh sakta hai. Ek patient
  ek doctor ko ek din mein duplicate pending request nahi bhej sakta,
  guzri hui date reject hoti hai. Patient ka phone sirf usi doctor ko
  dikhta hai jis ko appointment bheji gayi.
- **Live availability:** doctor ek button se "aaj clinic par hoon /
  nahi hoon" set karta hai. Setting sirf usi din (Asia/Karachi) ke
  liye hai, aglay din khud reset samjhi jati hai. Listing card aur
  profile par badge aata hai aur "sirf aaj available" filter kaam
  karta hai. Purani weekly timings aur available-today filter waisay
  hi hain.
- **Public one-time review:** har registered patient kisi bhi approved
  public doctor ko ek dafa rating/review de sakta hai, appointment
  lazmi nahi. Ek Gmail/account se dusri rating block hai aur pehli
  rating edit/delete se bhi nahi badalti. Accepted/completed
  appointment walay patient ke review par "Verified Patient" badge
  aata hai, baqi reviews baghair badge ke public nazar aate hain.
  Purane reviews delete nahi hue.
- **Near Me / Mere Nazdeek:** home aur listing par button hai. Click
  par browser location permission mangta hai, user apni zaroorat
  likhta hai (maslan "dil ka doctor", smart search English/Urdu/Roman
  Urdu) aur radius (10/25/50 km ya sab) chun sakta hai. Nazdeek
  tareen doctor pehle aata hai, card par faasla km mein likha hota
  hai (backend Haversine se calculate karta hai). Doctor registration
  aur profile edit mein "Meri mojooda location use karo" button se
  clinic location set hoti hai, haath se bhi likh sakte hain, Pakistan
  ki hudood se bahar value reject hoti hai. Jis doctor ki exact
  location nahi, woh sheher match par baad mein aata hai aur faasla
  "sheher ke hisaab se" saaf likha hota hai, jhoota faasla nahi
  dikhaya jata. Permission na mile to sheher likh kar search ka
  fallback hai. Patient ki location save nahi ki jati, sirf search
  ke liye istemal hoti hai (privacy page mein likha hai).
- **Refund / cancellation policy:** `/refund-policy` page English +
  Urdu, footer se link. Doctor listing fee aur appointment
  cancellation ke rules saaf likhe hain, koi jhoota waada nahi.
- **WhatsApp support:** har page par floating button, number aur
  jawab ka waqt (support hours) admin settings se aata hai,
  hardcode nahi. Admin Settings mein support hours badal sakte hain.
- Migration `2026_12_17_180000_phase_a_appointments_near_me`
  start-local.bat chalane par khud lag jati hai, alag command nahi
  chalani.
