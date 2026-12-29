# Mijoz ilovasini chiqarish (Android, Google Play)

Kim uchun: loyiha egasi va relizni chiqaradigan odam. Ilova kodi: [customer/mobile/README.md](../customer/mobile/README.md).
Serverda yoqish va o'chirish: [OPERATIONS.md](OPERATIONS.md), 48-bo'lim. Google talablari 27.12.2026 da rasmiy sahifalardan
o'qilgan (havolalar joyida); Play Console'ga kirib tekshirilmagan. Har relizdan oldin havolani qayta oching: qoidalar o'zgarib turadi.

**Hech narsa o'zi do'konga chiqmaydi.** GitHub faqat imzolangan fayl yig'adi, uni Play Console'ga odam yuklaydi.

## 1. Egasi tayyorlaydigan narsalar

| # | Nima | Izoh |
|---|---|---|
| 1 | Google Play hisobi, **tashkilot** nomiga | 2-bo'lim. Eng uzoq ish: 30 kungacha cho'zilishi mumkin, birinchi boshlang |
| 2 | Imzo kaliti va uning nusxasini saqlaydigan ikki odam | 3-bo'lim |
| 3 | Firebase loyihasi | 4-bo'lim. Busiz bildirishnoma yo'q va reliz yig'ilmaydi |
| 4 | Maxfiylik siyosati: `https://rizqim.uz/maxfiylik` | Matnda hozir mobil ilova va push tokeni **aytilmagan**. Yurist tasdiqlagan qo'shimcha kerak |
| 5 | Hisobni o'chirish sahifasi: `https://rizqim.uz/hisobni-ochirish` | Aloqa manzillari hozir `[egasi kiritadi]`, yuqorida "Loyiha" yozuvi bor. Aloqa: `infra/landing/site/site.config.js` |
| 6 | `links.rizqim.uz` DNS yozuvi | To'lovdan ilovaga qaytish uchun, 5-bo'limning 6-qadami |
| 7 | Click, Payme, Paylov kabinetlari | Qaytish manzillari ro'yxati bo'lsa, `links.rizqim.uz` qo'shiladi (o'z hisobi bilan ishlaydigan do'konlarda ham) |
| 8 | Tekshiruvchilar uchun raqam | Hech kimga tegishli bo'lmagan raqam va 6 xonali kod, 7-bo'lim |
| 9 | Do'kon sahifasi | Matn (uz, ru, en), belgi 512×512 PNG (1 MB gacha), katta rasm 1024×500, kamida 2 ta telefon skrinshoti (tavsiya: 4 ta va undan ko'p, 1080×1920) ([talab](https://support.google.com/googleplay/android-developer/answer/9866151)) |
| 10 | Kamida uchta telefon | Eng arzon, o'rtacha, Samsung yoki Xiaomi: 8-bo'lim |
| 11 | Xarita manbai | Ochiq OpenStreetMap ko'p odamga mo'ljallanmagan. Ommaviy chiqishdan oldin qaror kerak ([PHASE9_PLAN.md](PHASE9_PLAN.md), Q5) |

## 2. Google Play tashkilot hisobi

[Nimalar so'raladi](https://support.google.com/googleplay/android-developer/answer/13628312):

- **D-U-N-S raqami**: tashkilotning xalqaro raqami. Bepul, berilishi 30 kungacha. Undagi nom va manzil Google to'lov profilidagi bilan bir xil bo'lsin.
- Tashkilot telefoni va sayti; aloqa va ilova uchun e-pochta va telefon (bir martalik kod bilan tasdiqlanadi).
- Bir martalik ro'yxatdan o'tish to'lovi, shaxsni yoki tashkilotni tasdiqlash.
- **Hammaga ko'rinadi**: yuridik nom, D-U-N-S, yuridik manzil, ilova uchun e-pochta va telefon. Shaxsiy raqam bermang.

**Egasining qarori (29.12.2026):** ilovalar egasining bor Play hisobidan chiqariladi, kerak bo'lsa keyin kompaniya hisobiga ko'chiriladi (Google'da ilovani
bir hisobdan boshqasiga o'tkazish bor). Shuning uchun yangi hisob ochish va D-U-N-S birinchi chiqarishni to'xtatmaydi. Quyidagisi faqat yangi hisob ochilsa kerak.

Shaxsiy hisob ochmang: 2023-yil 13-noyabrdan keyin ochilgan shaxsiy hisobdan avval 12 sinovchi bilan 14 kunlik yopiq sinov
talab qilinadi ([qoida](https://support.google.com/googleplay/android-developer/answer/14151465)); u sahifa tashkilot hisobi haqida emas.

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
Rasmlar API hostida emas, S3 yoki CDN'da bo'lsa, `CUSTOMER_APP_IMAGE_ORIGINS` = o'sha `https://` manzil; aks holda ilovada rasm chiqmaydi.

## 5. Tartib

1. 1-bo'limdagi 1–5 tayyor, 4-bo'limdagi qiymatlar kiritilgan.
2. Server: OPERATIONS 48.1 (avval `stg`, keyin production).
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
7. Ichki sinov: Testers bo'limiga e-pochta ro'yxati (100 kishigacha), havolani yuboring. 8-bo'limdagi ro'yxatdan o'ting.
   Ichki sinov ilova sozlamalari to'liq bo'lmasa ham boshlanadi va Data safety shakli unga [shart emas](https://support.google.com/googleplay/android-developer/answer/9845334).
8. Reliz commitiga teg: `customer-app-v1.0.0`. Tayyor buyruq ish natijasi sahifasida (Summary) turadi. Keyingi reliz `versionCode` ni shu teg bilan
   solishtiradi: teg qo'yilgach o'sha raqam bilan qayta yig'ib bo'lmaydi, teg qo'yilmasa xato ham sezilmaydi.
9. Play Console → App content: 6 va 7-bo'limdagi javoblar.
10. Yopiq sinov (o'nlab haqiqiy mijoz), keyin production, avval foydalanuvchilarning kichik ulushiga.
11. `CUSTOMER_APP_STORE_URL` va `CUSTOMER_APP_LATEST_VERSION` ni serverda yangilang.

Imzolar almashmaydi: debug kalitli, `.apk` fayldan va Play'dan o'rnatilgan ilovalar uch xil imzoli. Biridan ikkinchisiga o'tishda eskisi o'chiriladi.

`.apk` ni Play'dan tashqarida ko'p odamga tarqatmoqchi bo'lsangiz: Google 2026-yil 30-sentabrdan to'rt mamlakatda, 2027-yildan dunyo bo'ylab
[ishlab chiquvchi tasdig'ini](https://developer.android.com/developer-verification) talab qiladi. Play'dagi ilovalarning ko'pi o'zi ro'yxatga olinadi.

## 6. Data safety javoblari

[Shakl](https://support.google.com/googleplay/android-developer/answer/10787469) yopiq, ochiq sinov va production uchun shart. Quyidagisi koddan
tekshirilgan **qoralama**: siyosat matni bilan bir xil bo'lishi kerak, oxirgi so'z yuristda.

Umumiy: ma'lumot yig'iladimi — **ha**; uzatishda shifrlanadimi — **ha** (faqat HTTPS); o'chirishni so'rasa bo'ladimi — **ha**,
`https://rizqim.uz/hisobni-ochirish`.

| Google turi | Nima | Majburiymi | Maqsad |
|---|---|---|---|
| Name | Ism | ha | Ilova ishlashi, hisob |
| Phone number | `+998…` | ha | Kirish, buyurtma, firibgarlikning oldini olish |
| Address | Yetkazish manzili, xonadon, podyezd, xaritadagi nuqta | yo'q (olib ketishda kerak emas) | Ilova ishlashi |
| Approximate, Precise location | Telefon joylashuvi, faqat tugma bosilganda; fonda yo'q | yo'q | Ilova ishlashi |
| Purchase history | Buyurtmalar | ha | Ilova ishlashi |
| Other user-generated content | Sharh, shikoyat, buyurtma izohi | yo'q | Ilova ishlashi |
| User IDs | Hisob raqami | ha | Hisob |
| Device or other IDs | O'rnatish identifikatori, push tokeni (telefon modeli va ilova versiyasi bilan yuboriladi) | ha | Kirish xavfsizligi, bildirishnoma |

**Yig'ilmaydi**: karta ma'lumoti (to'lov tizimining o'z sahifasida), kontaktlar, SMS, rasm va fayllar, qidiruv matni, foydalanish statistikasi, nosozlik hisobotlari, reklama identifikatori.

- Statistika (`VITE_ANALYTICS_ENABLED`) va Sentry (`VITE_SENTRY_DSN`) relizda o'chiq, `scripts/release.sh` ular bilan yig'maydi. Yoqishdan oldin shakl va siyosat o'zgaradi.
- "Sharing": do'kon, kuryer va to'lov tizimiga buyurtma uchun beriladigan ma'lumot foydalanuvchi boshlagan amal yoki xizmat ko'rsatuvchi istisnosiga kirishini **yurist tasdiqlasin**.
- Xarita rasmlari telefondan to'g'ridan-to'g'ri xarita serveriga so'raladi: u IP manzilni va ko'rilayotgan joyni biladi. Q5 qarori bilan birga ko'riladi.
- Reklama xabarlari push bilan yuborilsa, maqsadlarga "Developer communications" qo'shiladi.

## 7. App content va tekshiruv

[Ro'yxat](https://support.google.com/googleplay/android-developer/answer/9859455):

- **Privacy policy**: `https://rizqim.uz/maxfiylik` (ilova ichida ham bor: Profil).
- **Ads**: yo'q. **Advertising ID**: yo'q (manifestda ruxsat yo'q, `check-manifest.sh` tekshiradi).
- **Account deletion**: ilova ichida Profil → Hisobni o'chirish va [yuqoridagi sahifa](https://support.google.com/googleplay/android-developer/answer/13327111). Serverda `ACCOUNT_DELETION_ENABLED=true` bo'lsin, aks holda yo'l ishlamaydi.
- **Financial features**: moliyaviy xizmati yo'q ilova ham [to'ldiradi](https://support.google.com/googleplay/android-developer/answer/13849271).
- **Target audience**: taklif 18+ (yurist). **Content rating**: so'rovnoma. Toifa: Food & Drink.
- **App access**: kirish talab qilinadi, shuning uchun tekshiruvchiga raqam va kod beriladi. Ular [doim ishlashi, qayta ishlatilishi, SMS talab qilmasligi va ingliz tilida yozilishi](https://support.google.com/googleplay/android-developer/answer/15748846) kerak.

Serverda **faqat tekshiruv davrida**: `CUSTOMER_APP_REVIEW_ENABLED=true`, `CUSTOMER_APP_REVIEW_PHONE`, `CUSTOMER_APP_REVIEW_CODE`. Bu hisob buyurtma bera olmaydi; tekshiruvchiga ingliz
tilida yozib qo'ying: "The review account can browse, fill the cart and open checkout; placing a real order is disabled." Tekshiruv tugagach o'chiring; keyingi yangilanishda yana yoqiladi.

[Target API](https://developer.android.com/google/play/requirements/target-sdk): 2026-yil 31-avgustdan yangi ilova va yangilanish Android 16 (API 36) ni nishonga oladi. Bizda 36, `check-manifest.sh` tekshiradi.

## 8. Telefonda nimani tekshirish

To'liq ro'yxat: `customer/mobile/NOTES.md`, "What only a phone can show" (17 band). Eng muhimlari, uchala telefonda:

1. Kirish (SMS), ilovani yopib ochish, telefonni o'chirib yoqish: hisobda qoladi.
2. Click, Payme, Paylov: to'landi, bekor qilindi, oyna qo'lda yopildi. Har safar ilovaga qaytadi, buyurtma holati to'g'ri, ikkinchi buyurtma paydo bo'lmaydi.
3. Aloqa buyurtma berish paytida uzildi: ilova qayta ochilganda buyurtma bor yoki yo'qligini aniq aytadi.
4. Bildirishnoma: ilova ochiq, fonda, yopiq; bosilganda buyurtmalar ochiladi. Hisobdan chiqqach kelmaydi.
5. Klaviatura savat va manzilda maydonni yopmaydi; "orqaga" tugmasi va imo-ishorasi.
6. Yorug' va qorong'i ko'rinish, katta shrift, uch til.
7. Joylashuvga rad javobi: manzilni qo'lda yozsa bo'ladi.
8. Hisobni o'chirish so'rovi va uni bekor qilish.
9. Yangi versiya eskisining ustiga o'rnatiladi, savat va kirish joyida.

## 9. Muammo bo'lsa

- Yangi buyurtmani to'xtatish yoki ilovani o'chirish: OPERATIONS 48.2. Play'dan olib tashlash o'rnatilgan ilovalarni to'xtatmaydi.
- Xato versiya: Play'da eski raqamga qaytib bo'lmaydi, tuzatilgan fayl kattaroq `versionCode` bilan chiqadi.
