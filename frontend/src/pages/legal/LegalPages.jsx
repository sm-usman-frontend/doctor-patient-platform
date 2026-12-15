import { useTranslation } from 'react-i18next'
import Seo from '../../components/Seo'

const CONTENT = {
  privacy: {
    path: '/privacy-policy',
    titleKey: 'privacyPolicy',
    en: [
      ['Information we collect', 'Patients provide a name, email, optional phone number and reviews. Doctors provide profile, clinic, availability, media and payment information needed to review and publish a listing. We also record searches and basic technical logs to improve search and protect the service.'],
      ['How information is used', 'We use information to operate accounts, review doctor applications, publish approved doctor profiles, process monthly listing subscriptions, send account and subscription emails, prevent abuse, and improve search. We do not sell personal information.'],
      ['Public doctor information', 'An approved doctor profile may publicly show the doctor name, specialization, city, clinic address, phone number for calls or WhatsApp, fee, timings, media, rating and patient reviews. Doctor email addresses and payment screenshots are not public.'],
      ['Payments', 'Doctor listing payments are made through EasyPaisa or JazzCash using the account details shown in the platform. A payment screenshot is stored privately and can be viewed only by the Super Admin for verification. Do not include unrelated sensitive information in a screenshot.'],
      ['Reviews', 'A patient review and display name may be shown publicly. Admins may hide abusive or unlawful reviews. Deleting a patient account deletes reviews written by that patient and recalculates affected doctor ratings.'],
      ['Account deletion', 'Patients and doctors can delete their own account from the dashboard after confirming their password. Login details, profile data and uploaded files are removed. For doctors, only an anonymized payment record may be retained for accounting and legal records.'],
      ['Security and retention', 'Passwords are stored hashed, payment screenshots are private, and access is limited by role. No online service can guarantee absolute security. Information is retained only as long as needed for the service, accounting, security and legal obligations.'],
      ['Your choices', 'You may update account information, change your password, edit or delete your own reviews, and delete your account. Contact the platform admin for privacy questions using the contact details provided by the platform operator.'],
    ],
    ur: [
      ['ہم کون سی معلومات لیتے ہیں', 'مریض نام، ای میل، اختیاری فون نمبر اور جائزے دیتے ہیں۔ ڈاکٹر پروفائل، کلینک، اوقات، میڈیا اور ادائیگی کی معلومات دیتے ہیں جو درخواست جانچنے اور فہرست شائع کرنے کے لیے ضروری ہیں۔ تلاش بہتر بنانے اور خدمت کی حفاظت کے لیے تلاش اور بنیادی تکنیکی ریکارڈ بھی رکھا جاتا ہے۔'],
      ['معلومات کا استعمال', 'معلومات اکاؤنٹ چلانے، ڈاکٹر درخواست جانچنے، منظور شدہ پروفائل شائع کرنے، ماہانہ فہرست سبسکرپشن، اکاؤنٹ اور سبسکرپشن ای میل، غلط استعمال روکنے اور تلاش بہتر بنانے کے لیے استعمال ہوتی ہیں۔ ہم ذاتی معلومات فروخت نہیں کرتے۔'],
      ['ڈاکٹر کی عوامی معلومات', 'منظور شدہ ڈاکٹر پروفائل میں نام، تخصص، شہر، کلینک کا پتہ، کال یا واٹس ایپ کے لیے فون، فیس، اوقات، میڈیا، ریٹنگ اور مریض جائزے عوامی ہو سکتے ہیں۔ ڈاکٹر کی ای میل اور ادائیگی اسکرین شاٹ عوامی نہیں ہوتے۔'],
      ['ادائیگی', 'ڈاکٹر فہرست کی ادائیگی پلیٹ فارم میں دکھائے گئے EasyPaisa یا JazzCash اکاؤنٹ سے ہوتی ہے۔ ادائیگی اسکرین شاٹ نجی رکھا جاتا ہے اور تصدیق کے لیے صرف سپر ایڈمن دیکھ سکتا ہے۔ اسکرین شاٹ میں غیر متعلق حساس معلومات شامل نہ کریں۔'],
      ['جائزے', 'مریض کا جائزہ اور ظاہر ہونے والا نام عوامی ہو سکتا ہے۔ ایڈمن بدسلوکی یا غیر قانونی جائزے چھپا سکتا ہے۔ مریض اکاؤنٹ حذف کرنے سے اس کے جائزے حذف اور متاثرہ ڈاکٹروں کی ریٹنگ دوبارہ حساب ہو جاتی ہے۔'],
      ['اکاؤنٹ حذف کرنا', 'مریض اور ڈاکٹر پاس ورڈ تصدیق کے بعد ڈیش بورڈ سے اپنا اکاؤنٹ حذف کر سکتے ہیں۔ لاگ اِن تفصیل، پروفائل اور اپ لوڈ فائلیں ہٹ جاتی ہیں۔ ڈاکٹروں کے لیے حساب کتاب اور قانونی ریکارڈ کی خاطر صرف گمنام ادائیگی ریکارڈ رہ سکتا ہے۔'],
      ['حفاظت اور مدت', 'پاس ورڈ ہیش صورت میں رکھے جاتے ہیں، ادائیگی اسکرین شاٹ نجی ہیں اور رسائی کردار کے مطابق محدود ہے۔ کوئی آن لائن خدمت مکمل حفاظت کی ضمانت نہیں دے سکتی۔ معلومات صرف خدمت، حساب کتاب، حفاظت اور قانونی ذمہ داری کے لیے ضروری مدت تک رکھی جاتی ہیں۔'],
      ['آپ کے اختیارات', 'آپ اکاؤنٹ معلومات بدل سکتے ہیں، پاس ورڈ تبدیل کر سکتے ہیں، اپنے جائزے بدل یا حذف کر سکتے ہیں اور اکاؤنٹ حذف کر سکتے ہیں۔ رازداری کے سوال کے لیے پلیٹ فارم منتظم سے رابطہ کریں۔'],
    ],
  },
  terms: {
    path: '/terms',
    titleKey: 'termsOfService',
    en: [
      ['The service', 'This platform helps patients find approved doctors and helps doctors publish a monthly listing. It does not provide medical care, diagnosis, treatment, appointments or emergency services unless a feature expressly says otherwise.'],
      ['Accounts', 'Provide accurate information and keep your password private. You are responsible for activity under your account. Admins may suspend accounts that provide false information, abuse the service or break these terms.'],
      ['Doctor listings and payment', 'A doctor listing costs the monthly fee shown in the platform, currently Rs. 1,000 per month unless changed by the admin. Payment is made by EasyPaisa or JazzCash and a screenshot is reviewed by the Super Admin. Approval is not guaranteed. After expiry there is a short grace period, then the listing may be hidden and dashboard locked until renewal is approved.'],
      ['Doctor responsibilities', 'Doctors must keep qualifications, PMDC details, clinic information, fee and timings accurate and lawful. A PMDC Verified badge means the admin marked the supplied PMDC detail as verified; patients should still confirm credentials before treatment.'],
      ['Patient responsibilities', 'Patients must use contact details lawfully and write honest, respectful reviews based on their own experience. Do not post another person’s private information, threats, abuse, spam or false claims.'],
      ['Reviews and moderation', 'One patient may keep one review per doctor and may edit or delete it. Admins may hide reviews that appear abusive, unlawful, irrelevant or fraudulent. Ratings are calculated only from visible reviews.'],
      ['Availability and liability', 'The service may change, pause or end features. Doctor information is supplied by doctors and may change. To the extent allowed by law, the platform is not responsible for medical decisions, treatment outcomes, clinic conduct or losses caused by reliance on listing information.'],
      ['Changes', 'These terms may be updated. Continued use after an update means the updated terms apply.'],
    ],
    ur: [
      ['خدمت', 'یہ پلیٹ فارم مریضوں کو منظور شدہ ڈاکٹر تلاش کرنے اور ڈاکٹروں کو ماہانہ فہرست شائع کرنے میں مدد دیتا ہے۔ جب تک کوئی خصوصیت واضح طور پر نہ کہے، یہ طبی نگہداشت، تشخیص، علاج، ملاقات یا ہنگامی خدمت فراہم نہیں کرتا۔'],
      ['اکاؤنٹ', 'درست معلومات دیں اور پاس ورڈ نجی رکھیں۔ اپنے اکاؤنٹ کی سرگرمی کے ذمہ دار آپ ہیں۔ غلط معلومات، غلط استعمال یا شرائط توڑنے پر ایڈمن اکاؤنٹ معطل کر سکتا ہے۔'],
      ['ڈاکٹر فہرست اور ادائیگی', 'ڈاکٹر فہرست کی ماہانہ فیس پلیٹ فارم میں دکھائی جاتی ہے، اس وقت Rs. 1,000 ماہانہ ہے جب تک ایڈمن تبدیل نہ کرے۔ ادائیگی EasyPaisa یا JazzCash سے ہوتی ہے اور اسکرین شاٹ سپر ایڈمن جانچتا ہے۔ منظوری کی ضمانت نہیں۔ میعاد ختم ہونے کے بعد مختصر مہلت ملتی ہے، پھر تجدید منظور ہونے تک فہرست چھپ اور ڈیش بورڈ بند ہو سکتا ہے۔'],
      ['ڈاکٹر کی ذمہ داری', 'ڈاکٹر قابلیت، PMDC تفصیل، کلینک معلومات، فیس اور اوقات درست اور قانونی رکھیں۔ PMDC Verified نشان کا مطلب ہے ایڈمن نے فراہم کردہ PMDC تفصیل تصدیق شدہ نشان زد کی ہے؛ مریض علاج سے پہلے پھر بھی اسناد کی تصدیق کریں۔'],
      ['مریض کی ذمہ داری', 'مریض رابطہ معلومات قانونی طور پر استعمال کریں اور اپنے تجربے پر مبنی ایماندارانہ، احترام والا جائزہ لکھیں۔ کسی کی نجی معلومات، دھمکی، بدسلوکی، اسپام یا جھوٹا دعویٰ شائع نہ کریں۔'],
      ['جائزے اور نگرانی', 'ایک مریض ایک ڈاکٹر کے لیے ایک جائزہ رکھ سکتا ہے اور اسے بدل یا حذف کر سکتا ہے۔ ایڈمن بدسلوکی، غیر قانونی، غیر متعلق یا دھوکے والے جائزے چھپا سکتا ہے۔ ریٹنگ صرف نظر آنے والے جائزوں سے بنتی ہے۔'],
      ['دستیابی اور ذمہ داری', 'خدمت کی خصوصیات بدل، رک یا ختم ہو سکتی ہیں۔ ڈاکٹر معلومات ڈاکٹر فراہم کرتے ہیں اور بدل سکتی ہیں۔ قانون کی اجازت کی حد تک پلیٹ فارم طبی فیصلوں، علاج کے نتائج، کلینک رویے یا فہرست معلومات پر بھروسے سے ہونے والے نقصان کا ذمہ دار نہیں۔'],
      ['تبدیلیاں', 'یہ شرائط تازہ ہو سکتی ہیں۔ تازہ کاری کے بعد استعمال جاری رکھنے کا مطلب ہے نئی شرائط لاگو ہوں گی۔'],
    ],
  },
  disclaimer: {
    path: '/medical-disclaimer',
    titleKey: 'medicalDisclaimerTitle',
    en: [
      ['Not medical advice', 'Content on this platform is for finding doctors and general information only. It is not medical advice, diagnosis or treatment and does not replace a qualified healthcare professional.'],
      ['Emergencies', 'In an emergency, call your local emergency number or go to the nearest hospital immediately. Do not wait for a reply through this platform.'],
      ['Doctor information', 'Qualifications, PMDC details, fees, clinic addresses and timings are supplied by doctors and may change. Confirm important details directly with the doctor or clinic before travelling or starting treatment.'],
      ['Reviews and ratings', 'Reviews reflect individual patient experiences and opinions. They are not a guarantee of quality, safety or treatment outcome.'],
    ],
    ur: [
      ['طبی مشورہ نہیں', 'اس پلیٹ فارم کا مواد صرف ڈاکٹر تلاش کرنے اور عمومی معلومات کے لیے ہے۔ یہ طبی مشورہ، تشخیص یا علاج نہیں اور مستند طبی ماہر کا متبادل نہیں۔'],
      ['ہنگامی صورت', 'ہنگامی صورت میں مقامی ایمرجنسی نمبر پر کال کریں یا فوراً قریبی ہسپتال جائیں۔ اس پلیٹ فارم سے جواب کا انتظار نہ کریں۔'],
      ['ڈاکٹر معلومات', 'قابلیت، PMDC تفصیل، فیس، کلینک پتہ اور اوقات ڈاکٹر فراہم کرتے ہیں اور بدل سکتے ہیں۔ سفر یا علاج شروع کرنے سے پہلے اہم تفصیل ڈاکٹر یا کلینک سے براہ راست تصدیق کریں۔'],
      ['جائزے اور ریٹنگ', 'جائزے انفرادی مریض تجربات اور آراء ہیں۔ یہ معیار، حفاظت یا علاج کے نتیجے کی ضمانت نہیں۔'],
    ],
  },
}

function LegalPage({ page }) {
  const { t, i18n } = useTranslation()
  const ur = i18n.language === 'ur'
  const sections = ur ? page.ur : page.en
  return (
    <main className="container public-page">
      <Seo
        title={t(page.titleKey)}
        description={sections[0][1]}
        path={page.path}
      />
      <h1>{t(page.titleKey)}</h1>
      <p className="text-muted">{t('legalLastUpdated')}</p>
      <div className="admin-card">
        {sections.map(([heading, text]) => (
          <section key={heading} className="mb-4">
            <h2 className="admin-title">{heading}</h2>
            <p className="mb-0">{text}</p>
          </section>
        ))}
      </div>
    </main>
  )
}

export function PrivacyPolicyPage() { return <LegalPage page={CONTENT.privacy} /> }
export function TermsPage() { return <LegalPage page={CONTENT.terms} /> }
export function MedicalDisclaimerPage() { return <LegalPage page={CONTENT.disclaimer} /> }
