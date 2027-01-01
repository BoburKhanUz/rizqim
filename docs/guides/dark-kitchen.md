# Dark kitchen: bir oshxonada bir nechta brend, masalliq bo'yicha stop-list, qayerdan qancha tushum

Bu qo'llanma bitta oshxonada bir nechta **brend** bilan ishlaydiganlar uchun (masalan, bitta oshxonadan "Bek Burger", "Osh Markazi" va "Lavash House" sotiladi; buyurtmalar Telegram, mobil ilova, agregator va kassadan keladi). Biznes egasi, menejer, kassir va oshpaz uchun.

Asosiy fikr: **oshxona bitta, navbat bitta, brend esa buyurtmada, yorliqda va hisobotda ko'rinadi.** "Tovuq tugadi" deb bir marta bossangiz, tovuq ishlatiladigan hamma taom (hamma brendda va hamma joyda) birdan yopiladi.

> **Muhim.** Brendsiz va masalliqsiz restoranda hech narsa o'zgarmaydi: menyu, narx, stop-list, oshxona ekrani va chek avvalgidek. Brend va masalliq faqat yangi imkoniyat qo'shadi. **Naqd va karta bilan to'lash, schyot, chek, smena, Z va qaytarish hech qachon to'xtamaydi.** Imkoniyat o'chsa ham brend qoidalari, filial o'chirgichi va to'xtatilgan masalliq amalda qoladi; masalliqni qayta ochish imkoniyatni so'ramaydi.

Boshqa qo'llanmalar:

- panel: [hamkor-panel.md](hamkor-panel.md) (menyu — [5-bo'lim](hamkor-panel.md#5-menyu), stop-list — [6-bo'lim](hamkor-panel.md#6-stop-list-va-qozon));
- oshxona ekrani: [oshxona-ekrani.md](oshxona-ekrani.md);
- kassa: [kassa.md](kassa.md);
- filial turini tanlash va imkoniyatlar: [ega-pos-sozlash.md](ega-pos-sozlash.md#filial-turi-birinchi-qadam);
- stiker va yorliq printeri: [fast-food.md](fast-food.md), [uskunalar.md](uskunalar.md).

## Mundarija

1. [Qaysi imkoniyat nimani yoqadi](#1-qaysi-imkoniyat-nimani-yoqadi)
2. [Brendlar: panelda sozlash](#2-brendlar-panelda-sozlash)
3. [Savdo yo'li narxi va ko'rinishi](#3-savdo-yoli-narxi-va-korinishi)
4. [Brend kassada](#4-brend-kassada)
5. [Brend oshxona ekranida](#5-brend-oshxona-ekranida)
6. [Brend stikerda, paket yorlig'ida va oshxona ekranida](#6-brend-stikerda-paket-yorligida-va-oshxona-ekranida)
7. [Masalliqlar va "Tovuq tugadi"](#7-masalliqlar-va-tovuq-tugadi)
8. [Qayerdan qancha tushum va komissiyalar](#8-qayerdan-qancha-tushum-va-komissiyalar)
9. [Muammolar va yechimlar](#9-muammolar-va-yechimlar)

## 1. Qaysi imkoniyat nimani yoqadi

Biznes egasi filial turini **Kassa sozlamalari** → **Filial turi** da tanlaydi ([ega-pos-sozlash.md](ega-pos-sozlash.md#filial-turi-birinchi-qadam)). "Dark kitchen" turida ikkala imkoniyat o'zi yoqiladi; boshqa filial turida ularni alohida yoqish mumkin.

| Imkoniyat (panelda nomi) | Nima qiladi | Tarif |
|---|---|---|
| **Ko'p brend** | brendlar, brend × savdo yo'li narxi va ko'rinishi, brend bo'yicha filial o'chirgichi, "Qayerdan qancha tushum" hisoboti | Pro |
| **Masalliq bo'yicha stop-list** | masalliq va "Tovuq tugadi" | Pro |

Tarifda yo'q imkoniyat yonida **"Asosiy tarifda bor"** kabi yozuv turadi ([hamkor-panel.md](hamkor-panel.md#tarif-va-tolov-sahifasi)).

## 2. Brendlar: panelda sozlash

**Qayerda:** chap menyuda **Brendlar**. Ruxsat: menyuni ko'rish (ko'rish), menyuni boshqarish (o'zgartirish).

### Brend qo'shish

1. **Brend qo'shish** ni bosing.
2. **Nomi** — mijoz ko'radigan nom ("Bek Burger").
3. **Qisqa kod** — 1 dan 8 gacha harf yoki raqam ("BB"). Oshxona ekranida, stikerda va yorliqda shu ko'rinadi. Kod restoranda takrorlanmaydi; katta harfga aylanadi.
4. **Rangi** — buyurtma va kassadagi brend belgisi shu rangda bo'ladi. Yozuv rangi (oq yoki qora) o'zi tanlanadi, o'qilishi qiyin bo'lmaydi.
5. **Logotip havolasi** — ixtiyoriy, `https://` bilan.
6. **Saqlash**.

### Taomlarni brendga o'tkazish

Brendlar sahifasidagi **Taomlar va brendlar** kartasida (qidiruv bilan) taomlarni belgilang, **Qaysi brendga** ni tanlang va **O'tkazish** ni bosing (bir martada 500 tagacha). Taom **bitta** brendga tegishli. Brendi yo'q taom **Asosiy brend**da qoladi: u oddiy taom, buyurtmada brend belgisi chiqmaydi.

### Brendni o'chirish yoki o'chirib qo'yish

- **Sotuvda** kalitini o'chirsangiz, brend taomlari **hamma joyda** yashirin bo'ladi.
- **O'chirish**: taomlari Asosiy brendga o'tadi. Allaqachon sotilgan buyurtmalardagi brend o'zgarmaydi (qator brendning sotilgan paytdagi nusxasini saqlaydi).

## 3. Savdo yo'li narxi va ko'rinishi

Brend kartasidagi **Qayerda va qanchadan sotiladi** tugmasi (kartada shuningdek **Tahrirlash**, **Filiallar** va **O'chirish**). Jadvalda har savdo yo'li uchun ikki narsa:

| Maydon | Ma'nosi |
|---|---|
| **Sotiladi** | O'chirsangiz, brend shu savdo yo'lida sotilmaydi (menyuda ko'rinmaydi, buyurtma qabul qilinmaydi). |
| **Narx farqi, %** | Brend taomlari shu yerda shuncha foiz qimmat yoki arzon (−90 dan +300 gacha). Masalan, agregatorda **+15**: 40 000 so'mlik taom 46 000 bo'ladi. Narx butun so'mga yaxlitlanadi. |

Savdo yo'llari: **Telegram**, **Mobil ilova**, **Zal (POS)**, **Olib ketish (POS)**, **Agregator**.

> Taomning **o'z savdo yo'li narxi** bo'lsa ([hamkor-panel.md](hamkor-panel.md#savdo-yoli-narxlari)), o'sha narx ustun: foiz undan keyin qo'llanmaydi.

**Filiallar** tugmasi: brendni ayrim filialda o'chirib qo'yish. O'chirilgan filialda brend taomlari stop-listdagidek hamma joyda yopiq bo'ladi, sababi "<brend> bu filialda o'chirilgan".

Narx va ko'rinish o'zgarsa, kassa va Telegram yangi narxni o'zi oladi.

## 4. Brend kassada

Katalogda brend bo'lsa, kassaning menyu panelida:

- **brend tugmalari**: **Hamma brend** va har brend (o'z rangi bilan). Brendni bossangiz faqat shu brend taomlari qoladi; kategoriya tanlovi bilan birga ishlaydi. Kategoriya tugmalari shu qatorning pastida.
- **"Tugadi" belgisi**: masalliq tugagani uchun yopilgan taomning tugmasida sababi chiqadi (masalan, **Tovuq tugadi**), oddiy "Tugadi" o'rniga. Bunday taomni sotib bo'lmaydi.
- **Cheklangan taom belgisi**: taom sotuvda, lekin muhim bo'lmagan masallig'i tugagan bo'lsa tugmada **Piyozsiz** kabi belgi turadi. Taomni sotish mumkin, kassir mijozga ayta oladi.
- **"Masalliq tugadi" tugmasi** (qidiruv yonida, faqat ruxsati bor kassirda) — [7-bo'lim](#7-masalliqlar-va-tovuq-tugadi).

Brendsiz restoranda bu tugmalar ko'rinmaydi.

## 5. Brend oshxona ekranida

Buyurtmada brendli qator bo'lsa, oshxona ekrani ([oshxona-ekrani.md](oshxona-ekrani.md)):

- **buyurtma sarlavhasida** har brendning qisqa kodi, brend rangida ("BB", "OM");
- **har taom qatorida**, nomdan oldin shu taomning brend kodi;
- bir navbatda hamma brend buyurtmasi birga turadi: oshpaz brend nomi bilan emas, kod va rangga qarab ajratadi.

Brendsiz buyurtmada hech narsa o'zgarmaydi.

### "Masalliq tugadi" (oshpaz)

Oshpazda **stop-list ruxsati** bo'lsa (`stoplist.manage`: menejer, biznes egasi yoki shu ruxsat berilgan oshpaz) va imkoniyat yoqiq bo'lsa, ekran tepasida (sarlavha tagida) masalliq lentasi chiqadi:

- chapda: **Hamma masalliq bor** yoki **Tugadi: Tovuq, Piyoz**;
- o'ngda: **Masalliq tugadi** tugmasi.

Tugmani bossangiz masalliqlar ro'yxati ochiladi (har birining tagida nechta taom yopilishi yozilgan):

1. Kerakli masalliq yonida **Tugadi** ni bosing.
2. Ixtiyoriy **sabab** yozing va muddatni tanlang: **Qo'lda ochilguncha**, **1 soat**, **3 soat** yoki **Bugun oxirigacha**. Muddat tugagach masalliq o'zi qayta ochiladi.
3. **Tugadi deb belgilash**.

Qayta ochish: ro'yxatda shu masalliq yonida **Qayta ochish**.

Ruxsat yoki imkoniyat yo'q bo'lsa lenta va tugma umuman ko'rinmaydi. Internet uzilsa masalliqni o'zgartirib bo'lmaydi (oddiy xabar chiqadi); ekran esa ishlayveradi.

## 6. Brend stikerda, paket yorlig'ida va oshxona ekranida

Kassa chop etganda qatorning brend kodi chiqadi (faqat brendli qatorda; brendsiz qator avvalgidek):

| Hujjat | Brend qayerda |
|---|---|
| **Stakan stikeri** | pastki qatorning o'ng chetida, teskari rangda: ` BB `. Chapda mijoz ismi yoki "Olib ketish". |
| **Paket yorlig'i** | "Olib ketish" qatorining o'ngida paketdagi brendlar: `BB OM`. |
| **Oshxona cheki** (sexga chiqadigan qog'oz) | sarlavha tagida **Brend: BB, OM**, har brendli taom oldida `[BB]`. |

Stiker va yorliq printeri sozlamasi o'zgarmaydi ([fast-food.md](fast-food.md)). 40×30 va 58×40 mm yorliqda kod har doim sig'adi.

## 7. Masalliqlar va "Tovuq tugadi"

### Masalliqni sozlash (panelda)

**Qayerda:** **Stop-list** → **Masalliqlar** yorlig'i.

1. **Masalliq qo'shish**: nomi ("Tovuq") va ixtiyoriy o'lchov birligi (faqat ko'rsatiladi). Nom restoranda takrorlanmaydi.
2. **Taomlar** tugmasi: shu masalliqni ishlatadigan taomlarni belgilang. Har taom yonida **Muhim** belgisi:
   - **Muhim** — masalliq tugasa taom **yopiladi**;
   - muhim emas — taom sotuvda qoladi, kassada faqat **"Tovuqsiz"** kabi belgi chiqadi.
3. Butun kategoriyani bog'lash ham mumkin (**Kategoriyani butunlay bog'lash**): kategoriya va pastki kategoriyalardagi hamma taom qo'shiladi.

Bu **retsept emas**: miqdor, ombor yoki tannarx yo'q. Faqat "bu taomga shu masalliq kerak".

### Masalliqni to'xtatish

Panelda masalliq qatoridagi **To'xtatish** yoki kassa va oshxona ekranidagi **Masalliq tugadi** ([4](#4-brend-kassada) va [5](#5-brend-oshxona-ekranida)-bo'limlar). Natija:

- masalliqqa **muhim** bog'langan hamma taom shu **filialda** bir vaqtda yopiladi: **hamma brendda va hamma joyda** (Telegram, mobil ilova, agregator, kassa);
- yopilgan taom yo'q: buyurtmaga qo'shib bo'lmaydi, kassada tugmasi "Tovuq tugadi" deydi, Telegram va ilovadan ham buyurtma qabul qilinmaydi;
- **sabab** bo'sh qolsa — "Tovuq tugadi" deb yoziladi;
- **qachongacha** berilsa, shu vaqtda o'zi ochiladi.

Masalliq oddiy stop-list yozuvi bo'lib saqlanadi, shuning uchun **Stop-list** sahifasida ham ko'rinadi.

### Qayta ochish

**Qayta ochish**: bog'langan taomlar sotuvga qaytadi. Ammo **taomning o'z stop-list yozuvi** bo'lsa (masalan, taom alohida to'xtatilgan), u yopiq qoladi: masalliq faqat o'zi yopgan taomlarni ochadi.

### Kim to'xtata oladi

`stoplist.manage` ruxsati borlar (menejer, biznes egasi), faqat **o'z filialida**. Panelda ro'yxatni menyuni ko'ruvchi ham ko'radi, to'xtatish uchun esa stop-list ruxsati kerak.

## 8. Qayerdan qancha tushum va komissiyalar

**Qayerda:** chap menyuda **Qayerdan qancha tushum**. Ruxsat: hisobotlarni ko'rish.

Davrni tanlang (bugun, 366 kungacha) va, kerak bo'lsa, filialni. Jadval **Qayerdan va qaysi brend** bo'yicha ustunlar:

| Ustun | Ma'nosi |
|---|---|
| **Buyurtmalar** | shu yo'ldan kelgan, shu brenddagi buyurtmalar soni (bir buyurtma har brendda bir marta sanaladi) |
| **Yalpi tushum** | buyurtma summasi + chegirma (yetkazish, xizmat va qadoq qatorlari bilan) |
| **Chegirmalar** | berilgan chegirma |
| **Qaytarishlar** | kassadan qaytarilgan pul |
| **Komissiya** | Yandex, Uzum va RIZQIM komissiyasi (pastda) |
| **Sof tushum** | yalpi − chegirma − qaytarish − komissiya |

Jadval tagida **Qayerdan kelgani bo'yicha**, **Brendlar bo'yicha** va **Jami** qatorlari bor. **Excel yuklab olish** uchta varaq beradi: "Qayerdan va qaysi brend", "Qayerdan kelgani bo'yicha", "Brendlar".

Qoidalar:

- hisobga **yetkazilgan** va keyin **qaytarilgan** buyurtmalar kiradi, joylashtirilgan kuni bo'yicha (restoran vaqti);
- **qaytarish** pul qaytarilgan kunga yoziladi: kecha sotilgan buyurtmaning puli bugun qaytarilsa, kechagi hisobot o'zgarmaydi, bugungi
  jadvalda faqat **Qaytarishlar** ustuni to'lgan qator chiqadi; qaytarilib **qayta to'langan** pul (masalan, to'lov turi
  xato tanlangan) qaytarish hisoblanmaydi, buyurtma bir marta sotuv bo'lib turadi;
- bir nechta brendli buyurtma brendlar qator summasi ulushida bo'linadi, brend qatorlari buyurtmaga aynan teng bo'ladi.

### Komissiyalar

**Qayerdan qancha tushum** sahifasi tepasidagi **Komissiyalar** tugmasi: har savdo yo'li uchun foiz (0 dan 100 gacha) va izoh. Agregator (Yandex, Uzum) o'z komissiyasini o'zi oladi: shu foizni kiriting. Bo'sh qolsa, buyurtmaning RIZQIM komissiyasi hisoblanadi ([hamkor-panel.md](hamkor-panel.md#11-hisobotlar-va-csv)). Komissiya = foiz × buyurtmaning to'lanadigan summasi; Telegram va mobil ilovada foiz qo'ysangiz ham RIZQIM haqiqatda olgan komissiya ko'rinadi (u taomdan, yetkazish haqisiz olinadi); foizingiz faqat komissiyasi yozilmagan eski buyurtmaga, yetkazish haqisiz summadan hisoblanadi.

**Misol.** Agregatorda bitta buyurtma: yalpi 1 000 000, chegirma 50 000, to'lanadigan summa 950 000. Qaytarish yo'q. Komissiya 15%: 950 000 × 0,15 = 142 500. Sof tushum = 1 000 000 − 50 000 − 0 − 142 500 = **807 500** so'm.

> **Buxgalter uchun.** Bu boshqaruv hisoboti: soliq hisobi emas. Fiskal chek va soliq hisobi avvalgidek schyot summasi bo'yicha. Agregator bilan hisob-kitobni (komissiya foizi, to'lov muddati) u bilan tuzilgan shartnoma bo'yicha tekshiring.

## 9. Muammolar va yechimlar

| Muammo | Sabab va yechim |
|---|---|
| Panelda **Brendlar** yo'q | Imkoniyat yoqilmagan yoki tarifda yo'q. **Kassa sozlamalari** → **Filial turi**da "Ko'p brend" ni tekshiring. |
| Kassada brend tugmalari yo'q | Menyuda brend yo'q (taomlar Asosiy brendda) yoki brend shu savdo yo'lida o'chirilgan. |
| Brend taomlari Telegramda ko'rinmaydi | Brend kartasida **Qayerda va qanchadan sotiladi** oynasida Telegram "Sotiladi" o'chiq yoki brend shu filialda o'chirilgan. |
| Oshxona ekranida **Masalliq tugadi** tugmasi yo'q | Oshpazda stop-list ruxsati yo'q, imkoniyat o'chiq yoki ilova eski versiyada. Menejerdan ruxsat so'rang. |
| "Tovuq tugadi" bosildi, lekin bitta taom yopilmadi | Masalliqqa bu taom **muhim** deb bog'lanmagan (faqat belgilangan). **Taomlar** tugmasida **Muhim** ni yoqing. |
| Masalliqni qayta ochdim, taom hamon yopiq | Taomning o'z stop-list yozuvi bor: **Stop-list** sahifasida uni alohida oching. |
| Stikerda brend kodi yo'q | Qator brendsiz (Asosiy brend) yoki eski kassa versiyasi. |
| Qayerdan qancha tushumda komissiya 0 | Shu savdo yo'li uchun foiz kiritilmagan va buyurtmada RIZQIM komissiyasi yo'q. **Komissiyalar** da foizni kiriting. |
