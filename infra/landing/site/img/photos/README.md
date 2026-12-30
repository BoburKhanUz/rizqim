# Rasmlar (egasi beradi)

Bu papkaga dizayner/egasi tayyorlagan rasmlar qo'yiladi. Rasm bo'lmaguncha sahifada hozirgi SVG chizma ko'rinadi.

Qanday qo'shiladi:

1. Har bir rasm uchun ikki fayl: `<nom>.webp` (2x, jadvaldagi o'lcham) va `<nom>-1x.webp` (ikki barobar kichik).
   Aynan shu nomlar bilan shu papkaga qo'ying.
2. `site/site.config.js` ichida `photos` bo'limida shu nomni `true` qiling (`false` = SVG chizma).
3. Deploy. Fayl topilmasa yoki ochilmasa, sahifa avtomatik ravishda SVG chizmaga qaytadi.

Hozirgi holat: egasi bergan 6 ta rasm (2026-11, `rizqim_assets`: 01_phone_app, 02_uzbek_plov, 03_cafe_storefront,
04_delivery_scooter, 05_pos_devices, 06_business_dashboard_laptop) oq fonidan tozalanib (shaffof), qirqilib, shu
o'lchamlarga keltirilgan. 07_chef ishlatilmadi (joriy dizaynda oshpaz bloki yo'q). 2026-12: 01_phone_app va
06_business_dashboard_laptop o'rniga ilovalarning haqiqiy ekranlari qo'yildi (pastda), fayllari git tarixida.

Format: WebP, shaffof fon (transparent), sRGB. O'lchamlar retina uchun 2x (sahifadagi eng katta o'lchamdan ikki
barobar). Proporsiya aynan shunday bo'lsin: rasm qat'iy o'lchamli qutiga `object-fit: contain` bilan joylanadi,
proporsiya boshqacha bo'lsa chetlarida bo'sh joy qoladi. Har bir fayl iloji boricha 250 KB dan kichik bo'lsin
(PNG dan WebP ga: squoosh.app yoki `cwebp -q 82`).

| Fayl (2x) | Qayerda | Piksel o'lchami: 2x / 1x | Proporsiya |
| --- | --- | --- | --- |
| `hero-food.webp` | Bosh sahifa, hero (telefon versiyasi): telefon yonidagi taom (osh likopchada) | 480 x 400 / 240 x 200 | 6:5 |
| `storefront.webp` | Hamkor sahifasi hero; "Restoranlar uchun" dagi Marketplace kartochkasi: "Rizqim" yozuvli do'kon/kafe old tomoni | 1200 x 920 / 600 x 460 | 300:230 |
| `pos-devices.webp` | Bosh sahifa "Restoranlar uchun" dagi POS kartochkasi: kassa, ofitsiant telefoni, oshxona ekrani | 1520 x 680 / 760 x 340 | 760:340 |
| `scooter.webp` | Bosh sahifa oxiridagi to'q sariq banner (chap tomonda, bannerdan biroz tepaga chiqib turadi): yetkazib berish skuteri (yoki skuterdagi kuryer) | 600 x 500 / 300 x 250 | 240:200 |

Eslatma: rasmlarda o'ylab topilgan raqam, sharh yoki App Store/Google Play belgisi bo'lmasin (sayt qoidalari).

## Ilovalarning haqiqiy ekranlari (`../screens`)

Bular chizma emas, ilovalardan olingan skrinshotlar, ichida faqat namuna ma'lumot. Sozlamasi yo'q: `<nom>.webp` (2x) va
`<nom>-1x.webp`, o'lchami sahifadagi `<img>` da yozilgan. Ramkani (telefon, planshet, noutbuk, televizor) CSS chizadi
(`.dev`), shuning uchun faylda faqat ekranning o'zi bo'ladi. Ilova dizayni o'zgarsa, shu nom bilan yangisini qo'ying.

| Nom | Ekran | 2x piksel |
| --- | --- | --- |
| `home` | Mini App, bosh sahifa | 600 x 1067 |
| `step-catalog`, `step-dish`, `step-cart`, `step-order` | Mini App: turkum, taom varianti, savatdagi manzil, buyurtma qabul qilindi | 560 x 607 |
| `till`, `till-m` | Kassa: xona buyurtmasi; `-m` telefon uchun qirqimi | 1520 x 950; 656 x 793 |
| `waiter-1` … `waiter-3` | Ofitsiant telefoni | 390 x 844 |
| `kitchen`, `kitchen-m` | Oshxona ekrani va uning telefon uchun qirqimi | 1280 x 800; 656 x 515 |
| `board` | Mijoz ekrani: raqamlar | 1520 x 855 |
| `panel`, `cost`, `panel-orders`, `panel-today` | Hamkor paneli: kompyuterda va telefonda | 1520 x 950; 480 x 1039 |
| `pot`, `skewers`, `split` | Qozon qoldig'i, mangal ekrani, bo'lingan schyot (qirqim) | 640 va 760 eni |
| `app-customer`, `app-partner`, `app-courier` | Telefon ilovalari (hali Google Play'da yo'q) | 440 x 952 |

Qoidalar: haqiqiy mijoz yoki xodim ma'lumoti, reyting va sharh ko'rinmasin; ishlamayotgan narsa (masalan, Click QR)
ko'rinmasin; bitta fayl 120 KB dan kichik (`tests/check.mjs` tekshiradi).
