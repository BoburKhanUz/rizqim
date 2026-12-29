# customer/mobile

Mijoz mobil ilovasi (Android): mavjud Mini App (`customer/miniapp`, `vite build --mode app`) Capacitor qobig'ida. Reja:
docs/PHASE9_PLAN.md. Ekranlar shu yerda emas: ular Mini App'da, telefon bilan ko'prik esa
`customer/miniapp/src/platform/app/native/` da. Nimaga tayanilgani va telefonda nimani tekshirish kerakligi: `NOTES.md`.

Kerak: Node 24, JDK 21, Android SDK 37 (`ANDROID_HOME`); avval shu papkada va `customer/miniapp` da `npm ci`.

```sh
scripts/build.sh demo                                                # namuna: server kerak emas, ma'lumot ilovaning ichida
VITE_API_URL=https://<server>/api/v1 scripts/build.sh release        # haqiqiy ilova
scripts/check.sh                                                     # skriptlar, versiyalar, Java testlari
scripts/check-server.sh                                              # sessiya kodi haqiqiy backend bilan (Postgres kerak)
```

APK: `android/app/build/outputs/apk/{demo,prod}/release/`. `build.sh` hajm (25 MB) va manifestni o'zi tekshiradi.

| | Haqiqiy ilova | Namuna |
|---|---|---|
| appId | `uz.rizqim.app` | `uz.rizqim.app.namuna` (yonma-yon o'rnatiladi) |
| Nomi | Rizqim | Rizqim Namuna |
| Tarmoq | faqat `VITE_API_URL` | yo'q |

Namuna ma'lumoti haqiqiy ilovaga tushib qolmaydi: Vite, Gradle va `check-manifest.sh` har biri alohida to'xtatadi.

* **Versiya:** `android/version.properties`. Har relizda `versionCode` oshadi (`scripts/check-versions.sh`, teg `customer-app-v*`; `--release`: teg
  qo'yilgan commit'ning o'zida ham).
* **Server manzili:** relizda faqat `servers.txt` dagilar (`scripts/check-release.sh`); ro'yxat `backend/.env.*.example` dagi
  `APP_URL` bilan bir xil bo'lishini test tekshiradi.
* **Imzo:** `android/key.properties` (git'da yo'q). Bo'lmasa debug kaliti bilan imzolanadi, bu faqat sinash uchun.
  Faylni `scripts/write-key-properties.sh` yozadi: paroldagi `\` ni qo'lda yozganda ikki marta yozish kerak.
  `./gradlew -PrequireReleaseSigning` kalitsiz yig'ishni to'xtatadi.
* **Push:** `FIREBASE_APP_ID`, `FIREBASE_API_KEY`, `FIREBASE_SENDER_ID`, `FIREBASE_PROJECT_ID` muhit o'zgaruvchilari. Bo'lmasa
  push o'chiq, ilova qolgan hamma narsada ishlaydi.
* **Capacitor versiyasi** shu papkada va `customer/miniapp` da bir xil bo'lishi shart.
* **CI** (`.github/workflows/ci.yml`): `customer-app` (skriptlar, Java testlari, ikkala APK), `customer-app-web` (faqat shu papka
  o'zgarganda: platforma chegarasi, to'plamlar, sahifa brauzerda), `customer-app-server` (`check-server.sh`).
* **Reliz:** `.github/workflows/release-customer.yml` (qo'lda, faqat `main` dan ishga tushiriladi) `scripts/release.sh` bilan imzolangan AAB va APK
  yig'adi, hech qayerga chiqarmaydi. Egasi nima tayyorlaydi va qadamlar: docs/CUSTOMER_APP.md.
* **Do'kon sahifasi:** matnlar `store/listing/`, rasmlar `node store/pictures.mjs` (ilovaning namuna yig'ilishidan; docs/CUSTOMER_APP.md, 8-bo'lim).
* **Telefonda sinash:** docs/CUSTOMER_DEVICE_TEST.md.
* **Serverda yoqish va o'chirish:** docs/OPERATIONS.md, 48.
