# Maxfiylik siyosati: xodim ilovalari uchun o'zgarishlar (LOYIHA)

Kim uchun: yurist, keyin loyiha egasi. **Bu e'lon qilingan matn emas**: saytdagi [rizqim.uz/maxfiylik](https://rizqim.uz/maxfiylik)
o'zgarmagan (1.0-tahrir, 23.11.2026). Chapda hozirgi matn, o'ngda taklif, pastda bugun dastur nima qilishi va sizga savol.
Faktlar 29.12.2026 da koddan olingan. Kuryer joylashuvi (4-band) yozilgan, lekin hali hech bir do'konda yoqilmagan.

| # | Nima o'zgaradi | Siyosat bo'limi |
|---|---|---|
| 1 | Ikki yangi ilova nomi | 1 |
| 2 | Xodim ma'lumotlari to'liqroq | 2, 6 |
| 3 | Push xabarlar Google orqali o'tadi | 2, 5 |
| 4 | Kuryerning smenadagi joylashuvi | 2, 4, 6 |
| 5 | Mijoz kuryerni ko'radi | 4 |
| 6 | Ketgan kuryerning qarzi saqlanadi | 6, 9 |
| 7 | Xodim hisobini kim o'chiradi | 9, 10 |

Tasdiqlangach: matn `infra/landing/site/i18n/uz.js` va `ru.js` ga yoziladi, tahrir raqami va sanasi oshadi.

---

## 1. Platforma nima (1-bo'lim)

| Hozirgi matn | Taklif |
|---|---|
| Platforma deganda Telegram'dagi RIZQIM boti va uning Mini App ilovasi, hamkor paneli (business.rizqim.uz), RIZQIM POS kassa ilovalari va rizqim.uz sayti tushuniladi. | Platforma deganda Telegram'dagi RIZQIM boti va uning Mini App ilovasi, hamkor paneli (business.rizqim.uz), RIZQIM POS kassa ilovalari, **restoran egasi va menejeri uchun «Rizqim Hamkor» hamda kuryer uchun «Rizqim Kuryer» mobil ilovalari** va rizqim.uz sayti tushuniladi. |

**Bugun qanday:** ilovaga kirish ekranida «Kirish orqali maxfiylik siyosatiga rozilik bildirasiz» deb yozilgan, yonida shu sahifaga havola bor. Havola
sozlamalarda ham bor. Mijozning **mobil** ilovasi ham hozirgi 1-bo'limda yo'q: u chiqadigan bo'lsa, shu gapga qo'shiladi.

**Savol 1.** Xodim uchun shu bitta siyosat yetadimi yoki alohida hujjat kerakmi? «Kirish orqali rozilik» O'RQ-547 21-moddasidagi
«tasdiqlanadigan shakl» ga to'g'ri keladimi, yoki belgilash katagi va serverda yozuv kerakmi?

## 2. Xodim ma'lumotlari (2 va 6-bo'lim)

| Hozirgi matn | Taklif |
|---|---|
| **Restoran xodimlari** (hamkor paneli va POS): ism, telefon, rol va filial, kirish PIN-kodining xeshi, ishlatilgan qurilmalar (nomi, turi, ilova versiyasi), ish smenalari va kassadagi amallar. | **Restoran xodimlari** (hamkor paneli, POS, Rizqim Hamkor va Rizqim Kuryer): ism, telefon, rol va filial, kirish PIN-kodining xeshi, ishlatilgan qurilmalar (nomi, turi, **o'rnatish raqami, push manzili**, ilova versiyasi), ish smenalari va kassadagi amallar. **Rizqim Hamkor'da: buyurtma signali telefonga yetgani, chalingani va unga kim javob bergani, «Ishda emasman» vaqti. Rizqim Kuryer'da: smena, buyurtmani qabul qilish, olish va topshirish vaqtlari, topshirilgan pul, ilova xatolari.** |
| (yo'q) | 6-bo'limga: **Buyurtma signali yozuvlari:** signalning o'zi 180 kun, qaysi telefon chalgani 30 kun. **Kuryer yetkazishlarining qadamlari:** 180 kun. **Ilova xatolari haqidagi yozuvlar:** oxirgi marta takrorlanganidan keyin 90 kun. |

**Bugun qanday:** bu yozuvlarni restoran egasi va menejeri ko'radi. Push manzili API javoblarida ko'rinmaydi, xodim chiqqanda yoki egasi telefonni
uzganda o'chadi. Hamkor ilovasida restoran egasi signal SMS'i uchun boshqa odamning (masalan, oshpazning) raqamini qo'shishi mumkin: raqam egasi kodni
aytib tasdiqlaydi.

**Yukxat rasmlari:** «Ombor» bo'limida (restoranda yoqilgan bo'lsa) xodim olgan yukxat rasmi serverda 30 kun turadi va uni tashqi sun'iy intellekt xizmati
o'qiydi; rasmda yetkazib beruvchining nomi, telefoni yoki imzosi bo'lishi mumkin.

**Savol 2.** Muddatlar (180, 30, 90 kun) yetarlicha asoslanganmi? SMS oladigan qo'shimcha raqam egasining roziligi uchun kodni aytishi kifoyami?

**Savol 3.** Bir raqam ikki restoranda xodim bo'lsa, birinchi restoranning buyurtma raqami va nomi ikkinchisining ilovasi ochiq telefonga ham
signal bo'lib keladi (raqam egasi SMS kod bilan kirgan bo'lsa). Buni siyosatda aytish kerakmi?

## 3. Push xabarlar (2 va 5-bo'lim)

| Hozirgi matn | Taklif |
|---|---|
| 5-bo'lim, «Boshqa xizmatlar: xarita tasvirlari xarita provayderidan (OpenStreetMap) yuklanadi...» (Google va push haqida gap yo'q) | Shu gapdan oldin: **Mobil ilovalardagi signal va bildirishnomalar Google'ning xabar yetkazish xizmati (Firebase Cloud Messaging) orqali keladi. Buning uchun telefoningizga Google bergan push manzili bizda saqlanadi va xabar matni bilan Google'ga yuboriladi; Google serverlari chet elda. Xodim ilovalariga boradigan xabarda buyurtma raqami, restoran va filial nomi, buyurtma turi, unga javob bergan xodimning ismi, kuryerga esa topshirgan puli va hisobidagi summa bo'lishi mumkin. Mijozning ismi, telefoni va manzili xodim ilovalarining push xabarlariga yozilmaydi. Hisobdan chiqsangiz, push manzili o'chiriladi.** |

**Bugun qanday:** ruxsat bermagan odam push olmaydi, ilova baribir ishlaydi. Push o'chirilsa, yangi buyurtma signali faqat ilova ochiq paytda eshitiladi.

**Savol 4.** Google'ga (AQSh) uzatish O'RQ-547 15-moddasi bo'yicha alohida rozilik talab qiladimi yoki siyosatga rozilik yetadimi? Push xabarda xodim ismi va
kuryerning summasi bo'lishi ma'qulmi, yoki ularni xabardan olib tashlab, ilova ochilganda ko'rsatamizmi?

## 4. Kuryerning smenadagi joylashuvi (2, 4 va 6-bo'lim)

| Hozirgi matn | Taklif |
|---|---|
| 2-bo'lim, yetkazish manzillari: Joylashuvingizni faqat o'zingiz tugmani bosib ruxsat berganingizda bir marta olamiz, **fonda kuzatmaymiz**. | **Mijozning** joylashuvini faqat uning o'zi tugmani bosib ruxsat berganda bir marta olamiz, fonda kuzatmaymiz. **Kuryer uchun qoida boshqa: keyingi band.** |
| (yo'q) | 2-bo'limga: **Kuryerning joylashuvi** (Rizqim Kuryer; restoran yoqqan bo'lsa): kuryer ilovadagi tushuntirishni o'qib «Roziman» ni bosgach va telefonda ruxsat bergach, **smena ochiq paytda** joyi, tezligi, yo'nalishi, aniqligi va telefon batareyasining foizi olinadi, ilova yopiq yoki ekran o'chiq bo'lsa ham. Bu vaqtda telefonda doimiy bildirishnoma turadi. Smena yopilganda yoki hisobdan chiqilganda to'xtaydi. |
| (yo'q) | 4-bo'limga: **Kuryerning joylashuvi** smena davomida u ishlayotgan restoran xodimlariga ko'rinadi (buyurtma qayerdaligi va kim yaqinroq ekanini bilish uchun). |
| (yo'q) | 6-bo'limga: **Kuryerning oxirgi joyi:** 3 daqiqa, smena tugashi bilan o'chiriladi. Yurgan yo'li saqlanmaydi. **Mijoz eshigiga yetgan va buyurtmani topshirgan joyi:** 30 kun, nizolarni hal qilish uchun. |

**Bugun qanday:**

| Nima | Qayerda | Qancha |
|---|---|---|
| Oxirgi nuqta | serverning vaqtinchalik xotirasi, diskka yozilmaydi | 180 soniya, smena tugashi bilan o'chadi |
| «Telefon aloqada» belgisi (joysiz) | o'sha joyda | 24 soat, smena tugashi bilan o'chadi |
| Yuborilmagan nuqtalar | kuryer telefoni | 5 daqiqa, to'xtaganda va chiqishda o'chadi |
| «Keldim» va «Topshirdim» nuqtasi | ma'lumotlar bazasi | 30 kun |

- Buyurtma yo'q paytda joy odatda **so'ralmaydi** (restoran yoqsa, so'raladi). Yo'l (iz) hech qayerda yig'ilmaydi.
- Joylashuvni telefonda soxtalashtiruvchi dastur yoqiq bo'lsa, nuqta hech kimga ko'rsatilmaydi va restoran xodimi «soxta joylashuv yoqilgan» degan yozuvni ko'radi.
- Restoran «joylashuvsiz smena ochilmaydi» deb tanlashi mumkin. Tanlamagan bo'lsa, rozi bo'lmagan kuryer ham ishlayveradi.
- «Roziman» bosilgani kuryerning telefonida saqlanadi, **serverda yozuvi yo'q**.

**Savol 5.** Restoran «joylashuvsiz smena yo'q» deb qo'ysa, kuryerning roziligi erkin berilgan hisoblanadimi? Asos rozilikmi yoki shartnomani bajarishmi?

**Savol 6.** Roziligini isbotlash uchun serverda yozuv (kim, qachon, matnning qaysi tahriri) kerakmi?

**Savol 7.** Ma'lumot mulkdori kim: restoranmi yoki RIZQIMmi? RIZQIM'ning o'z kuryeri bo'lganda-chi? Google Play shaklida joylashuvni «uchinchi shaxsga
beriladi» (Shared) deb belgilaymizmi? ([PLAY_CONSOLE.md](../PLAY_CONSOLE.md), 6-bo'lim)

## 5. Mijoz kuryerni ko'radi (4-bo'lim)

| Hozirgi matn | Taklif |
|---|---|
| **Kuryer** (RIZQIM kuryeri yoki restoranning o'z kuryeri): ism, telefon, manzil va buyurtma summasi: yetkazish uchun. | Shu gap qoladi, qo'shiladi: **Kuryer ilovasida bu ma'lumotlar buyurtma topshirilgandan 2 soat keyin yashiriladi.** |
| (yo'q) | **Mijoz** kuryerning ismini va, buyurtmasi yo'lda bo'lib navbat unga kelganda, xaritadagi joyini ko'radi. Kuryerning familiyasi va telefoni bu sahifada ko'rsatilmaydi. |

**Bugun qanday:** kuryer avval boshqa mijozga borayotgan bo'lsa, faqat ismi va taxminiy vaqt ko'rinadi, joyi ko'rinmaydi. Buyurtma topshirilgach ism ham, joy ham
yo'qoladi.

**Savol 8.** Kuryer ismini mijozga ko'rsatishga alohida rozilik kerakmi? Tushuntirish ekranida bu yozilgan.

## 6. Ketgan kuryerning qarzi (6 va 9-bo'lim)

| Hozirgi matn | Taklif |
|---|---|
| 6-bo'lim: **Hisob ma'lumotlari** (profil, telefon, manzillar): hisobingiz faol bo'lgan davrda yoki o'chirishni so'raguningizcha. | Shu gap qoladi, qo'shiladi: **Restoranda ishlagan odamning ismi restoranning smena, kassa va to'lov yozuvlarida hisob o'chirilgandan keyin ham qoladi; telefoni, Telegram ma'lumotlari va qolgani o'chiriladi.** |
| 9-bo'lim: ...qonun saqlashni talab qiladigan yozuvlar (masalan, to'lov va chek yozuvlari) belgilangan muddat tugaguncha saqlanadi. | Shu gap qoladi, qo'shiladi: **Kuryer bilan restoran o'rtasida naqd pul hisobi yopilmagan bo'lsa: restoran kuryerga qarz bo'lsa, hisob pul to'languncha o'chirilmaydi; kuryer restoranga qarz bo'lsa, o'chirish restoranga xabar berilgan kundan ko'pi bilan 30 kunga kechikadi, keyin hisob o'chiriladi, qarz summasi va ism esa restoran yozuvida qoladi.** |

**Bugun qanday:** aynan shunday ishlaydi (egasining qarori, 28.12.2026). Qarz yozuvi uchun oxirgi muddat **yo'q**.

**Savol 9.** 30 kun kutish va qarzni ism bilan saqlashning asosi nima? Qarz yozuvi qancha vaqt turishi kerak (masalan, da'vo muddati tugaguncha)?

**Savol 10.** Restoran kuryerga qarz bo'lgani uchun o'chirishni muddatsiz to'xtatib turish mumkinmi, yoki kuryer puldan voz kechib o'chirtira olsinmi?

## 7. Xodim hisobini kim o'chiradi (9 va 10-bo'lim)

| Hozirgi matn | Taklif |
|---|---|
| 9-bo'lim: roziligingizni qaytarib olish va hisobingizni o'chirishni so'rash; | roziligingizni qaytarib olish va hisobingizni o'chirishni so'rash **(restoran xodimi, menejeri va kuryeri uchun tartib: rizqim.uz/hisobni-ochirish, «Restoran xodimi, menejeri yoki kuryeri bo'lsangiz»)**; |
| 10-bo'lim: Restoran POS kassa yoki hamkor paneli orqali o'z mehmonlari va xodimlari ma'lumotlarini kiritsa (...), bu ma'lumotlarning mulkdori restoran hisoblanadi. | Restoran POS kassa, hamkor paneli **yoki Rizqim Hamkor ilovasi** orqali o'z mehmonlari va xodimlari ma'lumotlarini kiritsa (...), bu ma'lumotlarning mulkdori restoran hisoblanadi. |

**Bugun qanday:** xodim o'z hisobini ilovadan o'chira olmaydi. Restoran egasi uni ro'yxatdan o'chiradi: restoranda ishi yozilmagan bo'lsa hisob butunlay
o'chadi, yozilgan bo'lsa oddiy mijoz hisobiga aylanadi va odam uni o'zi o'chiradi.

**Savol 11.** Egasi javob bermasa, RIZQIM xodimni o'zi chiqarib yubora oladimi va necha kunda? Sahifadagi `[Yurist tasdiqlaydi]` belgili ikki band ham shu savolga bog'liq.

---

## Yuristdan kutiladigan javob

11 ta savolga qisqa yozma javob va o'ngdagi matnlarning tasdiqlangan tahriri. Ruscha matn undan keyin yoziladi. 3, 4 va 5-bandlarsiz kuryer ilovasi, 1, 2 va
3-bandlarsiz hamkor ilovasi Google Play'ga **yuborilmaydi**.
