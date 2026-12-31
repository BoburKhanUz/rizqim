# Menyuni rasmdan kiritish: reja

Holat: server qismi yozilgan, qanday ishlashi [MENU_PHOTO.md](MENU_PHOTO.md) da; farq bo'lsa o'sha hujjat to'g'ri. Pastdagisi boshlang'ich reja (31.12.2026). Maqsad: yangi restoranning qog'oz menyusini qo'lda termasdan, rasmdan tayyor ro'yxatga
aylantirish. AI faqat o'qiydi; menyuga nima tushishini odam tasdiqlaydi.

## 1. Hozir qanday

- Har taom alohida ochiladi: nom, turkum, narx, birlik (`POST /owner/products`, `ProductForm.tsx`). Ommaviy kiritish yo'q.
- Turkumlar umumiy ro'yxat: restoran yangi turkum ocholmaydi, faqat superadmin (`POST /owner/categories`).
- Variant: nom, narx, birlik (dona, kg, litr). "Yarim / to'liq porsiya" ikki variant bo'ladi.

## 2. Foydalanuvchi nima ko'radi

1. **Menyu** sahifasida "Taom qo'shish" yonida bitta tugma: **Rasmdan kiritish** (`menu.manage` ruxsati bilan).
2. 1–8 ta rasm tanlanadi yoki telefonda olinadi. "O'qilmoqda" holati; sahifani yopsa ham ish davom etadi.
3. Ro'yxat: chapda rasm, o'ngda taomlar (nom, turkum, variantlar, narx, birlik). Hammasi tahrirlanadi, keraksizi o'chiriladi.
   - Aniq o'qilmagan narx **bo'sh** qoladi va sariq belgilanadi. Taxminiy narx yozilmaydi. Bo'sh narx to'ldirilmaguncha saqlanmaydi.
   - Menyuda shu nomli taom bo'lsa "Menyuda bor" belgisi chiqadi va u qo'shilmaydi (eski narx o'zgartirilmaydi).
   - Turkum mos kelmasa bo'sh qoladi, odam tanlaydi.
4. **N ta taomni qo'shish**: hammasi birga qo'shiladi yoki hech biri qo'shilmaydi.

Boshqa yangi tugma yoki sozlama yo'q. Taom rasmi, tavsif, MXIK va soliq maydonlarini AI to'ldirmaydi.

## 3. Texnik tuzilish

| Qism | Qaror |
|---|---|
| Xizmat | Claude API, rasmiy PHP SDK. Aniq model faqat sozlamada (`config/menu.php`), kodda emas |
| Ulanish | `MenuReader` interfeysi: haqiqiy drayver va sinov uchun soxta drayver. Provayderni almashtirish bitta sinf |
| Javob shakli | Qat'iy JSON sxema: taomlar -> nom, turkum (berilgan ro'yxatdan yoki null), variantlar -> nom, narx (butun so'm yoki null), birlik, `unclear` |
| Ish joyi | `menu_imports` jadvali (store_id, RLS, holat, natija, sarf) va navbatdagi ish. So'rov davomida kutilmaydi, `alerts` navbatini band qilmaydi |
| Rasm | Brauzerda uzun tomoni 2576 px gacha JPEG (iPhone HEIC ham shunda JPEG bo'ladi). Yopiq diskda, 30 kundan keyin o'chadi, ochiq havolasi yo'q |
| Saqlash | `POST /owner/menu-imports/{id}/apply`: bitta tranzaksiya, `storeProduct` bilan bir xil tekshiruvlar (umumiy servisga chiqariladi), takror bosish ikki marta qo'shmaydi |
| O'chirgich | `MENU_PHOTO_ENABLED=0` sukutda; restoran bo'yicha `menu_photo` bayrog'i. Kalit yo'q bo'lsa tugma ko'rinmaydi |

Yo'llar: `POST /owner/menu-imports`, `GET /owner/menu-imports/{id}`, `POST .../apply`, `DELETE .../{id}`. Har biri uchun tenant manifesti,
FPM havzasi, OpenAPI va ruxsat testlari kerak.

## 4. Xavflar

| Xavf | Chora |
|---|---|
| Narx noto'g'ri o'qiladi (nol tushib qolishi) | Rasm yonma-yon turadi; aniq bo'lmasa bo'sh; turkumdagi boshqa narxlardan 5 baravar farq qilsa sariq belgi |
| O'zbek kirill harflari (ҳ қ ғ ў) xato o'qiladi | 0-bosqichda haqiqiy menyularda o'lchanadi; natija yomon bo'lsa boshqa xizmat sinaladi |
| Rasmdagi yozuv AI'ga buyruq berishi | AI'da hech qanday amal bajarish huquqi yo'q, faqat sxemadagi ro'yxat qaytadi; server hammasini qayta tekshiradi |
| Xarajat oshib ketishi | Restoranga kuniga 5, butun tizimga kuniga 50 o'qish; provayder kabinetida oylik chegara; har ishning sarfi yoziladi |
| Xizmat ishlamay qolishi, rad etishi yoki chala javob | Ish "o'qilmadi" bo'ladi, qayta urinish mumkin, qo'lda kiritish o'zgarmaydi |
| Shaxsiy ma'lumot | Faqat menyu rasmi va turkum nomlari yuboriladi. Restoran nomi, mijoz va xodim ma'lumoti yuborilmaydi. Maxfiylik matniga kerakligini yurist aytadi |

## 5. Bosqichlar

**0. Sinov (kodsiz).** Andijondagi 5 ta haqiqiy menyu: bosma lotin, bosma kirill, ruscha, qo'lda yozilgan, yaltiroq yoki qiya olingan.
Har biri qo'lda yozilgan to'g'ri ro'yxat bilan solishtiriladi. O'tish sharti: bosma menyuda narxlarning kamida 98 foizi va nomlarning
95 foizi to'g'ri, **belgisiz qolgan** xato narx ko'pi bilan 1 foiz. Qo'lyozma o'tmasa, ekranda "bosma menyu" deb aytiladi.

**1. Server.** Jadval, navbat ishi, haqiqiy va soxta drayver, yo'llar, chegaralar, eski rasmlarni o'chirish, hujjat.

**2. Panel ekrani.** Yuklash, kutish, tekshirish ro'yxati, saqlash; telefon va kompyuter; uch til.

**3. Mustaqil tekshiruv, to'liq testlar, PR.** Testlar soxta drayver bilan, haqiqiy xizmatga so'rov ketmaydi.

**4. Yoqish.** Egasi xizmat hisobini ochadi, kalitni serverga o'zi yozadi; avval bitta restoranda.

Keyin (alohida qaror): Hamkor ilovasida shu ekran, nakladnoydan omborga kirim, uch tilli tavsif.

## 6. Narx (taxmin)

4 ta rasm va 100 ta taomli menyu: kirish ~22 ming token, chiqish ~12 ming token. 1 million token uchun $4 kirish va $20 chiqish
narxida **bitta menyu ~$0,3**, ehtiyot bilan $0,5. 100 ta restoran: $30–50, bir martalik. 0-bosqichda haqiqiy sarf o'lchanadi.

## 7. Tasdiqlangan dizayn va aniqlashtirishlar (31.12.2026)

- Ekranlar kanvasda chizildi va tasdiqlandi: telefon uchun 9 ta, kompyuter uchun 2 ta.
- Avval faqat **shubhali narxlar** ko'rsatiladi, har birining tepasida qog'oz menyudan o'sha qator kesib qo'yiladi. Tayyor variantlar
  bo'lsa, bir bosishda tanlanadi.
- Har rasm **alohida** o'qiladi: bittasi xira chiqsa, qolganlari yo'qolmaydi.
- Menyuda bor taomning rasmdagi narxi boshqacha bo'lsa, eski narx qoladi yoki yangisi tanlanadi.
- Mos kategoriya topilmasa, qog'ozdagi sarlavha bo'yicha butun guruhga bir marta tanlanadi.
- "5 barobar farq" qoidasi o'rniga "nol tushib qolgan yoki ortiqcha" qoidasi: haqiqatan qimmat taom (Qozon kabob 190 000) bekorga belgilanmaydi.
- Alohida Python xizmati **kerak emas**: o'qishni tashqi xizmat bajaradi, bizdan bitta so'rov ketadi. Rasmiy PHP kutubxonasi o'rnatildi.
  Ikkinchi xizmat serverga yana bitta konteyner, kuzatuv va ichki himoya qo'shardi.
- Birinchi namuna (toza chizilgan, bir rasmda ikki bet, 53 ta taom) qo'lda o'qib solishtirildi: 53 tadan 53 tasi to'g'ri. Bu oson namuna;
  telefonda olingan haqiqiy rasmlar hali sinalmagan.
