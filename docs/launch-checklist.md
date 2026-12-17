# Doctor-Patient Platform — Launch Checklist

Ye checklist us din ke liye hai jab platform asal domain par live karna ho.
Tamam 10 phases ka code tayyar hai. Neeche har step ke sath likha hai ke
ye kaam kis ka hai: **hacker** (faisla ya account), **Muse** (code/config),
ya **server** (hosting par lagana).

Har step mukammal honay par `[ ]` ko `[x]` kar dein.

## 1. Pehle ye faislay hacker karega

- [ ] Platform ka asal naam tay karein (abhi placeholder "Doctor-Patient Platform" hai)
- [ ] Logo tayyar karein ya Muse se banwayein (abhi placeholder SVG hai)
- [ ] Domain khareedein, masalan `example.pk` — naam ke sath milta julta ho
- [ ] Hosting/VPS lein jo ye de sakay: PHP 8.2+, MySQL 8, HTTPS (SSL),
      cron, queue worker, ffmpeg/ffprobe, PHP GD + EXIF extension
- [ ] EasyPaisa account number aur account title tayyar rakhein
- [ ] JazzCash account number aur account title tayyar rakhein
- [ ] Super Admin ka naam, email aur mazboot password tay karein
      (password chat mein kabhi mat bhejein, sirf server ki `.env` mein jayega)
- [ ] Email bhejne ke liye SMTP account lein (masalan domain wali email
      ya koi mail service), taake approval/rejection emails asal mein jayein
- [ ] Privacy Policy, Terms aur Medical Disclaimer Pakistan ke wakeel se
      check karwayein (ye qanooni mashwara nahi hai)

## 2. Naam aur branding code mein lagana (Muse)

- [ ] Asal naam website, emails, SEO title aur app mein lagayein
- [ ] Asal logo `logo.svg` ki jagah rakhein, favicon update karein
- [ ] App ID placeholder `com.example.doctorpatient` se badal kar asal
      rakhein — **ek dafa store par chala gaya to app ID badli nahi ja sakti**
- [ ] App icon dobara banayein: `npm run app:icons`

## 3. Server tayyari (server + Muse)

- [ ] Domain hosting ki taraf point karein, HTTPS/SSL on karein,
      HTTP se HTTPS redirect lagayein
- [ ] MySQL 8 database banayein, `utf8mb4` charset ke sath
- [ ] Backend `.env` asal values se bharein:
      `APP_ENV=production`, `APP_DEBUG=false`, mazboot `APP_KEY`,
      `APP_URL`, `FRONTEND_URL`, `CORS_ALLOWED_ORIGINS` asal domain par
- [ ] Frontend `.env` mein `VITE_API_BASE_URL` asal HTTPS API par rakhein
      (app mein localhost nahi chalta)
- [ ] `php artisan migrate --seed` asal MySQL 8 par chalain aur poora
      test asal database par karein (abhi tests SQLite par hue hain)
- [ ] Super Admin `.env` ke `ADMIN_NAME/EMAIL/PASSWORD` se banayein,
      phir password `.env` se hata dein ya mehfooz jagah rakhein
- [ ] Server par ffmpeg/ffprobe check karein, zaroorat ho to
      `FFPROBE_PATH` set karein (clinic video ki 15 second check is se hoti hai)
- [ ] Upload limits check karein: profile 2 MB, clinic image 5 MB,
      video 10 MB, screenshot 5 MB server par allow hon
- [ ] Private storage web se direct access na ho, sirf admin route se
      payment screenshot khule, ye test karein
- [ ] `.env` file Git mein kabhi na jaye, file permissions sakht rakhein

## 4. Email aur rozana walay kaam (server)

- [ ] Localhost par asal Gmail email test karne ke liye project folder
      mein `setup-email.bat` chalain. Ye Gmail address aur Gmail
      **App Password** pooch kar `backend/.env` mein Gmail SMTP
      (`smtp.gmail.com`, port 587, TLS) lagata hai aur test email bhej
      kar verify karta hai. **Gmail ka aam password mat lagain.**
      App Password ke steps: Google Account (`myaccount.google.com`)
      -> Security -> 2-Step Verification ON -> App passwords ->
      naya app password banayein -> 16 harf ka password
      `setup-email.bat` mein likhein. App Password sirf apne computer
      ki `.env` mein rahe, chat/code/GitHub par kabhi na jaye
- [ ] Email setting check karne ke liye `check-email.bat` chalain: ye
      mailer, host, bhejne wali email aur password set hai ya nahi
      (password khud kabhi nahi dikhata) dikhata hai aur pooch kar
      test email bhejta hai. Setting `log` par ho to email Gmail par
      nahi jayegi, pehle `setup-email.bat` chalain
- [ ] **Professional delivery (Inbox ke liye lazmi):** localhost se
      Gmail SMTP par Inbox ki guarantee koi nahi de sakta, Gmail
      App Password sirf local test ke liye hai. Live website par:
      apna domain lein, bhejne wali email `noreply@aapkadomain` rakhein,
      Resend/Brevo/Mailgun jaisi email service ki SMTP setting
      production `.env` mein lagain, aur domain par us service ke
      diye gaye **SPF**, **DKIM** aur **DMARC** DNS records lazmi
      lagain. Is tasdeeq ke baghair email Spam/Junk mein ja sakti hai
- [ ] Production par asal SMTP `.env` mein lagayein (domain wali email
      ya mail service behtar hai; Gmail App Password sirf local test
      ke liye rakhein)
- [ ] Queue worker hamesha chale: `php artisan queue:work`
      (supervisor ya hosting ke tareeqay se, band ho to khud dobara chale)
- [ ] Scheduler cron har minute chale:
      `* * * * * cd /path/backend && php artisan schedule:run >> /dev/null 2>&1`
      Is ke baghair expiry reminder, grace aur account lock nahi chalenge
- [ ] Ye emails asal inbox mein test karein: registration confirmation,
      approval, rejection, request-info, renewal reminder, password reset
- [ ] Email spam folder mein to nahi ja rahi, ye bhi check karein

## 5. Admin panel ki pehli setting (hacker)

- [ ] Super Admin login karke Settings mein EasyPaisa number/title dalain
- [ ] JazzCash number/title dalain
- [ ] Subscription fee Rs. 1000, din 30, grace din 3 check karein
- [ ] Admin contact phone check karein (lock screen par yehi dikhta hai)
- [ ] Ek test doctor register karke poora chakkar test karein:
      registration, screenshot, admin approve, joining/ending date,
      patient listing mein nazar aana, review, resubscription
- [ ] Test doctor aur test data launch se pehle saaf karein

## 6. SEO launch steps (Muse + server)

- [ ] Public pages ke liye prerender ya SSR lagayein, warna WhatsApp/
      Facebook share par doctor ka naam/tasveer har dafa sahi nahi aayega
- [ ] Domain ke `/sitemap.xml` aur `/robots.txt` Laravel backend par
      proxy karein
- [ ] Google Search Console mein domain add karke sitemap submit karein
- [ ] Ek doctor profile Google par index honay ki darkhwast de kar check karein
- [ ] CSP reports kuch din dekhein, saaf hon to `CSP_REPORT_ONLY=false`
      karke asal CSP on karein

## 7. Backup aur hifazat (server)

- [ ] Database backup rozana automatic ho, backup alag jagah rakhein
- [ ] Uploaded files (public aur private) ka backup bhi shamil ho
- [ ] Ek dafa backup restore karke test karein, sirf backup banana kafi nahi
- [ ] Server log dekhne ka tareeqa tay karein, ghalti ho to pata chale
- [ ] Admin password mazboot rakhein, kisi ke sath share na karein

## 8. Mobile app launch (baad mein, website ke baad)

- [ ] Google Play developer account banayein
- [ ] Android Studio mein project khol kar signed AAB banayein,
      keystore file aur password mehfooz backup mein rakhein —
      keystore kho gaya to app update nahi ho sakegi
- [ ] iOS ke liye Mac, Xcode aur Apple Developer account chahiye hoga
- [ ] Apple payment policy pehle check karein: EasyPaisa/JazzCash wala
      tareeqa App Store review mein ruk sakta hai, mumkin hai doctor
      payment sirf website par rakhna pare
- [ ] Store screenshots, English/Urdu description, privacy policy URL
      aur account deletion ka saboot tayyar karein
      (tafseel `docs/mobile-app-store-guide.md` mein hai)
- [ ] App live honay par website ke Get App banner mein asal store
      link `.env` se dalain

## 9. Launch walay din

- [ ] Tamam test dobara chalain: `php artisan test`, `npm run build`
- [ ] Website mobile aur computer dono par khol kar check karein,
      English aur Urdu dono mein
- [ ] Smart search test karein: "Dil ka doctor in Peshawar",
      "Bachon ka doctor", Urdu wali search
- [ ] Pehle asal doctors ko register karwayein, screenshot check karke
      approve karein, PMDC Verified badge sirf tasdeeq ke baad on karein
- [ ] Search Logs page rozana dekhein, jin searches ka result na mile
      un ke lafz alias mein add karein
- [ ] Phase A test karein: ek doctor clinic location ke sath register
      karke approve karein, Near Me se faasla check karein, patient
      appointment bhej kar doctor se accept karwayein, phir verified
      review dein, live availability on/off karke badge dekhein
- [ ] Admin Settings mein WhatsApp support number aur support hours
      check karein, refund policy page (`/refund-policy`) parh kar
      tasdeeq karein

## 10. Launch ke baad har haftay

- [ ] Pending doctors aur renewal payments check karein
- [ ] Expiring soon aur grace period walay doctors ko banner message bhejein
- [ ] Reviews dekhein, ghalat review chupayein
- [ ] Appointments dekhein (Admin > Appointments), pending requests
      par doctor ko yaad dilayein
- [ ] Backup ban raha hai ya nahi, ye check karein
- [ ] Search Console mein indexing aur ghaltiyan dekhein
