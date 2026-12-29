# Hamkor va kuryer ilovasini chiqarish (Android)

Kim uchun: loyiha egasi va relizni chiqaradigan odam. Ikkala ilovaning yo'li bir xil: quyida `partner` o'rniga `courier`,
`PARTNER_` o'rniga `COURIER_` yozilsa, kuryer ilovasi bo'ladi. Mijoz ilovasi: [CUSTOMER_APP.md](CUSTOMER_APP.md). Play Console'ga
yoziladigan javoblar: [PLAY_CONSOLE.md](PLAY_CONSOLE.md). Serverda yoqish: [PARTNER_APP.md](PARTNER_APP.md),
[OPERATIONS.md](OPERATIONS.md) 49-bo'lim.

**Hech narsa o'zi do'konga chiqmaydi.** GitHub faqat imzolangan fayl yig'adi, uni Play Console'ga odam yuklaydi.

| | Hamkor | Kuryer |
|---|---|---|
| Telefondagi nomi | Rizqim Hamkor | Rizqim Kuryer |
| Paket nomi (Play'da keyin o'zgarmaydi) | `uz.rizqim.partner` | `uz.rizqim.courier` |
| Versiya yoziladigan joy | `partner/mobile/pubspec.yaml` va `lib/src/app_config.dart` | `courier/pubspec.yaml` va `lib/src/app_config.dart` |
| Reliz tegi | `partner-v0.2.0` | `courier-v0.2.0` |
| GitHub ishi | Release partner app | Release courier app |

## 1. Nima chiqadi

| Qanday boshlanadi | Nima yig'iladi | Qayerda turadi |
|---|---|---|
| main'dagi commitga teg | `.aab` (Google Play uchun), ikkita `.apk` (telefonga qo'lda o'rnatish uchun), har biriga `.sha256`, yuklash kalitining barmoq izi | GitHub → Releases |
| Qo'lda: Actions → ilova ishi → Run workflow (`main`) | Ikkita **sinov** `.apk`, nomida `field-test`. Server tanlanadi: production yoki staging | Ish sahifasining pastida, 14 kun |

Ish quyidagilar bo'lmasa to'xtaydi va sababini aytadi: hamma qiymat bor; teg = versiya; commit main'da; yig'ish raqami oldingi
hamma relizdan katta; har APK 25 MB dan oshmaydi; ruxsatlar va fon servislari ilovaning `android/release-manifest.txt` ro'yxati bilan bir
xil; imzo bitta va debug emas; server manzili va Firebase qiymatlari ilova ichida.

## 2. GitHub'ga kiritiladigan qiymatlar

Settings → Secrets and variables → Actions → **Secrets**. Har ilovada sakkizta:

| Nomi | Qayerdan |
|---|---|
| `PARTNER_ANDROID_KEYSTORE_BASE64` | `base64 -w0 rizqim-partner-upload.keystore` (3-bo'lim) |
| `PARTNER_ANDROID_KEYSTORE_PASSWORD`, `PARTNER_ANDROID_KEY_PASSWORD` | Kalit paroli (3-bo'limdagi buyruqda ikkalasi bir xil) |
| `PARTNER_ANDROID_KEY_ALIAS` | `upload` |
| `PARTNER_FIREBASE_APP_ID` | `google-services.json`: **shu paket nomli** `client` ning `client_info.mobilesdk_app_id` qiymati |
| `PARTNER_FIREBASE_API_KEY` | o'sha `client` ning `api_key[0].current_key` qiymati |
| `PARTNER_FIREBASE_SENDER_ID` | `project_info.project_number` |
| `PARTNER_FIREBASE_PROJECT_ID` | `project_info.project_id` |

Firebase loyihasi hamma ilovaga **bitta** va serverdagi kalit (`FIREBASE_CREDENTIALS_JSON`) ham o'sha loyihadan: aks holda kirish
ishlaydi, signal esa hech qachon kelmaydi ([PUSH.md](PUSH.md), 2-bo'lim). Loyihaga `uz.rizqim.partner` va `uz.rizqim.courier` nomli ikkita Android ilova
qo'shiladi. `google-services.json` faylining o'zi repozitoriyga qo'yilmaydi.

## 3. Imzo kaliti

Har ilovaga **alohida** yuklash kaliti. O'z kompyuteringizda bir marta yarating:

```bash
keytool -genkeypair -v -keystore rizqim-partner-upload.keystore -alias upload -keyalg RSA -keysize 4096 -validity 10000
```

Saqlash qoidalari mijoz ilovasiniki bilan bir xil ([CUSTOMER_APP.md](CUSTOMER_APP.md), 3-bo'lim): ikki nusxa, ikki odam, parol alohida; gitga,
chatga, e-pochtaga hech qachon.

## 4. Reliz tartibi

1. Versiyani oshiring: `pubspec.yaml` dagi `version: 0.2.1+3` (`+` dan keyingi raqam **har safar** katta bo'ladi) va `app_config.dart` dagi `version`, `build`.
   Tekshirish: `scripts/check-app-versions.sh`. PR orqali main'ga qo'shing.
2. O'sha main commitiga teg qo'ying va yuboring:

   ```bash
   git switch main && git pull
   git tag partner-v0.2.1 && git push origin partner-v0.2.1
   ```

3. GitHub → Actions: ish yashil bo'lishini kuting. Tugagach fayllar GitHub → Releases da. Tekshirish: `sha256sum -c *.sha256`.
4. Play Console → ilova → **Test and release → Testing → Internal testing** → yangi reliz → `.aab` ni yuklang. `.apk` Play'ga yuklanmaydi.
   Birinchi marta Play App Signing sharti qabul qilinadi.
5. App integrity sahifasidagi **upload key** barmoq izi `upload-key-sha256.txt` bilan bir xil bo'lsin.
6. Telefonda tekshiring: [PARTNER_DEVICE_TEST.md](PARTNER_DEVICE_TEST.md), kuryer: [COURIER_FIELD_TEST.md](COURIER_FIELD_TEST.md).
7. [PLAY_CONSOLE.md](PLAY_CONSOLE.md) dagi javoblarni kiriting, keyin yopiq sinov, keyin production: avval foydalanuvchilarning kichik ulushiga.
8. Boshqaruv markazi → POS va obunalar → **Versiyalar** → «Versiya qo'shish»: ilova, versiya, yig'ish raqami, manzil (Play'dagi sahifa yoki
   `.apk` havolasi), SHA-256, hajmi. Ilova: «Hamkor ilovasi» yoki «Kuryer ilovasi». Eski
   ilovalar shundan keyin yangilanishni aytadi (ilova ochilganda yoki ma'lumotni yangilaganda).

Teg noto'g'ri qo'yilgan bo'lsa va reliz hali chiqmagan bo'lsa: `git push --delete origin partner-v0.2.1`, tuzatib qayta. Chiqqan versiya
raqami qayta ishlatilmaydi: tuzatish kattaroq raqam bilan chiqadi.

## 5. Birinchi tegdan oldin: sinov yig'ish

Qiymatlar kiritilgach avval **Run workflow** (qo'lda) ni bosing: kalit va Firebase to'g'riligini reliz qilmasdan ko'rsatadi, chiqqan APK
esa dala sinovi uchun kerak. Bu APK hech qachon Play'ga yuklanmaydi.

O'rnatilgan ilovalar uch xil imzoli bo'ladi: debug kalitli, GitHub'dagi `.apk`, Play'dan o'rnatilgan. Biridan ikkinchisiga o'tishda
eskisi o'chiriladi va qayta kiriladi.

## 6. Ish to'xtasa

| Xabar | Nima qilish |
|---|---|
| `repository secrets'da yo'q: …` | Aytilgan nomlarni 2-bo'lim bo'yicha kiriting |
| `teg … bo'lsin` | Teg versiyaga mos emas: tegni o'chirib, to'g'risini qo'ying |
| `bu commit main'da yo'q` | Avval PR'ni main'ga qo'shing, keyin teg |
| `yig'ish raqami …` | `+` dan keyingi raqamni oshiring |
| `Keystore was tampered with, or password was incorrect` | Parol yoki `KEYSTORE_BASE64` xato: qayta kiriting |
| `FIREBASE_APP_ID shu loyihaning … emas` | Qiymatlar ikki xil fayldan olingan: bittasidan qayta oling |
| `release-manifest.txt dan farq qiladi` | Kutubxona yangi ruxsat qo'shgan. Kerakmi, dasturchi hal qiladi; kerak bo'lsa ro'yxatga va Play javoblariga qo'shiladi |

O'z kompyuteringizda: `scripts/app-release/build.sh` (boshida nima kerakligi yozilgan). Skriptlar testi: `bash scripts/app-release/test.sh`.
