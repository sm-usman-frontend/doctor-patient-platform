# Mobile App aur Store Guide (Phase 10)

Ye guide Doctor-Patient Platform ki Android aur iOS app banane aur
Google Play / App Store par dalne ke liye hai. App **Capacitor** se
banti hai: wohi React website app ke andar chalti hai aur Laravel API
se data leti hai. Alag native code nahi likhna parta.

## Sach baat pehle

- Is project ke sath **asal APK, AAB ya IPA file nahi bani**. Capacitor
  ka Android aur iOS project mukammal tayyar hai, lekin asal build ke
  liye Android Studio (Android) aur Mac par Xcode (iOS) chahiye.
- iOS ki final signed build sirf **Mac + Xcode + Apple Developer
  account** se banti hai. Windows ya Linux par iOS build nahi ho sakta.
- App ka naam aur logo abhi **placeholder** hain
  ("Doctor-Patient Platform"). Asal naam/logo launch se pehle badlein.

## Lazmi tabdeeliyan launch se pehle

### 1. App ID (sab se aham)

Abhi `frontend/capacitor.config.json` mein placeholder hai:

```json
"appId": "com.example.doctorpatient"
```

Launch se pehle isay asal app ID se badlein, masalan
`com.yourcompany.doctorpatient`. **Ek dafa app store par chali gayi
to app ID kabhi badla nahi ja sakta**, is liye pehli upload se pehle
soch kar rakhein. App ID badalne ke baad:

1. `frontend/capacitor.config.json` mein `appId` aur `appName` badlein.
2. Android: `frontend/android/app/build.gradle` mein `applicationId`,
   `frontend/android/app/src/main/res/values/strings.xml` mein
   `package_name` aur `custom_url_scheme`, aur
   `MainActivity.java` ka package/folder bhi naye ID ke hisab se karein.
   Asan tareeqa Android Studio ka "Refactor > Rename" hai.
3. iOS: Xcode mein target ki **Bundle Identifier** badlein
   (`frontend/ios/App/App.xcodeproj`).
4. Phir `npm run cap:sync` chalain.

### 2. API ka asal address

App mein `localhost` nahi chalta, woh phone ka apna address hota hai.
Build se pehle `frontend/.env` mein asal server ka HTTPS address
likhein:

```env
VITE_API_BASE_URL=https://api.example.com/api/v1
```

Backend ki `.env` mein CORS mein app origins bhi shamil karein,
warna app se API block ho jayegi:

```env
CORS_ALLOWED_ORIGINS=https://example.com,http://localhost,capacitor://localhost
```

(Android app ka origin aam taur par `http://localhost` hota hai,
iOS ka `capacitor://localhost`.)

### 3. Icon aur splash

Icon/splash ki PNG files Git mein nahi rakhi gayi hain (binary files
repo mein nahi jatein). Repo clone karne ke baad, pehli build se
pehle ye chalain:

```bash
cd frontend
pip install Pillow
npm run app:icons
```

Ye maujooda placeholder logo (teal background, safed cross, orange
pulse) se tamam Android/iOS icon aur splash sizes bana deta hai.
Asal logo aane par `frontend/resources/icon.svg` badlein aur script
dobara chalain, ya apni PNG files inhi jagahon par rakh dein.

### 4. Gradle wrapper

`gradle-wrapper.jar` bhi binary hai, Git mein nahi hai. Android
Studio project kholne par wrapper khud theek kar leta hai, ya
computer par Gradle ho to `frontend/android` mein
`gradle wrapper` chala lein.

## Roz ka kaam: web tabdeeli app mein lana

```bash
cd frontend
npm install        # sirf pehli dafa / naye package par
npm run cap:sync   # web build + Android/iOS mein copy
```

Phir Android Studio ya Xcode mein app chala kar test karein.
Sirf website ki tabdeeli ho to yehi kaafi hai, lekin **store par
naya version bhejne ke liye version number barhana lazmi hai**
(neeche dekhein).

## Version number

Har store upload par version barhana hota hai, warna store file
qabool nahi karta. Teen jagah hain, teeno ek sath badlein:

| Jagah | File | Misaal |
|---|---|---|
| Web/package | `frontend/package.json` ka `version` | `1.0.0` |
| Android | `frontend/android/app/build.gradle` mein `versionName` (dikhne wala) aur `versionCode` (har upload par +1) | `"1.0"`, `1` |
| iOS | Xcode mein **Version** (MARKETING_VERSION) aur **Build** (CURRENT_PROJECT_VERSION, har upload par +1) | `1.0`, `1` |

## Android: signed AAB banana

1. Computer par **Android Studio** install karein (us ke sath JDK aur
   Android SDK aa jata hai).
2. Upar wali lazmi tabdeeliyan kar lein, phir:
   ```bash
   cd frontend
   npm run app:icons
   npm run cap:android
   ```
   Is se Android Studio mein project khul jayega.
3. Pehli dafa **keystore** banain: Android Studio mein
   **Build > Generate Signed App Bundle / APK > Android App Bundle >
   Create new...** Keystore file aur us ke password **bohat mehfooz
   jagah rakhein, Git mein kabhi na dalen** (`.gitignore` mein
   `*.keystore`/`*.jks` pehle se band hain). Keystore gum ho jaye to
   app update karna mushkil/na-mumkin ho sakta hai, is liye backup
   alag jagah bhi rakhein.
4. Release build type se **signed AAB** banain. Google Play par AAB
   jata hai, APK sirf apne test ke liye hota hai.
5. Asal phone par test karein: login, smart search, doctor profile,
   Call/WhatsApp button, back button, Urdu RTL, payment screenshot
   upload.

## Google Play par dalna

- **Google Play Developer account** chahiye. Us ki ek dafa ki
  registration fees hoti hai, asal raqam aur shartein account banate
  waqt Google ki website par check karein, yahan qeemat ki koi
  guarantee nahi di ja rahi.
- Play Console mein app banain, signed AAB upload karein.
- Lazmi cheezein: app ka naam, mukhtasir aur tafseeli description
  (khaka neeche hai), icon 512x512, feature graphic, phone
  screenshots, category (Medical ya Health & Fitness), contact email.
- **Privacy policy ka public URL lazmi hai.** Website live honay par
  `https://example.com/privacy-policy` wala page dein, jo platform
  mein pehle se bana hai.
- **Data safety form** mein sach batana hoga ke app kya data leti
  hai: naam, email, phone, tasveerein (profile/clinic/payment
  screenshot), reviews. Ye bhi batana hoga ke data server par jata
  hai, payment screenshot sirf admin dekhta hai, aur account delete
  karne ka tareeqa app ke andar maujood hai.
- **Account deletion:** Google aur Apple dono maangte hain ke user
  app ke andar se account delete kar sakay. Ye platform mein bana
  hai (patient dashboard aur doctor password page par Delete
  account), review ke waqt ye dikhana par sakta hai.
- Naye developer accounts par Google aksar pehle band testing
  (closed testing) maangta hai. Us waqt ki shartein Play Console
  mein check karein.

## iOS: App Store par dalna

- **Mac computer, Xcode aur Apple Developer account lazmi hain.**
  Apple Developer Program ki salana fees hoti hai, asal raqam Apple
  ki website par check karein.
- Mac par:
  ```bash
  cd frontend
  npm install
  npm run app:icons
  npm run cap:ios
  ```
  Is se Xcode mein project khul jayega.
- Xcode mein apni Apple ID/team select karein, Bundle Identifier
  asal app ID rakhein, signing automatic par rakhein.
- Asal iPhone par test karein, phir **Product > Archive** karke
  App Store Connect par upload karein.
- App Store Connect mein description, screenshots (iPhone sizes),
  privacy policy URL, support URL aur **App Privacy** form bharna
  hoga, jis mein wohi data batana hoga jo Data safety mein bataya.
- Review mein demo login dena par sakta hai (patient aur doctor ka
  test account), taake Apple ki team app check kar sakay. Doctor
  approval wala hissa samjhane ke liye review notes mein saaf
  likhein ke doctor admin approval ke baad nazar aata hai.

## Payment wali khaas hidayat (lazmi parhein)

Is platform mein doctor Rs. 1000/month **EasyPaisa/JazzCash** se deta
hai aur payment screenshot bhejta hai. Yahan store policy ka masla
aa sakta hai:

- **Apple** aam taur par app ke andar digital service ki payment par
  apna In-App Purchase system maangta hai. EasyPaisa/JazzCash wala
  tareeqa **App Store review mein ruk sakta hai**. Koi guarantee
  nahi hai ke ye tareeqa iOS app mein qabool ho jayega.
- Is liye iOS launch se pehle Apple ki maujooda policy lazmi check
  karein. Mumkin hal ye ho sakta hai ke **doctor registration aur
  payment sirf website par rakhi jaye** aur iOS app mein sirf patient
  hissa (doctor dhoondhna, profile, reviews) ho, doctor app mein
  sirf login karke dashboard dekh sakay. Doosra hal Apple In-App
  Purchase lagana hai, jis mein Apple apna hissa bhi kata hai.
- **Google Play** par bhi digital service ki payment ki policy hai,
  wahan bhi launch se pehle maujooda policy check karein. Mumkin hai
  wahan bhi doctor payment website par rakhna pare.
- Ye faisla store par pehli upload se pehle karna hoga, kyun ke
  review reject honay par waqt zaya hota hai.

## Store description ka khaka

Asal naam aur tafseel launch par apni marzi se likhein. Khaka:

**English (short):** Find approved doctors across Pakistan by
specialization and city. Search in English, Urdu or Roman Urdu —
try "Dil ka doctor in Peshawar" — and view ratings, fees, clinic
timings, then call or WhatsApp the doctor.

**English (full) mein ye points hon:** smart multilingual search,
specialization/city filters, doctor profiles with clinic timings
and media, patient reviews, English/Urdu RTL, doctors can register
and manage their profile (payment wala hissa policy ke mutabiq
likhein), medical disclaimer ke app ilaaj ka mashwara nahi deti.

**Urdu (mukhtasir):** پاکستان بھر میں تخصص اور شہر کے حساب سے منظور
شدہ ڈاکٹر تلاش کریں۔ انگریزی، اردو یا رومن اردو میں تلاش کریں،
ریٹنگ، فیس اور کلینک کے اوقات دیکھیں اور ڈاکٹر کو کال یا واٹس ایپ
کریں۔

**Screenshots** ke liye ye screens lein: home smart search ke sath,
"Dil ka doctor in Peshawar" ke results, doctor profile, Urdu mode
wali screen, doctor dashboard. Fake doctor ya fake rating wali
screenshot mat lagayein, asal approved doctors ke sath lein.

## App update ka flow

1. Website/code mein tabdeeli karein aur test karein.
2. Version number teeno jagah barhain (upar wali table).
3. `npm run cap:sync` chalain.
4. Android Studio se signed AAB aur Xcode se Archive bana kar
   stores par naya version upload karein.
5. Sirf backend (Laravel) ki tabdeeli ho to app update ki zaroorat
   nahi, woh server par lagte hi app mein nazar aayegi. Web tabdeeli
   app mein tabhi aayegi jab naya app version store se update ho.

## Launch checklist (mobile)

- [ ] Asal app naam, logo aur app ID tay aur teeno jagah set
- [ ] `VITE_API_BASE_URL` asal HTTPS API par, backend CORS mein app
      origins shamil
- [ ] `npm run app:icons` chala kar icon/splash banaye
- [ ] Asal Android phone aur iPhone par poora test (login, search,
      profile, call/WhatsApp, back button, Urdu, screenshot upload,
      account deletion)
- [ ] Keystore mehfooz jagah + backup, Git se bahir
- [ ] Privacy policy URL live, data safety / App Privacy form ka
      data tayyar
- [ ] Payment policy (Apple/Google) check aur faisla likha hua
- [ ] Store description, screenshots, demo login tayyar
- [ ] Website ke Get App banner ke link `.env` mein asal store
      links se badle (`VITE_GOOGLE_PLAY_URL`, `VITE_APP_STORE_URL`)
