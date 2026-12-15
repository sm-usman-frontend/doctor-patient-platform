# Subscription, Renewal aur Account Lock System

User requirement date: 2026-12-15

## Asal rule
- Har approved doctor ki joining date aur ending date hogi.
- Joining date woh din hoga jis din Super Admin pehli payment approve karega.
- Ending date joining date se 30 din baad hogi.
- Doctor ko apni profile mein joining date, ending date aur bache hue din nazar aayenge.

## Expiry se pehle
- Ending date se 3 din pehle doctor ki app/web profile ke top par reminder banner aayega.
- Super Admin panel mein "Expiring Soon" list mein woh doctor nazar aayega.

## 30 din pure honay par
- Super Admin ko notification aayegi: doctor ka naam, phone, specialization, city, joining date, ending date.
- Super Admin ek click se doctor ko ready message bhej sakega. Message doctor ki app/web ke top par banner ki surat mein show hoga.
- Default message: "Kya aap apni subscription jari rakhna chahte hain? Agar subscription renew na ki gayi to aap ka account lock kar diya jayega aur aap ki profile patients ko nazar nahi aayegi."
- Yehi message English aur Urdu dono mein hoga, doctor ki selected language ke mutabiq.

## Resubscription
- Doctor ki profile mein "Resubscription" button hoga.
- Button par click karne se wohi EasyPaisa aur JazzCash account show honge jo Super Admin ne settings mein rakhe honge. Account number ya title code mein hardcode nahi hoga.
- Neeche payment screenshot upload karne ka button hoga.
- Screenshot submit honay par Super Admin ke paas "Pending Renewal" mein jayega. Screenshot private hoga, sirf Super Admin dekh sakega.
- Super Admin approve kare to nayi joining/starting date aur ending date khud set ho jayegi:
  - Agar purani subscription khatam honay se pehle approve ho, to naye 30 din purani ending date se aage judenge, doctor ke bache hue din zaya nahi honge.
  - Agar subscription khatam honay ke baad approve ho, to naye 30 din approval wale din se shuru honge.
- Approve honay par account unlock ho jayega aur doctor ki profile patients ko dobara nazar aane lagegi.
- Super Admin reject kare to doctor ko reason ke sath message jayega aur woh dobara screenshot bhej sakega.

## Subscription renew na karne par lock
- User ka faisla 2026-12-15: expiry ke baad doctor ko 3 din ki mohlat milegi, phir account lock hoga.
- In 3 din mein doctor ki profile patients ko nazar aati rahegi, lekin app/web ke top par bara warning banner hoga ke itne din reh gaye hain, renew na kiya to account lock ho jayega.
- Mohlat ke 3 din bhi guzar jayein aur renewal approve na ho, to doctor ki profile patients ko nazar nahi aayegi.
- Us ke baad doctor ka normal dashboard/profile access lock ho jayega.
- Login karne par sirf lock screen show hogi, taake woh resubscription kar sakay. Warna pura login band karne se woh screenshot bhi nahi bhej sakega.
- Lock screen par message hoga: "Aap ki subscription khatam ho gayi hai. Account dobara chalane ke liye subscription renew karein ya Admin se rabta karein."
- Lock screen par Admin ka number show hoga: 03205584403
- Number par Call aur WhatsApp button hoga.
- Lock screen par Resubscription button bhi hoga, jis se EasyPaisa/JazzCash account aur screenshot upload wala page khulega.

## Database changes
- doctors: subscription_started_at, subscription_ends_at, grace_ends_at (ending date + 3 din), subscription_status (active, expiring_soon, grace_period, expired, locked, pending_renewal)
- registration_payments: type (first_registration, renewal), period_start, period_end
- admin_notifications: doctor_id, type, title, message, is_read, created_at
- doctor_messages: doctor_id, sent_by_admin_id, message_en, message_ur, is_read, created_at
- settings: admin_contact_phone = 03205584403, subscription_days = 30, grace_days = 3, subscription_fee = 1000

## Scheduler
- Rozana Laravel Scheduler check karega:
  - Jin doctors ke 3 din reh gaye, unhein reminder aur admin list mein add kare.
  - Jin ki ending date guzar gayi, un ka status grace_period kare aur Super Admin ko notification bheje.
  - Jin ki 3 din ki mohlat bhi guzar gayi, un ka status locked kare, listing hide kare aur Super Admin ko lock ki notification bheje.
- Ek doctor ke liye ek hi expiry notification bane gi, roz roz duplicate notification nahi bane gi.

## Acceptance test
- Doctor approve ho to joining date aaj ki aur ending date 30 din baad ki set ho.
- 3 din pehle reminder banner aaye.
- Ending date par Super Admin ko notification aaye.
- Admin message bheje to doctor ki app/web ke top par show ho.
- Resubscription par EasyPaisa/JazzCash account aur screenshot button show ho.
- Screenshot admin ke paas jaye, approve par nayi dates khud set hon aur account unlock ho.
- Expiry ke baad 3 din mohlat mile, warning banner aaye, phir bhi renew na kare to listing hide ho, dashboard lock ho, lock screen par 03205584403 show ho.
