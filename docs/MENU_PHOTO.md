# Menyuni rasmdan kiritish

Restoran qog'oz menyusini rasmga oladi, tizim undan taomlar ro'yxatini tuzadi, odam ro'yxatni tekshiradi va bir bosishda menyuga
qo'shadi. Rasmni Claude API o'qiydi. **Menyuga nima tushishini har doim odam tasdiqlaydi.** Sukut bo'yicha hammasi o'chiq.

Kod: `backend/app/Domain/MenuPhoto`, `App\Jobs\ReadMenuPhoto`, `MenuImportController`; sozlamalar `backend/config/menu.php` → `photo`,
xizmat kaliti va modeli `backend/config/ai.php`.
Yo'llar: [API.md](API.md), "Menyuni rasmdan kiritish".

## 1. Qanday ishlaydi

1. `POST /owner/menu-imports`: 1–8 ta rasm. Server har rasmni **qayta chizadi**: telefon yozgan burilish bo'yicha to'g'rilaydi, uzun
   tomonini 2576 px gacha kichraytiradi, joylashuv va boshqa yashirin ma'lumotni tashlab yuboradi. Rasm yopiq diskda turadi
   (`storage/app/private/menu-imports`), ochiq havolasi yo'q.
2. Har rasm uchun navbatda alohida ish (`photos` navbati, ishchisi `queue-photos`). Bitta rasm odatda bir daqiqacha, zich sahifa
   ko'pi bilan 4 daqiqa o'qiladi. Sahifa yopilsa ham ish davom etadi. Navbat faqat rasmlarniki: buyurtma, signal va hisobotlar uni
   kutmaydi. Ishchilar ikkita: ikki rasm bir vaqtda o'qiladi. Ko'paytirish: ildizdagi `.env` da `QUEUE_PHOTOS_WORKERS=3`
   (kamida 1, har biri 512 MB gacha xotira oladi), so'ng `docker compose up -d queue-photos`. `--scale` bilan oshirmang: keyingi
   deploy uni bekor qiladi. **Navbat yurib tursa, kutayotgan rasm yo'qolmaydi.** U faqat ikki holda o'qilmagan deb belgilanadi:
   navbat qimirlamasa (hech bir restoranning rasmi 10 daqiqa davomida boshlanmasa) yoki 60 daqiqa kutsa.
3. Javob tekshiriladi: narx butun so'mga aylantiriladi, uzun matn kesiladi, ro'yxatda yo'q kategoriya bo'sh qoladi, ikki rasmda
   takrorlangan taom bitta bo'ladi. Shubhali narx **taxmin qilinmaydi**: bo'sh qoladi va sababi yoziladi.

   | `reason` | Ma'nosi | `options` |
   |---|---|---|
   | `unreadable` | narx o'chib ketgan, yaltiragan yoki yo'q | bo'sh |
   | `unreadable` | son o'qildi, lekin bu o'lchamning narxi ekani shubhali: yakka «2024» (yil bo'lishi mumkin; «2 000» yoki «2000 so'm» esa narx), yoki «0,5 kg» kabi nomli o'lcham yonida «190 000/kg» | o'qilgan son |
   | `corrected` | ustidan qo'lda tuzatilgan yoki bitta taomda ikki xil narx | ko'ringan narxlar, yangisi birinchi. Uch xonali son boshqa to'liq narxlar yonida ikki xil o'qiladi: «800 / 500» → 800, 500, 800 000, 500 000 |
   | `zeros` | bitta nol ortiqcha yoki kamga o'xshaydi: shu sarlavha ostidagi kamida uchta boshqa narxga solishtiriladi | ehtimoliy narx, keyin o'qilgani |
   | `zeros` | shu rasmda ham «25», ham «25 000» kabi narx bor: qisqasi 25 000 mi yoki 25 mi, noma'lum. 500 so'mdan past chiqqan narx ham shunday | 25 000, keyin 25. Uch xonali son o'zi birinchi: 800, keyin 800 000 |

   Hamma narxi «25» kabi yozilgan rasmda esa u 25 000 deb olinadi. Kilolik narx faqat bitta butun kilo uchun («kg», «1 kilo»,
   «1000 gr»; narxning o'zida «/kg» yozilgan bo'lsa ham): «0,5 kg», «100 gr» o'sha nomli dona bo'ladi.

4. Menyuda shu nomli taom bo'lsa (`existing`), u ikkinchi marta qo'shilmaydi: odam xohlasa narxini yangilaydi. Nom solishtirishda
   katta-kichik harf, bo'sh joy, tutuq belgisining turi va lotin-kirill farqi hisobga olinmaydi. Qog'ozda o'lcham nomi bor, menyuda esa bitta «Standart» bo'lsa, narx taklifi
   faqat ikki narx 1,3 baravardan ko'p farq qilmasa chiqadi: yarim portsiya narxi butun portsiyaga yozilib ketmasin.
5. `POST …/apply`: hammasi bitta tranzaksiyada, taom qo'shish oynasidagi kod bilan (`App\Services\Catalog\ProductWriter`). Yoki
   hammasi qo'shiladi, yoki hech biri. Ikki marta bosilsa ham taom ikkita bo'lmaydi
   (ikkinchisi birinchi javobni `already: true` bilan oladi). Narx shu orada o'zgargan bo'lsa saqlanmaydi (409
   `price_changed`).

Claude API'ga faqat **rasm va kategoriya nomlari** ketadi. Restoran nomi, xodim, mijoz va raqamlar yuborilmaydi (menyu qog'ozining
o'zida yozilgani bundan mustasno). Rasmdagi yozuv o'quvchiga buyruq bersa ham u hech narsa qila olmaydi: qaytargani faqat ro'yxat, uni
server tekshiradi, keyin odam ko'radi.

## 2. Yoqish

Uchta kalit bor, uchalasi ham yoqilgan bo'lsa ishlaydi. Bittasi yo'q bo'lsa panelda tugma ko'rinmaydi, so'rovga 403 `menu_photo_off`.

1. **Server.** Ildizdagi `.env` (backend va navbatlar bir xil qiymatni oladi; `backend/.env` dagisini compose bekor qiladi):

   | O'zgaruvchi | Standart | Ma'nosi |
   |---|---|---|
   | `MENU_PHOTO_ENABLED` | `0` | umumiy kalit |
   | `AI_API_KEY` | yo'q | Claude API kaliti: hamma AI imkoniyatlar uchun **bitta**, bir marta yoziladi. RIZQIM uchun alohida kalit oching va provayder kabinetida unga oylik chegara qo'ying |
   | `AI_MODEL` | yo'q | aniq model. Katta rasmni (uzun tomoni 2576 px) qabul qiladigan bo'lsin, aks holda har o'qish xato bilan tugaydi: 2-qadam buni ko'rsatadi |
   | `AI_BASE_URL` | rasmiy manzil | faqat proksi orqali ulanilsa |
   | `MENU_PHOTO_EFFORT` | `medium` | o'qish chuqurligi; kattasi sekinroq va qimmatroq |
   | `MENU_PHOTO_STORE_PER_DAY` | 5 | bitta restoran bir kunda necha marta boshlay oladi |
   | `MENU_PHOTO_PLATFORM_PER_DAY` | 50 | hamma restoran birga |

   So'ng `docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler`. Server tashqariga
   (`api.anthropic.com`, 443) chiqa olishi kerak.
2. **Tekshirish.** Bitta haqiqiy menyu rasmi bilan (bitta o'qish puli ketadi, hech narsa saqlanmaydi):

   ```bash
   docker compose cp --index=1 menyu.jpg queue-photos:/tmp/menyu.jpg
   docker compose exec --index=1 -u www-data queue-photos php artisan menu-photo:check /tmp/menyu.jpg
   ```

   Taomlar jadvali, vaqti va sarflangan tokenlar chiqadi. Xato bo'lsa sababi yoziladi.
3. **Bitta restoran.** Boshqaruv markazi → Tizim → Tizim sozlamalari → **Funksiyalar** → `menu_photo`. Avval bitta restoranda sinang.

Kim ishlata oladi: `menu.manage` ruxsati bor odam. Obunasi cheklangan restoran yangi rasm yubora olmaydi va ro'yxatni qo'sha olmaydi
(403 `subscription_locked`), taomni qo'lda qo'shish ochiq qoladi.

**O'chirish:** `MENU_PHOTO_ENABLED=0` (hammaga) yoki restoranning bayrog'i. Qo'shilgan taomlar menyuda qoladi, tugallanmagan ro'yxatlar
ko'rinmay qoladi va 30 kunda o'chadi.

## 3. Chegaralar

- Bitta kiritishda 8 tagacha rasm, har biri 2 MB va uzun tomoni 2600 px gacha (panel o'zi kichraytirib yuboradi). JPG va PNG; WebP
  faqat PHP'ning rasm kutubxonasi uni ochsa (hozirgi Docker tasvirida ochmaydi, 422 qaytadi).
- 8 ta rasm ham to'liq 2 MB bo'lsa so'rov nginx'ning 16 MB chegarasidan oshadi (413). Panel yuboradigan rasmlar bundan ancha kichik.
- Bir kunda restoranga 5, hammasiga 50 marta (kun Toshkent vaqti bilan; bekor qilingani ham sanaladi). Bitta kiritishda qayta olingan
  rasmlar bilan birga 16 ta o'qish. Oshsa 429 `menu_photo_limit`.
- Bitta odam bir daqiqada 10 martagacha rasm yubora oladi (ikkala yo'l birga); oshsa oddiy 429, `reason` siz.
- Bitta rasmdan 150 tagacha taom, menyuga bir martada 300 tagacha.
- Restoranda bir vaqtda bitta ochiq ro'yxat: yangisi boshlansa eskisi bekor bo'ladi.

## 4. Rasmlar qachon o'chadi

Bekor qilinsa yoki rasm almashtirilsa **darhol**. Qolganlari 30 kundan keyin: `menu-photo:sweep` har kuni 03:50 da (Toshkent). U
30 kun tegilmagan ochiq ro'yxatni ham bekor qiladi va bazada yozuvi yo'q fayllarni tozalaydi. Taomlar ro'yxati va sarf bazada qoladi.

## 5. Sarf

Har o'qishning tokenlari `menu_import_photos.usage` da va jurnalda (`Menu photo read` / `Menu photo not read`: restoran, rasm raqami,
vaqti, tokenlar). Menyudagi so'zlar va javobning o'zi jurnalga yozilmaydi. Oxirgi 30 kun, restoranlar bo'yicha:

```sql
SELECT store_id, count(*) AS oqish, sum((usage->>'input_tokens')::int) AS kirish, sum((usage->>'output_tokens')::int) AS chiqish,
       count(*) FILTER (WHERE started_at IS NOT NULL AND usage->>'output_tokens' IS NULL) AS nomalum
FROM menu_import_photos WHERE created_at > now() - interval '30 days' GROUP BY 1 ORDER BY 4 DESC NULLS LAST;
```

`nomalum`: javobi oxirigacha kelmagan o'qishlar (vaqt tugadi, aloqa uzildi). Javob bo'lak-bo'lak keladi: kirish tokenlari boshida, chiqish
soni faqat oxirida aytiladi. Shuning uchun bunday o'qishning kirishi yozilgan bo'lishi mumkin, chiqishi esa yo'q, lekin provayder uni ham
hisoblaydi: haqiqiy sarf jadvaldagidan shuncha o'qishning chiqishiga ko'proq (har biri ko'pi bilan 32 000 token). `nomalum` ko'p bo'lsa jurnaldagi
`error` ni ko'ring.

Pulga aylantirish: provayderning shu modeldagi narxi bo'yicha. Haqiqiy chegara provayder kabinetidagi oylik limit: bizdagi sonlar undan
oldin to'xtatish uchun.

## 6. Ishlamasa

| Ko'rinishi | Sababi | Nima qilinadi |
|---|---|---|
| Tugma yo'q | uchta kalitdan biri o'chiq | `php artisan app:check-production` server tomonini aytadi; restoran bayrog'ini ham ko'ring |
| Rasm `unreadable` | rasmda menyu o'qilmadi: xira, qorong'i yoki menyu emas | yorug'roq joyda tik turib qayta olish |
| Rasm `unavailable` | xizmat javob bermadi, rad etdi, javob chala qoldi, vaqt tugadi, navbat qimirlamadi (10 daqiqa) yoki 60 daqiqada kelmadi, yoki shu orada o'chirildi | jurnalda `Menu photo not read` qatoridagi `error`. Bir marta bo'lsa qayta olish yetadi; hammasida bo'lsa `menu-photo:check` |
| `error` da 401 yoki 403 | kalit noto'g'ri yoki o'chirilgan | yangi kalit yozib, xizmatlarni qayta yarating |
| `error` da 400 | model nomi yoki rasm o'lchami to'g'ri kelmaydi | `AI_MODEL` ni tekshiring |
| `error` da 429 | provayderdagi chegara tugagan | kabinetdagi limitni ko'ring |
| Uzoq vaqt `reading` | `queue-photos` to'xtagan yoki band | `docker compose ps queue-photos`. To'xtagan bo'lsa rasm 10 daqiqada o'zi `unavailable` bo'ladi, navbat yurib tursa navbati kelguncha (60 daqiqagacha) kutadi. Monitoring: «Rasmlar o'qilmayapti yoki kechikmoqda» |

Xizmat butunlay ishlamasa ham restoran hech narsa yo'qotmaydi: taom avvalgidek bittadan qo'shiladi.

## 7. Dasturchilar uchun

- Boshqa xizmatga o'tish: `App\Domain\MenuPhoto\Reader\MenuReader` ning yangi sinfi va `MenuPhotoServiceProvider`. Javob shakli
  `ClaudeMenuReader::schema()` da, uni `Printed\DishList` tekshiradi: boshqa hamma joy faqat tekshirilgan ro'yxatni ko'radi.
- Mahalliy sinov va e2e: `MENU_PHOTO_ENABLED=1`, `MENU_PHOTO_READER=fake`. Soxta o'quvchi hech qayerga so'rov yubormaydi: tik rasm — menyuning
  1-beti (12 taom), yotiq rasm — 2-beti (9 taom), eni 300 px dan tor rasm — o'qilmaydi. `APP_ENV=production` da ishlamaydi.
- Xizmatning o'zi bilan gaplashish `App\Domain\Ai\PictureQuestion` da: bitta rasm, bitta savol, javob shakli. Rasmdan o'qiydigan yangi imkoniyat ham
  shundan foydalanadi (`Picture`, `PhotoFile` ham o'sha yerda); kalit va model qayta so'ralmaydi.
- Haqiqiy xizmatga so'rovning shakli `tests/Unit/MenuPhoto/ClaudeMenuReaderTest.php` da soxta HTTP qatlami bilan qotirilgan; testlar tarmoqqa
  chiqmaydi.
- Javob bo'lak-bo'lak (stream) so'raladi: zich sahifa bir necha daqiqa oladi, shuncha vaqt jim turgan ulanishni yo'ldagi tarmoq uzib
  qo'yishi mumkin. Vaqt chegarasi (`menu.photo.timeout`, 240 s) butun javobga, ikkala urinish birga (`App\Domain\Ai\WithinTime`).
- Faqat to'liq tugagan javob olinadi. Rad etish, uzilib qolgan yoki shaklga tushmagan javob `unavailable` bo'ladi, tokenlari baribir yoziladi.
