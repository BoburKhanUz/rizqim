# Mijoz ilovasini chiqarish (Android, Google Play)

Kim uchun: loyiha egasi va relizni chiqaradigan odam. Ilova kodi: [customer/mobile/README.md](../customer/mobile/README.md).
Serverda yoqish va o'chirish: [OPERATIONS.md](OPERATIONS.md), 48-bo'lim. Google talablari 27.12.2026 da rasmiy sahifalardan
o'qilgan (havolalar joyida; do'kon sahifasi va hisob qismi 29.12.2026 da); Play Console'ga kirib tekshirilmagan. Har relizdan oldin havolani qayta oching: qoidalar o'zgarib turadi.

**Hech narsa o'zi do'konga chiqmaydi.** GitHub faqat imzolangan fayl yig'adi, uni Play Console'ga odam yuklaydi.

## 1. Egasi tayyorlaydigan narsalar

| # | Nima | Izoh |
|---|---|---|
| 1 | Google Play hisobi: egasining **bor** hisobi | 2-bo'lim. Avval hisob turi va ochilgan sanasini qarang: 14 kunlik yopiq sinov kerakmi, shunga bog'liq |
| 2 | Imzo kaliti va uning nusxasini saqlaydigan ikki odam | 3-bo'lim |
| 3 | Firebase loyihasi | 4-bo'lim. Busiz bildirishnoma yo'q va reliz yig'ilmaydi |
| 4 | Maxfiylik siyosati: `https://rizqim.uz/maxfiylik` | Matnda hozir mobil ilova va push tokeni **aytilmagan**. Yurist tasdiqlagan qo'shimcha kerak |
| 5 | Hisobni o'chirish sahifasi: `https://rizqim.uz/hisobni-ochirish` | Aloqa manzillari hozir `[egasi kiritadi]`, yuqorida "Loyiha" yozuvi bor. Aloqa: `infra/landing/site/site.config.js` |
| 6 | `links.rizqim.uz` DNS yozuvi | To'lovdan ilovaga qaytish uchun, 5-bo'limning 6-qadami |
| 7 | Click, Payme, Paylov kabinetlari | Qaytish manzillari ro'yxati bo'lsa, `links.rizqim.uz` qo'shiladi (o'z hisobi bilan ishlaydigan do'konlarda ham) |
| 8 | Tekshiruvchilar uchun raqam | Jamoaniki bo'lgan, RIZQIM'da hech qayerda ishlatilmagan raqam va 6 xonali kod, 7-bo'lim |
| 9 | Do'kon sahifasi | Matn va rasmlar tayyor: 8-bo'lim. O'qib, tasdiqlang |
| 10 | Kamida uchta telefon | Eng arzon, o'rtacha, Samsung yoki Xiaomi: [CUSTOMER_DEVICE_TEST.md](CUSTOMER_DEVICE_TEST.md) |
| 11 | Xarita manbai | Ochiq OpenStreetMap ko'p odamga mo'ljallanmagan. Ommaviy chiqishdan oldin qaror kerak ([PHASE9_PLAN.md](PHASE9_PLAN.md), Q5) |

## 2. Google Play hisobi

Qaror (29.12.2026): ilova egasining **bor** Play hisobidan chiqadi, kerak bo'lsa keyin kompaniyaga o'tkaziladi. Hamkor va kuryer ilovalari ham shunday,
qoidalar bitta joyda: [PLAY_CONSOLE.md](PLAY_CONSOLE.md), 7-bo'lim (shaxsiy hisob, 12 sinovchi va 14 kun) va 8-bo'lim (kompaniyaga o'tkazish).

Mijoz ilovasi uchun qo'shimchasi:

- Hisob shaxsiy va 13.11.2023 dan keyin ochilgan bo'lsa, 14 kunlik yopiq sinov **shu ilova uchun ham alohida** o'tadi. Sinovchilar bu yerda
  haqiqiy mijoz bo'lib, haqiqiy hisob, buyurtma va pul bilan ishlaydi (OPERATIONS 48).
- Do'kon sahifasida shaxsiy hisob egasining yuridik ismi, mamlakati va e-pochtasi hammaga ko'rinadi. Ilova uchun alohida e-pochta oching.
- O'tkazilganda paket nomi, imzo kalitlari va foydalanuvchilar qoladi: `ANDROID_CERT_SHA256` o'zgarmaydi. Yuklash kalitini yo'qotmang.

## 3. Imzo kaliti

Ikki kalit bor ([Play App Signing](https://support.google.com/googleplay/android-developer/answer/9842756)):

- **Yuklash kaliti**: bizda. Play'ga yuklanadigan fayl shu bilan imzolanadi.
- **Ilova kaliti**: Google'da. Play telefonlarga shu bilan imzolangan ilovani beradi.

Yuklash kaliti POS ilovalarining kalitidan **alohida**. O'z kompyuteringizda bir marta yarating (RSA, kamida 2048):

```bash
keytool -genkeypair -v -keystore rizqim-customer-upload.keystore -alias upload -keyalg RSA -keysize 4096 -validity 10000
```

- Ikki nusxa, ikki joyda, ikki odamda; parol fayldan alohida, parol menejerida. Kimda ekanini yozib qo'ying.
- Kalit va parol gitga, chatga, e-pochtaga **hech qachon** tushmaydi. Yagona boshqa joyi: GitHub repository secrets.
- Yuklash kaliti yo'qolsa: Play Console'da "Request upload key reset". Lekin Play'dan tashqarida berilgan APK'lar endi yangilanmaydi.

## 4. GitHub'ga kiritiladigan qiymatlar

Settings → Secrets and variables → Actions → **Secrets**:

| Nomi | Qayerdan |
|---|---|
| `CUSTOMER_ANDROID_KEYSTORE_BASE64` | `base64 -w0 rizqim-customer-upload.keystore` |
| `CUSTOMER_ANDROID_KEYSTORE_PASSWORD`, `CUSTOMER_ANDROID_KEY_PASSWORD` | Parol (yuqoridagi buyruqda ikkalasi bir xil) |
| `CUSTOMER_ANDROID_KEY_ALIAS` | `upload` |
| `CUSTOMER_FIREBASE_APP_ID` | `google-services.json`: `client[0].client_info.mobilesdk_app_id` |
| `CUSTOMER_FIREBASE_API_KEY` | `client[0].api_key[0].current_key` |
| `CUSTOMER_FIREBASE_SENDER_ID` | `project_info.project_number` |
| `CUSTOMER_FIREBASE_PROJECT_ID` | `project_info.project_id` |

Firebase: [PUSH.md](PUSH.md), 2-bo'lim; loyihaga paket nomi `uz.rizqim.app` bo'lgan Android ilova qo'shiladi va uning `google-services.json` fayli
yuklab olinadi. Faylning o'zi repozitoriyga qo'yilmaydi. Server kaliti (`FIREBASE_CREDENTIALS_JSON`) boshqa narsa, lekin **o'sha loyihadan**.

**Variables**: `PROD_VITE_BOT_USERNAME`, `PROD_VITE_SITE_URL`, `PROD_VITE_MAP_TILE_URL`, `PROD_VITE_MAP_ATTRIBUTION` Mini App bilan umumiy.
Rasmlar API hostida emas, S3 yoki CDN'da bo'lsa, `CUSTOMER_APP_IMAGE_ORIGINS` = o'sha `https://` manzil (yig'ishda `VITE_IMAGE_ORIGINS`); aks holda ilovada
rasm chiqmaydi. `VITE_REVERB_*` **kerak emas**: ilova jonli kanal manzilini serverdan oladi. Qo'lda yig'ib `VITE_REVERB_APP_KEY` bersangiz, `VITE_REVERB_HOST` ham
shart: ilovada bo'sh host telefonning o'zi degani, shuning uchun yig'ish to'xtaydi.

## 5. Tartib

1. 1-bo'limdagi 1–5 tayyor, 4-bo'limdagi qiymatlar kiritilgan.
2. Server: OPERATIONS 48.1 (avval `stg`, keyin production), oxirida `php artisan app:check-production`: ilova yoqilgan-u, manzillardan biri yozilmagan bo'lsa aytadi.
3. `customer/mobile/android/version.properties`: har yangi fayl uchun `versionCode` oshadi, `versionName` odam o'qiydigan raqam. Birinchi reliz: `1`, `1.0.0`.
4. GitHub → Actions → **Release customer app** → Run workflow, branch: `main` (boshqasidan yig'ilmaydi). Server manzili faylda qotib qoladi, shuning uchun
   faqat `customer/mobile/servers.txt` dagi manzillar qabul qilinadi; Play'ga faqat production manzilli fayl yuklanadi (server nomi arxiv va fayl nomida turadi).
   Natija: `rizqim-customer-<versiya>-<server>` arxivi, 14 kun turadi. Ichida `.aab` (Play uchun), `.apk` (qo'lda o'rnatish uchun), `.sha256` fayllari va yuklash
   kalitining barmoq izi. Qiymat yetishmasa ish darhol to'xtaydi va nomini aytadi.
   Tekshirish: `sha256sum -c *.sha256`.
5. Play Console: ilova yarating, **Test and release → Testing → Internal testing** da `.aab` ni yuklang, Play App Signing shartini qabul qiling. Paket nomi
   `uz.rizqim.app` shundan keyin [o'zgarmaydi](https://support.google.com/googleplay/android-developer/answer/9859152). **Hali hech kim o'rnatmasin.**
6. Barmoq izlari: Play Console'ning App signing sahifasidagi ilova kaliti SHA-256 (yangi ilovada bir nechta bo'lishi mumkin, hammasi) va yuklash kalitiniki
   vergul bilan `ANDROID_CERT_SHA256` ga, keyin `links` xizmati yoqiladi (ildiz `.env.example` dagi `links` izohi). Telefon havolani o'rnatish paytida tekshiradi, shuning uchun bu qadam o'rnatishdan **oldin**.
7. Ichki sinov: Testers bo'limiga e-pochta ro'yxati (100 kishigacha), havolani yuboring. Telefonda sinang: [CUSTOMER_DEVICE_TEST.md](CUSTOMER_DEVICE_TEST.md).
   Ichki sinov ilova sozlamalari to'liq bo'lmasa ham boshlanadi va Data safety shakli unga [shart emas](https://support.google.com/googleplay/android-developer/answer/9845334).
8. Reliz commitiga teg: `customer-app-v1.0.0`. Tayyor buyruq ish natijasi sahifasida (Summary) turadi. Keyingi reliz `versionCode` ni shu teg bilan
   solishtiradi: teg qo'yilgach o'sha raqam bilan qayta yig'ib bo'lmaydi, teg qo'yilmasa xato ham sezilmaydi.
9. Play Console: do'kon sahifasi (8-bo'lim), App content (6 va 7-bo'limdagi javoblar).
10. Yopiq sinov (o'nlab haqiqiy mijoz; muddati 2-bo'limda), keyin production, avval foydalanuvchilarning kichik ulushiga.
11. `CUSTOMER_APP_STORE_URL` va `CUSTOMER_APP_LATEST_VERSION` ni serverda yangilang.

Imzolar almashmaydi: debug kalitli, `.apk` fayldan va Play'dan o'rnatilgan ilovalar uch xil imzoli. Biridan ikkinchisiga o'tishda eskisi o'chiriladi.

`.apk` ni Play'dan tashqarida ko'p odamga tarqatmoqchi bo'lsangiz: Google 2026-yil 30-sentabrdan to'rt mamlakatda, 2027-yildan dunyo bo'ylab
[ishlab chiquvchi tasdig'ini](https://developer.android.com/developer-verification) talab qiladi. Play'dagi ilovalarning ko'pi o'zi ro'yxatga olinadi.

## 6. Data safety javoblari

[Shakl](https://support.google.com/googleplay/android-developer/answer/10787469) yopiq, ochiq sinov va production uchun shart. Quyidagisi koddan
olingan (29.12.2026 da ilova serverga yuboradigan har so'rov qayta ko'rilgan). Siyosat matni bilan bir xil bo'lishi kerak, oxirgi so'z yuristda.

Umumiy: ma'lumot yig'iladimi — **Yes**; uzatishda shifrlanadimi — **Yes** (faqat HTTPS); hisob ochish usuli — **telefon raqami va SMS kod** (konsolda: *Username and
other authentication*); o'chirishni so'rasa bo'ladimi — **Yes**, `https://rizqim.uz/hisobni-ochirish`.

| Google turi | Nima | Majburiymi | Maqsad |
|---|---|---|---|
| Name | Ism | yo'q (kirishda o'tkazib yuborsa bo'ladi) | App functionality, Account management |
| Phone number | `+998…` | ha | App functionality, Account management, Fraud prevention and security |
| Address | Yetkazish manzili, xonadon, podyezd; manzil qidiruvida yozilgan matn | yo'q (olib ketishda kerak emas) | App functionality |
| Precise location | Xaritada tanlangan nuqta; telefon joylashuvi, faqat tugma bosilganda, fonda yo'q | yo'q | App functionality |
| Approximate location | «Bu yerda do'kon ochilsa xabar bering» so'rovi: nuqta taxminan 100 metrgacha yaxlitlanadi | yo'q | App functionality |
| Purchase history | Buyurtmalar | ha | App functionality |
| Other user-generated content | Sharh va baho, shikoyat, buyurtma va kuryer uchun izoh | yo'q | App functionality |
| User IDs | Hisob raqami | ha | App functionality, Account management |
| Device or other IDs | O'rnatish identifikatori (telefon modeli va ilova versiyasi bilan); push tokeni faqat bildirishnomaga ruxsat berilsa | ha | App functionality, Fraud prevention and security |

**Yig'ilmaydi**: karta ma'lumoti (to'lov tizimining o'z sahifasida yoziladi), e-pochta, kontaktlar, SMS, rasm va fayllar, foydalanish statistikasi, nosozlik
hisobotlari, reklama identifikatori. Taom va do'kon qidiruvi telefonning o'zida ishlaydi, matni yuborilmaydi.

- Statistika (`VITE_ANALYTICS_ENABLED`) va Sentry (`VITE_SENTRY_DSN`) relizda o'chiq, `scripts/release.sh` ular bilan yig'maydi. Yoqishdan oldin shakl va siyosat o'zgaradi.
- "Sharing": do'kon, kuryer va to'lov tizimiga buyurtma uchun beriladigan ma'lumot foydalanuvchi boshlagan amal yoki xizmat ko'rsatuvchi istisnosiga kirishini **yurist tasdiqlasin**.
- Manzil qidiruvi: matn va nuqtani serverimiz geokodlash xizmatiga o'z nomidan so'raydi, u kim so'raganini bilmaydi.
- Xarita rasmlari telefondan to'g'ridan-to'g'ri xarita serveriga so'raladi: u IP manzilni va ko'rilayotgan joyni biladi. Q5 qarori bilan birga ko'riladi.
- Reklama xabarlari push bilan yuborilsa, maqsadlarga "Developer communications" qo'shiladi.

## 7. App content va tekshiruv

[Ro'yxat](https://support.google.com/googleplay/android-developer/answer/9859455). News, Government, Health, Financial features va Target API savollari hamkor ilovasi bilan
bir xil: [PLAY_CONSOLE.md](PLAY_CONSOLE.md), 2-bo'lim. Mijoz ilovasiniki:

| Bo'lim | Javob |
|---|---|
| Privacy policy | `https://rizqim.uz/maxfiylik` (ilova ichida ham bor: kirish ekrani va Profil) |
| Ads, Advertising ID | No, No (manifestda ruxsat yo'q, `check-manifest.sh` tekshiradi) |
| Account deletion | Ilova ichida Profil → «Hisobni o'chirish» va [yuqoridagi sahifa](https://support.google.com/googleplay/android-developer/answer/13327111). Serverda `ACCOUNT_DELETION_ENABLED=true` bo'lsin, aks holda yo'l ishlamaydi |
| Target audience | Taklif: 18 and over (yurist) |
| Content rating | So'rovnoma. Zo'ravonlik, qimor yo'q. Odamlar sharh yozadi va uni boshqalar ko'radi: foydalanuvchi matni haqidagi savolga **ha** |
| Foreground service, Background location, Full-screen intent | E'lon qilinmaydi: manifestda yo'q |
| Purchases | Taom sotiladi (haqiqiy mahsulot): Play Billing kerak emas |

### Tekshiruvchining kirishi

Kirish SMS so'raydi, shuning uchun tekshiruvchiga [doim ishlaydigan, SMS talab qilmaydigan](https://support.google.com/googleplay/android-developer/answer/15748846) raqam va kod beriladi.
Ular serverdagi sozlamadan olinadi, bu hujjatga ham, chatga ham **yozilmaydi**.

1. Jamoaniki bo'lgan SIM raqam oling. U RIZQIM'da **hech qayerda** ishlatilmagan bo'lsin: raqam boshqa hisobda tasdiqlangan bo'lsa, bu kirish ishlamaydi.
2. Serverda: `CUSTOMER_APP_REVIEW_ENABLED=true`, `CUSTOMER_APP_REVIEW_PHONE` (`+998` bilan, bo'sh joysiz), `CUSTOMER_APP_REVIEW_CODE` (6 raqam, tartibsiz).
   Hisobni qo'lda ochish kerak emas: birinchi kirishda o'zi ochiladi.
3. Kamida bitta do'kon ochiq va menyusi to'la bo'lsin.
4. Telefonda o'zingiz shu raqam bilan kiring: SMS kelmaydi, kodni yozasiz. Keyin raqam va kodni konsolga yozing (**App access** → All or some functionality is restricted).
5. Tekshiruv tugagach `CUSTOMER_APP_REVIEW_ENABLED=false`. Har yangilanishda Google qayta tekshirishi mumkin: yuborishdan **oldin** yana yoqing, kod yangi bo'lsin.

> Enter the phone number, press "Kod olish" (Get a code) and type the 6-digit code below. The code is permanent; no SMS is sent. Username: +998… Password: ……
> The language is changed at the top of the first screen. If the app asks for a name, type any name.
> The review account can browse, fill the cart and open checkout; placing a real order is disabled. Prices and restaurants are real, in Uzbekistan.
> Account deletion: Profile → Delete account.

Yuborishdan oldin inglizcha tugma nomlarini telefonda solishtiring.

## 8. Do'kon sahifasi

**Matn**: `customer/mobile/store/listing/<til>/` da `title.txt` (30 belgigacha), `short.txt` (80), `full.txt` (4 000). Uzunligini, taqiqlangan so'zlarni va boshqa
kompaniya nomi yo'qligini test tekshiradi (`scripts/check.sh`).

**Play'da o'zbekcha sahifa yo'q**: Google'ning [tillar ro'yxatida](https://support.google.com/googleplay/android-developer/answer/9844778) o'zbek tili berilmagan
(29.12.2026). O'zbekcha telefon asosiy (default) sahifani ko'radi, shuning uchun taklif:

| Konsoldagi til | Name | Short description | Full description |
|---|---|---|---|
| English (United States), **asosiy** | `uz/title.txt` | `uz/short.txt` | `uz/full.txt`, bo'sh qator, `English`, bo'sh qator, `en/full.txt` (birga 4 000 ga sig'adi, test tekshiradi) |
| Russian | `ru/…` | `ru/…` | `ru/…` |
| English (United Kingdom) | `en/…` | `en/…` | `en/…` |

**Rasmlar** ilovaning o'zidan yasaladi: namuna yig'ilishi, o'ylab topilgan do'konlar, chizilgan taomlar, haqiqiy odam, raqam yoki brend yo'q.

```bash
cd customer/miniapp && npm ci && npx playwright install chromium
cd ../mobile && node store/pictures.mjs        # store/pictures/ (git'ga kirmaydi)
```

| Fayl | Qayerga |
|---|---|
| `icon-512.png` | App icon |
| `uz/`, `ru/`, `en/` ichida `feature-1024x500.png` | Feature graphic, shu tildagi sahifaga |
| `1-home` … `5-order` (1080×1920) | Phone screenshots, shu tartibda |

O'lcham, shaffof qatlam va hajmni skript o'zi tekshiradi ([talab](https://support.google.com/googleplay/android-developer/answer/9866151)). Ekran o'zgarsa, qayta yasang.

Toifa: Food & Drink. Mamlakat: O'zbekiston. Contact details: e-pochta (shart), sayt `https://rizqim.uz`.

## 9. Muammo bo'lsa

- Yangi buyurtmani to'xtatish yoki ilovani o'chirish: OPERATIONS 48.2. Play'dan olib tashlash o'rnatilgan ilovalarni to'xtatmaydi.
- Xato versiya: Play'da eski raqamga qaytib bo'lmaydi, tuzatilgan fayl kattaroq `versionCode` bilan chiqadi.
- Bot xabaridagi "Ilovaga qaytish" ilovani ochmadi: `links` xizmati va `assetlinks.json` (5-bo'lim, 6-qadam) ishlashi kerak. Telegram (Android) avval
  havolani ochishni so'raydi, keyin tasdiqlangan ilovani ochadi; ilova ochilmasa `/k/` sahifasi chiqadi, undagi tugma ilovani ochadi va kodni nusxalaydi.
- Kirish kodi kelmadi: Telegram'li mijozga kod avval botdan keladi, ilova buni ekranda aytadi va "SMS orqali olish" darhol ishlaydi. Bot umuman
  ishlamay qolsa `CUSTOMER_BOT_CODE_ENABLED=false` (hamma kod SMS bilan; AUTH.md, «Kod Telegram bot orqali»).
