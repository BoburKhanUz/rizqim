# Kassa: kassir uchun qo'llanma

Kassa — Android planshet, Sunmi qurilma yoki Windows monoblokdagi ilova. Unda zal xaritasi, buyurtma olish, schyot,
to'lov, fiskal chek, bron, nasiya va smena bor. Kassir shu ilovada kun bo'yi ishlaydi.

Telefondagi ofitsiant ilovasi — [ofitsiant qo'llanmasida](ofitsiant.md). Oshxona plansheti — [oshxona ekrani
qo'llanmasida](oshxona-ekrani.md). Boshlang'ich sozlash (zal xaritasi, tariflar, printerlar, MXIK) biznes egasi uchun:
[ega-pos-sozlash.md](ega-pos-sozlash.md).

To'yxona va banketda (tadbirlar: zaklad, oraliq to'lov, yakuniy hisob) — [toyxona.md](toyxona.md). Dark kitchen'da (brend belgilari,
"Tovuq tugadi", "Masalliq tugadi" tugmasi) — [dark-kitchen.md](dark-kitchen.md#4-brend-kassada).

## Mundarija

1. [Kassani ulash](#1-kassani-ulash-bir-marta)
2. [PIN bilan kirish va menejer tasdig'i](#2-pin-bilan-kirish-va-menejer-tasdigi)
3. [Ekran qanday tuzilgan](#3-ekran-qanday-tuzilgan)
4. [Smenani ochish](#4-smenani-ochish)
5. [Zal xaritasi va holatlar](#5-zal-xaritasi-va-holatlar)
6. [Buyurtma ochish: stol, xona, tez kassa](#6-buyurtma-ochish-stol-xona-tez-kassa)
7. [Taom qo'shish](#7-taom-qoshish)
8. [Oshxonaga yuborish va "Berildi"](#8-oshxonaga-yuborish-va-berildi)
9. [O'chirish va menejer tasdig'i](#9-ochirish-va-menejer-tasdigi)
10. [Ko'chirish va birlashtirish](#10-kochirish-va-birlashtirish)
11. [Schyot, chegirma va hisobni bo'lish](#11-schyot-chegirma-va-hisobni-bolish)
12. [To'lov turlari](#12-tolov-turlari)
13. [Fiskal chek va "Fiskal chek kutilmoqda"](#13-fiskal-chek-va-fiskal-chek-kutilmoqda)
14. [Pulni qaytarish](#14-pulni-qaytarish)
15. [Bron, zaklad va "Keldi"](#15-bron-zaklad-va-keldi)
16. [Nasiya va qarz to'lovi](#16-nasiya-va-qarz-tolovi)
17. [Onlayn buyurtmalarni qabul qilish](#17-onlayn-buyurtmalarni-qabul-qilish)
18. [Kirim-chiqim, X va Z hisobot](#18-kirim-chiqim-x-va-z-hisobot)
19. [Printer sozlamalari](#19-printer-sozlamalari)
20. [Internet uzilsa](#20-internet-uzilsa)
21. [Muammolar va yechimlar](#21-muammolar-va-yechimlar)
22. [Klaviatura tugmalari](#22-klaviatura-tugmalari)

## 1. Kassani ulash (bir marta)

Buni biznes egasi yoki menejer bir marta qiladi. Keyin kassa ulangan holda qoladi.

**Panelda (kompyuterda):**

1. [Hamkor paneli](hamkor-panel.md)ga kiring.
2. **Sozlamalar** → **Qurilmalar** → **Ulash kodini yaratish**.
3. **Turi**: **Kassa (POS)**. **Filial**ni tanlang. **Nomi**: masalan, "Kassa 1".
4. **Kod yaratish** ni bosing. `ABCD-EFGH` ko'rinishidagi kod chiqadi. U **10 daqiqa** amal qiladi va **bir marta** ishlaydi.

**Kassada:**

1. Ilovani oching. **Kassani ulash** ekrani chiqadi.
2. **Ulash kodi** maydoniga kodni yozing. Chiziqcha shart emas, kichik harf ham bo'ladi.
3. **Ulash** ni bosing.

Kod xato yoki eskirgan bo'lsa, panelda **Yangi kod** yarating.

### Linuxda kalitlar ombori

Kassa Linux kompyuterda ishlasa (asosan sinov uchun), ulanish kodi parollar omborida saqlanadi: `gnome-keyring` yoki KWallet
(`libsecret` orqali). Ombor ishlab turmasa, kassa ulanadi va ishlaydi, lekin yopib-ochilganda ulanishni eslab qola olmaydi va
yana kod so'raydi. Bunday paytda ekranda sababi yoziladi: ulash ekranida «Saqlangan ulanishni o'qib bo'lmadi», PIN ekranida
«Ulanish bu qurilmada saqlanmadi». Yechim: `sudo apt install gnome-keyring libsecret-1-0`, kompyuterga oddiy foydalanuvchi
sifatida kiring (ombor shu kirishda ochiladi) va kassani qayta ulang. Eski kod 10 daqiqada eskiradi: panelda yangi kod yarating. Android va Windows'da ombor tizimning o'zida bor, qo'shimcha o'rnatish kerak emas.

Kassani uzish (boshqa joyga o'tkazish yoki sotishdan oldin) — faqat menejer yoki biznes egasi: tepadagi **Xodim menyusi** →
**Kassani uzish** → **Uzish**. Eng ishonchli yo'l — panelda **Sozlamalar** → **Qurilmalar** → qurilma qatoridagi
**O'chirish**. Kassir buni qila olmaydi.

## 2. PIN bilan kirish va menejer tasdig'i

PIN'ni biznes egasi yoki menejer panelda o'rnatadi: **Xodimlar** → xodim qatori → kalit belgisi
([panel qo'llanmasi](hamkor-panel.md#pin-kod-oshxona-ekrani-va-kassa-uchun)). PIN — 4 dan 6 gacha raqam.

Kirish:

1. **Kim ishlaydi?** ekranida ismingizni bosing. Kassirlar ro'yxatda birinchi turadi.
2. PIN'ni tering. 4 raqamdan keyin ✓ ni bosing; 6 raqam bo'lsa o'zi yuboriladi.
3. Zal xaritasi ochiladi.

Boshqa odam ishlasa: tepadagi qulf tugmasini (yoki **Xodim menyusi** → **Ekranni qulflash**) bosing, u o'z ismini tanlab PIN teradi. PIN ekranida **Boshqa xodim** tugmasi ismlar ro'yxatiga qaytaradi.

Muammolar:

- **PIN noto'g'ri** — qayta tering. Ko'p xato qilsangiz, klaviatura vaqtincha o'chadi va sanoq chiqadi. Kuting.
- **PIN o'rnatilgan xodim yo'q** — panelda **Xodimlar** bo'limidan sizga PIN o'rnatishlarini so'rang, so'ng **Yangilash** ni bosing.
- Ismingiz ro'yxatda yo'q — sizga PIN qo'yilmagan yoki siz boshqa filial xodimisiz.

**Ekran qulfi.** Filial sozlamasidagi vaqt (standart 5 daqiqa) davomida ekranga tegilmasa, kassa PIN ekraniga qaytadi.
Ochiq oynalar yopiladi, lekin saqlanmagan yangi taomlar yo'qolishi mumkin: ularni oldin **Saqlash** yoki **Yuborish** bilan
saqlang. Qulf tugmasi (qulf belgisi) tepada: ketayotganda uni bosing.

### Menejer tasdig'i

Ba'zi amallar uchun kassirda ruxsat yo'q. Shunda ekranda **Menejer tasdig'i** oynasi chiqadi:

1. **Kim tasdiqlaydi? Ismni tanlang.** — menejer yoki biznes egasi ismini bosadi.
2. Menejer **o'z PIN'ini** teradi.
3. Amal bajariladi.

Tasdiq bir marta ishlaydi, faqat shu amal va shu kassa uchun, qisqa vaqt (taxminan 1 daqiqa). Jurnalga ikkalangiz ham yoziladi:
kim so'radi va kim tasdiqladi. Menejer PIN'i o'rnatilmagan bo'lsa: "PIN qo'yilgan menejer yo'q" — biznes egasiga ayting.

Tasdiq kerak bo'ladigan va kerak bo'lmaydigan amallar (egasi 24.10.2026 da shunday belgiladi):

| Amal | Kassirda |
|---|---|
| Oshxonaga yuborilgan taomni o'chirish | menejer tasdig'i |
| Schyot chiqqandan keyin taom o'chirish | menejer tasdig'i |
| Butun buyurtmani bekor qilish (to'liq qaytarilgan yopiq buyurtmani ham) | menejer tasdig'i |
| **Chegirma** biznes egasi belgilagan foizgacha (standart 10%) | **o'zingiz**, menejersiz |
| **Chegirma** undan ko'p, yoki schyot chiqqandan keyin | menejer tasdig'i |
| Xona puli, xizmat haqi, joy puli yoki minimal summa farqini olib tashlash | menejer tasdig'i |
| Schyotning nusxasini qayta chiqarish (**NUSXA**) | **o'zingiz**, menejersiz |
| Kassaga kirim | **o'zingiz**, menejersiz |
| Kassadan chiqim (sabab bilan) | **o'zingiz**, menejersiz; katta chiqim haqida biznes egasiga xabar boradi |
| Pulni qaytarish, to'lov turini o'zgartirish | menejer tasdig'i |
| Kassadan naqd **choy pulini** ofitsiantga berish (**Choy pulini berish**) | menejer tasdig'i (choy pulini boshqarish ruxsati bo'lmasa) |
| Choy pulini buyurtmaning ofitsiantidan **boshqa** xodimga yozish (to'lov oynasida) | menejer tasdig'i |
| Nasiyaga yopish | **doim** menejer tasdig'i |
| Bron zakladini qaytarish yoki ushlab qolish | menejer tasdig'i |
| Smenani majburan yopish | menejer tasdig'i |
| Onlayn buyurtmani rad etish | menejer tasdig'i |

Menejer yoki biznes egasi o'zi kirgan bo'lsa, ko'p hollarda tasdiq so'ralmaydi. Biznes egasi ruxsatlarni o'zgartirgan bo'lsa, ro'yxat boshqacha
bo'lishi mumkin.

## 3. Ekran qanday tuzilgan

**Chapda bo'limlar** (lavozimingizga qarab ba'zilari ko'rinmaydi):

| Bo'lim | Nima uchun |
|---|---|
| **Zal** | Zal xaritasi, buyurtma ochish, **Tez kassa** |
| **Navbat** | Onlayn buyurtmalar, "Fiskal chek kutilmoqda", ochiq va bugun yopilgan buyurtmalar |
| **Bronlar** | Bron taqvimi, zaklad, "Keldi" |
| **Nasiya** | Qarzdorlar va qarz to'lovi |
| **Smena** | Smenani ochish, kirim-chiqim, X va Z |
| **Sozlamalar** | Printerlar, ovoz, qurilma ma'lumoti |

**Tepada:** restoran va filial nomi; **Smena ochiq** / **Smena yopiq** belgisi (bossangiz — Smena bo'limi); aloqa belgisi;
xodim menyusi; qulf tugmasi.

Aloqa belgisi:

- **Jonli** — yangiliklar darhol keladi.
- **Ulanmoqda** / **Qayta ulanmoqda** — ulanishga harakat qilmoqda.
- **Har 15 soniyada** — jonli ulanish yo'q, ekran har 15 soniyada o'zi yangilanadi. Ishlash mumkin.
- **Server javob bermayapti** — internet yoki server yo'q (qarang: [Internet uzilsa](#20-internet-uzilsa)).

### Tarif qulflari va to'lanmagan hisob-faktura

Restoran tarifi (Start, Asosiy, Pro) ba'zi imkoniyatlarni o'z ichiga olmasligi mumkin. Bunday imkoniyatning **yangi yozuvi** kassada
o'chiq turadi va yonida **Asosiy tarifda bor** (yoki **Pro tarifda bor**) yozuvi chiqadi:

| Qayerda | Nima o'chiq | Nima ishlayveradi |
|---|---|---|
| **Bronlar** | **Yangi bron** va bo'sh katakni bosib bron qo'shish | taqvim, mavjud bronlar, **Keldi**, tasdiqlash, bekor qilish |
| Bron sahifasida **Zaklad** | **Zaklad olish** | olingan zaklad, uni qaytarish, ushlab qolish va schyotga ayirish |
| **Nasiya** va to'lov oynasi | **Yangi hisob**, **Yangi hisob ochish** | mavjud hisoblar, ko'chirma, **Qarz to'lovi**, schyotni mavjud hisobga nasiyaga yozish |
| Buyurtmadagi **Xizmat haqi** | olib tashlangan xizmat haqini **Qaytarish** | xizmat haqini **Olib tashlash**, schyot va to'lov |

**Hech qachon o'chmaydi:** to'lov qabul qilish, schyot tuzish va yopish, chek (fiskal ham), smena, kirim-chiqim, X va Z,
pulni qaytarish va internetsiz rejim. Tarif yoki qarz kassani to'xtatmaydi.

Tarif biznes egasi to'lov qilgach yoki tarifni almashtirgach o'zgaradi. Kassa buni o'zi bilib oladi (taxminan 10 daqiqada) yoki qayta
kirganingizda. Tugma o'chiq tursa-yu, biznes egasi "tarifda bor" desa — ekranni qulflab, PIN bilan qayta kiring.

Agar restoran **hisob-fakturani to'lamagan** bo'lsa, kassaning tepasida rangli lenta chiqadi:

- **To'lov muddati o'tdi — 4 kundan keyin sozlamalar yopiladi** (sariq) — hisob-faktura muddati o'tgan, hali hammasi ishlaydi.
  Lentada hisob-faktura raqami va qoldiq summa yoziladi.
- **Sozlamalar yopiq — to'lov qiling** (qizil) — muddatdan 7 kun o'tgan: yangi sozlamalar va tarifdan ortiq imkoniyatlar
  yopiladi. **Kassa baribir to'lov qabul qiladi, chek chiqaradi, smena va qaytarishni bajaradi.**

To'lovni kassir emas, **biznes egasi** qiladi: hamkor panelida **Tarif va to'lov**. To'lov tushishi bilan lenta o'zi yo'qoladi. Lenta
uchun siz hech narsa qilmaysiz: ishlashda davom eting va biznes egasiga ayting.

## 4. Smenani ochish

Smena ochiq bo'lmasa, to'lov qabul qilib bo'lmaydi. Smenani ish boshlashdan oldin oching.

1. **Smena** bo'limini oching (yoki tepadagi **Smena yopiq** belgisini bosing).
2. Tepada **Oxirgi yopishda sanalgan** summa turadi: shu kassa oxirgi marta yopilganda qancha sanalgan. Kassadagi pulni o'zingiz sanang
   va **Kassadagi boshlang'ich naqd** maydoniga yozing.
3. Summa oxirgi sanoqdan farq qilsa, sababini tanlang: **Restoran egasiga berildi**, **Maydalash puli keltirildi** yoki **Boshqa** (izohga nima
   bo'lganini yozing). Sababini bilmasangiz, tugmani yana bir marta bosing: smena baribir ochiladi, hisobotda "sababi ko'rsatilmagan" bo'ladi.
4. Kerak bo'lsa **Izoh** yozing.
5. **Smenani ochish** ni bosing. "Smena ochildi." chiqadi.

Farq smenani ochishga hech qachon to'sqinlik qilmaydi. Biznes egasi uni sababi bilan Z xabarida, kechki hisobotda va panelda ko'radi. Kutilgan
naqd siz yozgan summadan boshlanadi: oldingi farq bugungi kamomadga qo'shilmaydi.

Bitta kassada bir vaqtda bitta smena ochiq bo'ladi. Boshlang'ich naqdni to'g'ri yozing: kun oxirida Z hisobot shu summaga tayanadi.

**Summani xato yozdingizmi?** Smena ochiq ekan, **Smena** sahifasida, **Naqd pul hisobi** ostida
**Boshlang'ich naqdni tuzatish** ni bosing, to'g'ri summani yozing,
menejer PIN'i bilan tasdiqlaydi. Eski va yangi summa, kim tasdiqlagani jurnalda qoladi. Smena yopilgach tuzatib bo'lmaydi.

**Internet yo'q bo'lsa** smena ochilmaydi va boshlang'ich naqd tuzatilmaydi (internet tiklangach). Lekin kassa oxirgi sanoqni eslab qoladi
va uni "Serverdan olinmadi: bu kassa eslab qolgan oxirgi sanoq" deb ko'rsatadi: pulni solishtirib turishingiz mumkin.

## 5. Zal xaritasi va holatlar

**Zal** — kassaning bosh ekrani. Tepada zallar (**Asosiy zal · 3/4** — 4 joydan 3 tasi band). Yopiq mavsumiy zal
"(yopiq)" deb yoziladi. Tanlangan zalning xonalari, tapchanlari va stollari xaritada ko'rinadi. Xarita chizilmagan bo'lsa,
joylar katakchalar bo'lib teriladi.

Joyning holati rang, belgi va yozuv bilan ko'rsatiladi:

| Holat | Ma'nosi |
|---|---|
| **Bo'sh** | Buyurtma yo'q, yaqin soatda bron ham yo'q |
| **Band** | Ochiq buyurtma bor |
| **Bron** | Bron bor, mehmonlar hali kelmagan (bron boshlanishiga bir soat qolganda) |
| **Schyot chiqdi** | Schyot chiqarilgan, mehmonlar to'lamoqda |
| **Uzoq ochiq** | Xona belgilangan soatdan uzoq ochiq (standart 6 soat). Biznes egasiga ham xabar boradi |
| **Yopiq** | Joy vaqtincha o'chirilgan |

Kartochkada qo'shimcha belgilar bor: necha soat ochiqligi, mehmonlar soni (yoki `mehmonlar/o'rinlar`), ofitsiant ismi, summa,
bron vaqti. Ofitsiant schyot so'ragan bo'lsa, **Schyot so'raldi** belgisi chiqadi. Xarita o'zi darhol yangilanadi; **Yangilash**
tugmasi bilan ham yangilash mumkin.

**O'ngda** — stolsiz va olib ketish buyurtmalari (**Stolsiz va olib ketish**) va **Tez kassa** tugmasi.

Joyni bosganda:

- **Bo'sh joy** — yangi buyurtma ochish oynasi.
- **Band joy** — uning buyurtmasi ochiladi. Tapchan yoki stolda bir nechta buyurtma bo'lsa, ro'yxat chiqadi: kerakli buyurtmani
  tanlang yoki **Yangi buyurtma**ni bosing. Joyni uzoq bosish ham shu ro'yxatni ochadi. **Xonada** doim bitta buyurtma bo'ladi.
- **Bron kutilayotgan joy** — ogohlantirish chiqadi (qarang: [Bronsiz stol va bron](#bronsiz-stol-xona-va-oldindan-buyurtma)).

"Zal yo'q" yozuvi chiqsa, panelda zal hali qo'shilmagan ([biznes egasi qo'llanmasi](ega-pos-sozlash.md#2-zal-xaritasi)). Shu paytgacha **Tez kassa** ishlaydi.

## 6. Buyurtma ochish: stol, xona, tez kassa

### Bronsiz stol, xona va oldindan buyurtma

Choyxonada uch xil holat bor. Kassada ular shunday:

| Holat | Qanday qilinadi |
|---|---|
| **Bronsiz stol yoki tapchan** (kunduz, ochiq zona, porsiya osh) | Xaritadan bo'sh joyni bosing → mehmonlar soni → **Ochish**. Xona puli odatda yo'q |
| **Xona (kabinka)** — kechqurun 4–6 soat | Xuddi shunday. Xona puli tarif bo'yicha o'zi qo'shiladi. Bron bo'lsa — quyidagini ko'ring |
| **Bron bo'yicha kelgan mehmonlar** | **Bronlar** bo'limida bronni oching → **Keldi** ([15-bo'lim](#15-bron-zaklad-va-keldi)) |
| **Oldindan buyurtma** (nahor oshi, N kg osh, set) | Bron sahifasida oldindan buyurtma qatorlari qo'shiladi; mehmon kelganda **Keldi** ularni xona hisobiga o'tkazadi |
| **Olib ketish yoki stolsiz** | **Tez kassa** |

### Joyni ochish

1. Bo'sh joyni bosing. **«Xona 3»: yangi buyurtma** oynasi chiqadi.
2. **Mehmonlar soni**ni tanlang (xonada kamida 1).
3. **Ofitsiant**ni tanlang yoki **Ofitsiantsiz** qoldiring. Ofitsiantni tanlasangiz, buyurtma o'sha ofitsiantga biriktiriladi.
4. **Ochish**.

Joyda bron kutilayotgan bo'lsa, oynada sariq xabar chiqadi: "Bron kutilmoqda: 19:00, 8 kishi, Aziz (+998…)". Mehmonlar shu bron
bo'yicha kelgan bo'lsa, **Bronlar** tugmasini bosib, u yerda **Keldi** ni bosing: shunda zaklad va oldindan buyurtma buyurtmaga
bog'lanadi. Bron bo'yicha bo'lmagan guruh bo'lsa, oddiy tarzda **Ochish** ni bosing.

Xona ochilganda xona puli (tarif bo'yicha, bugungi kun turiga qarab: ish kuni, dam olish yoki bayram) buyurtmaga o'zi qo'shiladi.
Choy-non qoidasi bo'lsa, har mehmonga choy va non ham o'zi qo'shiladi ([biznes egasi qo'llanmasi](ega-pos-sozlash.md#5-choy-non-qoidasi)).

### Tez kassa

Osh markazi, somsaxona, stolovaya kabi joylarda kassa tez kassadan boshlanadi (avval to'lov, raqamli talon, "Tayyor" va
"Berildi"): bu haqda alohida qo'llanma — [tez-kassa.md](tez-kassa.md). Choyxonada tez kassa stolsiz sotuv uchun
(olib ketish yoki zalda stolsiz):

1. **Zal** da **Tez kassa** ni bosing.
2. Tepada tanlang: **Olib ketish** yoki **Zalda, stolsiz**.
3. Taom qo'shing, **Yuborish** yoki **Saqlash** ni bosing. Buyurtma shundan keyin ochiladi. Bo'sh buyurtma qolmaydi.

**Kafe: stolga olib kelish.** Filialda **Stolga olib kelish** imkoniyati yoqilgan bo'lsa, tez kassada savat tagida, **Jami** tepasida **Stol raqami**
maydoni bor ("Tablichka raqami (ixtiyoriy)", 20 belgigacha): mehmon oldindan to'laydi, taom shu raqamli stolga olib boriladi. Raqamni
**to'lashdan oldin** yozasiz; to'langandan keyin u ekranda **Stol 12** bo'lib turadi va kassa ekranidan o'zgartirilmaydi. Raqam talonda
(**Stol 12**, "Taomingiz 12-stolga olib kelinadi."), schyotda, oshxona ekrani va oshxona chekida chiqadi ([restoran.md](restoran.md#8-kafe-stolga-olib-kelish)).

## 7. Taom qo'shish

Buyurtma ekrani ikki qismdan iborat: **chapda menyu**, **o'ngda buyurtma**. Tor ekranda tepada **Menyu** va **Buyurtma (N)**
yorliqlari bor.

### Menyu

- **Qidiruv** — nomi bo'yicha.
- **Tez-tez** — shu kassada ko'p qo'shiladigan taomlar.
- **Kategoriyalar** — katta tugmalar. Tugmada narx, qozon qoldig'i ko'rinadi. **Tugadi** yoki **Stop-listda** yozilgan taomni tanlab bo'lmaydi.

### Taomni qo'shish

Taomni bosing — u **yangi taomlar**ga tushadi. Bir xil taomni yana bossangiz, soni oshadi. Oshxonaga bir yo'la yuborilgan
taomlar bitta guruh bo'ladi: 1-yuborish, 2-yuborish (choy → salat va six → osh → yana choy). Har guruh tepasida yuborish raqami,
vaqt va kim qo'shgani yoziladi.

| Taom turi | Nima bo'ladi |
|---|---|
| Donali (porsiya, choynak) | Bosish — 1 ta qo'shiladi |
| **Kg bilan** (osh, qozon kabob) | Raqam klaviaturasi chiqadi: `0.5`, `0.7`, `0.75`, `1`, `2` tez tugmalari yoki o'zingiz yozasiz. Menyudagi qadam va eng kam miqdor tekshiriladi |
| **Turlari bor** (masalan, "1 kg", "0.5 kg") | Avval turini tanlaysiz |
| **Qo'shimchali** (qazi, go'sht, bedana tuxumi) | Qo'shimchalar oynasi chiqadi. Majburiy guruhni tanlamaguncha **Qo'shish** ishlamaydi |

Kg taomda turining nomiga qarang: "kg (guruch)" — guruch vazni, "kg (tayyor)" — tayyor osh vazni. Bu schyotda va chekda ham
yoziladi.

### Kombo, tez tanlov, qadoq va olib ketish vaqti (fast food, qahvaxona)

Fast food va qahvaxona formatida qo'shimcha imkoniyatlar bor; hammasi [fast-food.md](fast-food.md) da.

- **Kombo** (lavash + ichimlik + sous bitta narxda): kombo tugmasini bosing, oynada standart tanlovlar belgilangan turadi — **Qo'shish**
  bilan savatga tushadi. Chekda bitta qator, tagida tarkibi narxsiz ([4-bo'lim](fast-food.md#4-kassada-kombo)).
- **Hajm bir bosishda**: tugma yonidagi chiplar yoki hajm tanlagichi ([5-bo'lim](fast-food.md#5-tez-qoshimchalar-hajm-bir-bosishda)).
- **Stiker va paket yorlig'i**: ichimlik stakaniga va olib ketish paketiga chiqadi; chiqmasa to'lov baribir o'tadi
  ([6-bo'lim](fast-food.md#6-stiker-va-yorliq-printeri)).
- **Qadoq**: olib ketish buyurtmasida alohida qator; mijoz o'z paketini olib kelsa **Olib tashlash** (sabab bilan), xato bo'lsa
  **Qaytarish** ([7-bo'lim](fast-food.md#7-qadoq-qoidalari)). Internetsiz qatorlar ko'rinadi, olib tashlash o'chiq.
- **Olib ketish vaqti** (mijoz "18:30 da olaman" desa): olib ketish buyurtmasiga vaqt tanlanadi; talonda **Olib ketish: 13:30**
  ([8-bo'lim](fast-food.md#8-oldindan-buyurtma-olib-ketish-vaqti)). Bu bronning **Oldindan buyurtma** (osh, qozon kabob) bo'limidan
  boshqa narsa.

<!-- TEKSHIRILMAGAN: kassa ilovasidagi bu tugmalar va oynalar hozir tayyorlanmoqda (stage B, M1); nomlari ilova tayyor bo'lgach
tekshirilsin. -->

### Uzoq bosish: izoh, mehmon, ushlab turish

Taomni **uzoq bosing** yoki yangi taomlar ichidagi qatorni bosing. Oyna ochiladi:

- **Miqdor** (kg uchun **Klaviatura**).
- **Qo'shimchalar**.
- **Izoh** — masalan "piyozsiz". Tayyor iboralar bor.
- **Mehmon (o'rin)** — qaysi mehmonniki (**Umumiy**, 1, 2 ...). Hisobni mehmon bo'yicha bo'lishda kerak.
- **Oshxonaga**: **Hammasi bilan**, **Hozir** yoki **Ushlab turish**.

**Olib tashlash** — qatorni buyurtmadan olib tashlaydi (hali yuborilmagan bo'lsa).

### Choy va non

Buyurtma o'ngida, tepada **Choy-non:** tugmalari bor. Bir bosish — choy yoki non yangi taomlarga tushadi. Ular odatda
oshxonaga oshxona cheki chiqarmay beriladi, shuning uchun hisobsiz qolib ketmasin: har safar choy va nonni buyurtmaga qo'shishni unutmang.

Biznes egasi **choy-non qoidasini** yoqqan bo'lsa, buyurtma ochilganda va mehmon qo'shilganda har mehmonga choy va non **o'zi**
qo'shiladi. Mehmon kamaysa, qatorlar o'zi olib tashlanmaydi. Mehmonlar sonini o'zgartirish: tepadagi **N mehmon** tugmasi.

### Ushlab turish

Taomni hozir oshxonaga yubormasdan keyinroq yuborish kerak bo'lsa (masalan, mehmonlar choy ichib bo'lgach osh):

- Yangi taomlar tagidagi **Oshxonaga: Hozir / Ushlab turish** dan **Ushlab turish**ni tanlang. Yuborish tugmasi **Saqlash (ushlab)** bo'ladi.
- Ushlab turilgan taomlar sariq chiziqda turadi: **Ushlab turilgan: 3 ta taom**. Vaqti kelganda **Hozir yuborish** ni bosing.
- Alohida taomni yuborish: qatorni bosing → **Hozir oshxonaga yuborish**.

Muddatli oldindan buyurtma qatorlari (bron orqali) ham ushlab turilgan bo'ladi. Oshxona ularni muddatidan oldin o'z navbatida ko'radi.

### Tezlik

Ochiq buyurtmaga 3 ta taom qo'shib yuborish — 4 ta bosish. Kg taom bilan — 6 ta.

## 8. Oshxonaga yuborish va "Berildi"

Pastda ikki tugma:

- **Saqlash** — taomlar buyurtmada saqlanadi, oshxonaga **yuborilmaydi**.
- **Yuborish (N)** — yangi taomlar saqlanadi va oshxonaga yuboriladi.

Yuborganda taomlar **sexlar** bo'yicha bo'linadi (osh, mangal, salat va bar, choy). Har sexning printeriga oshxona cheki chiqadi
va/yoki oshxona ekraniga tushadi. Oshxona chekida: buyurtma yoki stol raqami, ofitsiant, vaqt, taomlar, qo'shimchalar, izohlar.
Pastda "Oshxonaga yuborildi" xabari chiqadi.

Oshxona cheki chop etilmasa, tepada **Oshxona cheki chop etilmadi** lentasi chiqadi: **Qayta urinish** ni bosing. Sotuv to'xtamaydi, lekin oshxona
buyurtmani bilmaydi — printerni tekshiring ([19-bo'lim](#19-printer-sozlamalari)) yoki oshxonaga og'zaki ayting.

**Ofitsiant va onlayn buyurtmalar oshxona cheki** ham kassadan o'zi chiqadi: printer ulangan kassadan yoki filialning **chop etuvchi**
kassasidan, ekran qulflangan bo'lsa ham. Boshqa joyda o'chirilgan taomga **O'CHIRILDI**, boshqa stolga ko'chirilgan buyurtmaga
**STOL O'ZGARDI**, boshqa stolga ko'chirilgan bitta taomga **KO'CHIRILDI** oshxona cheki chiqadi (qaytadan pishirilmaydi).

Tepada **"Oshxona cheki chiqmadi (N)"** lentasi — oshxona cheki o'z vaqtida chiqmagan: kassa o'chiq yoki internetsiz turgan, oshxona cheki
20 daqiqadan eskirgan (vaqtiga buyurtmada — olib ketish vaqtidan 20 daqiqa o'tgan), yoki uni chiqaradigan boshqa kassa javob bermayapti. Har qatorda vaqt, buyurtma, joy va sex yozilgan.
**"«Kassa 1» olgan, chiqqani noma'lum"** — boshqa kassa oshxona chekini olgan-u, chiqdi demagan: avval oshxonadan so'rang, bo'lmasa taom ikki marta
pishadi.


- **Chiqarish** — oshxona cheki hozirgi tarkibi bilan shu kassadan chiqadi (bu tugma shu kassada sexning printeri bo'lsagina bor).
- **Yopish** — oshxona biladi, oshxona cheki kerak emas.

**"… ekran ham, printer ham yo'q"** lentasi — o'sha sexga buyurtma hech qayerdan bormaydi: o'zingiz ayting va biznes egasiga xabar bering.
**"Sexi ko'rsatilmagan taomlar…"** ham shu: biznes egasi hali sexga biriktirmagan taomlar.

**Qator holatlari** (har taom yonida belgi):

| Holat | Ma'nosi |
|---|---|
| **Yuborilmagan** | Buyurtmada, oshxona hali bilmaydi |
| **Ushlab turiladi** | Keyinroq yuboriladi |
| **Oshxonada** | Yuborildi, pishyapti |
| **Tayyor** | Oshpaz "tayyor" deb belgiladi, olib borish kerak |
| **Berildi** | Mehmonga berildi |
| **O'chirilgan** | Sabab bilan o'chirilgan |

**Berildi.** Taom mehmonga olib borilgach, qatorni bosing → **Berildi**. Choy kabi ekransiz sexdan keladigan taomni ham shunday
belgilaysiz. Odatda buni ofitsiant telefonda qiladi.

**Kurslar (restoran).** Qatorga kurs (1–9) ofitsiant ilovasida qo'yiladi (kassadagi qator oynasida kurs tanlash yo'q). Kurslari bor
buyurtmani kassada ochsangiz, buyurtma ro'yxati tagida **kurslar paneli** turadi: har kurs holati bilan (**1-kurs: Oshxonada**,
**2-kurs: Kutmoqda** ...) va keyingi kurs uchun **2-kursni yuborish** tugmasi. Keyingi kurs oddiy **Yuborish** bilan oshxonaga
**ketmaydi**, shu tugma bilan yuboriladi. Holatlar: **Kutmoqda**, **Oshxonada**, **Tayyor**, **Berildi**. **N-kursni yuborish** internetsiz
ham ishlaydi (kassada saqlanib, keyin yuboriladi). Batafsil — [restoran.md](restoran.md#2-kurslar).

**Og'irligi keyin tortiladigan taom.** Qatorda **Og'irlik kutilmoqda** belgisi turadi. Tortgach qatorni bosing → **Og'irlikni kiritish**:
ochilgan oynada (**Xom og'irlik (kg)** yoki **Pishgan og'irlik**) tarozidagi og'irlikni terib **Og'irlikni yozish** ni bosing. Tarozi
kassaga ulanmagan: og'irlik qo'lda teriladi. **Og'irlik kutilmoqda (N)** turguncha schyot tuzib ham, chop etib ham bo'lmaydi: schyot
tugmasi o'rniga shu yozuv turadi ([restoran.md](restoran.md#7-six-ogirlik-va-mangal-vaqti-kabobxona-baliqxona)). Birinchi og'irlik internetsiz ham
yoziladi (internet qaytgach serverga ketadi). Tortilgan qatorni qayta tortish (**Qayta tortish**) internet va menejer tasdig'ini talab qiladi.

**Boshqa kassa o'zgartirgan bo'lsa.** Bir buyurtmani ikki joydan o'zgartirsangiz, ilova buyurtmani qayta yuklaydi. Taom qo'shish,
yuborish, "berildi" va mehmonlar soni o'zi takrorlanadi; qolganlarini qaytadan bajaring.

## 9. O'chirish va menejer tasdig'i

| Nima | Qanday | Tasdiq |
|---|---|---|
| Hali **yuborilmagan** taom | Qatorni bosing → **O'chirish** (yoki yangi taomlar ichida **Olib tashlash**) | kerak emas |
| **Yuborilgan** taom | Qatorni bosing → **O'chirish** → sabab yozing | **menejer tasdig'i** |
| Schyot chiqqandan keyin har qanday o'chirish | Xuddi shunday | **menejer tasdig'i** |
| **Butun buyurtma** | Tepada ⋮ → **Buyurtmani bekor qilish** | **menejer tasdig'i** |

**Yuborilgan taomni o'chirish:**

1. Qatorni bosing → **O'chirish**.
2. **Sabab**ni tanlang yoki yozing: "Xato kiritildi", "Mehmon voz kechdi", "Uzoq kutdi", "Taom sifatsiz".
3. Taom hali pishmagan bo'lsa, **Taom pishmagan: qoldiqqa qaytarish** belgisini qo'ying (qozon yoki zaxira qoldig'i qaytadi).
   Oshxona taomni allaqachon **tayyor** qilgan yoki u **berilgan** bo'lsa, bu belgi hisobga olinmaydi: taom pishgan,
   shuning uchun u hisobdan chiqarilgan deb yoziladi (o'chirishning o'zi bajariladi).
4. **O'chirish** → menejer PIN'i.
5. Sexga **O'CHIRILDI** oshxona cheki chiqadi, oshxona ekranida qizil **O'CHIRILDI** belgisi paydo bo'ladi. Oshpaz taomni pishirmasin.

**Tez kassada raqami "Tayyor" bo'lgan buyurtma.** Hali to'lanmagan, lekin oshxona hamma taomini tayyor qilgan (raqami
**Tayyor** ga o'tgan) buyurtmadan ham taom xuddi shunday o'chiriladi: sabab va menejer tasdig'i bilan. Raqam
**Tayyor** da qoladi, schyot qolgan taomlar bo'yicha chiqadi. Bunday buyurtmaga yangi taom qo'shib bo'lmaydi: kerak
bo'lsa, yangi buyurtma oching. To'langan (yopilgan) buyurtmadan taom o'chirilmaydi: pulni qaytaring
([14-bo'lim](#14-pulni-qaytarish)). Bunday buyurtmaning **oxirgi taomi** o'chirilsa, kassa **Buyurtmani bekor
qilasizmi?** deb so'raydi: **Bekor qilish** ni bosing (sabab va menejer tasdig'i), shunda raqam mijozlar ekranidan
olinadi. **Qoldirish** bosilsa buyurtma summasi 0 bo'lib, raqami ekranda qoladi (schyot chiqmaydi); keyin ham
menyudan **Bekor qilish** orqali yopish mumkin.

**Butun buyurtmani bekor qilish:** hamma taom o'chadi, yuborilganlari uchun **O'CHIRILDI** oshxona cheki chiqadi, joy bo'shaydi. Sabab:
"Mehmonlar ketdi", "Xato ochildi", "Takroriy buyurtma". Agar buyurtmada **to'lov bo'lsa**, avval pulni qaytaring
([14-bo'lim](#14-pulni-qaytarish)), keyin bekor qiling.

**To'lovi boshlangan schyot.** Schyotning bir qismi to'langan bo'lsa, o'sha schyotdagi taomni o'chirish, mehmonlar sonini
kamaytirish, boshqa joyga ko'chirish, birlashtirish, xizmat haqini olib tashlash yoki chegirma berish mumkin emas (bular to'langan summaga
tegadi). Ilova "Schyotning bir qismi to'langan: … Avval o'sha to'lovni qaytaring" deb yozadi, buyurtma o'zgarmaydi va
qayta yuklanadi. Kerak bo'lsa avval to'lovni qaytaring ([14-bo'lim](#14-pulni-qaytarish)), keyin o'zgartiring.

**Xona puli, xizmat haqi, joy puli yoki minimal summa farqini olib tashlash** (mehmon e'tiroz bildirsa): buyurtma pastidagi
summalar qatorida kerakli qatorni bosing → **Olib tashlash** → sabab ("Mehmon e'tirozi", "Xizmat ko'rsatilmadi", "Doimiy mijoz",
"Menejer qarori") → menejer PIN'i. Olib tashlangan qator sababi bilan ko'rinadi; xato bo'lsa **Qaytarish** bilan qaytariladi.

Hammasi harakatlar jurnaliga yoziladi. Biznes egasiga Telegram'ga xabar boradi: qimmat taom o'chirilsa, buyurtma bekor qilinsa, xona puli
yoki xizmat haqi olib tashlansa. Shuning uchun sababni to'g'ri yozing.

Mehmonga yon berish (foiz yoki summa) — **Chegirma** tugmasi bilan: [11-bo'lim, Chegirma](#chegirma).

## 10. Ko'chirish va birlashtirish

Buyurtma ochiq turganda tepada **Ko'chirish** va **Birlashtirish** tugmalari bor (faqat zal buyurtmasida).

**Ko'chirish** — mehmonlar boshqa xonaga yoki stolga o'tsa:

1. **Ko'chirish** ni bosing.
2. Bo'sh joyni tanlang.
3. Buyurtma yangi joyga o'tadi. Yangi zalning xizmat haqi, yangi xonaning xona puli va minimal summasi qo'llanadi.

Band xonaga ko'chirib bo'lmaydi: u holda buyurtmalarni birlashtiring.

**Birlashtirish** — ikki guruh bitta hisobga o'tsa:

1. Qoladigan buyurtmani oching → **Birlashtirish**.
2. Qo'shiladigan buyurtmani tanlang. **Birlashtirilsinmi?** oynasi nima yo'qolishini va **Yangi jami** ni aytadi.
3. Mehmonga yangi jamini ayting, keyin **Birlashtirish**.

**Qo'shilgan buyurtmaning chegirmasi o'tmaydi**, olib tashlangan xizmat haqi esa yana hisoblanadi: oyna ikkalasini summasi bilan
yozadi. Va'da qilingan chegirma qolsin desangiz, birlashtirgandan keyin uni **Chegirma** tugmasi bilan qaytadan bering yoki chegirmasi
bor buyurtmani qoldirib, ikkinchisini unga qo'shing: foizli chegirma unda qo'shilgan taomlarga ham tegishli bo'ladi (oyna buni ham
aytadi).

Shartlar: ikkala buyurtma ochiq, bitta filialniki, **schyot chiqarilmagan** va **to'lov olinmagan** bo'lsin. Taomlar o'z yuborish raqamlari bilan
ko'chadi, mehmonlar soni qo'shiladi.

**Bitta taomni boshqa stolga ko'chirish** — taom boshqa stolga yozilgan bo'lsa yoki mehmonlardan biri boshqa stolga o'tirsa:

1. Buyurtmada taom qatorini bosing → **Boshqa stolga ko'chirish**.
2. Bir nechta dona bo'lsa, **Qancha** ni − va + bilan tanlang: qolgani shu hisobda qoladi.
3. Joyni tanlang: ochiq hisob (raqami va summasi bilan) yoki bo'sh stol (yangi hisob ochiladi).

Taom oshxona holati, izohi, qo'shimchalari, kursi va narxi bilan ko'chadi. Oshxona uni qayta pishirmaydi, ombordan ikki marta
chiqmaydi; oshxona ekranida taom yangi stol ostida "Stol 5 dan ko'chirildi" yozuvi bilan turadi. Sexning printeri bo'lsa, unga **KO'CHIRILDI** oshxona cheki chiqadi:
taom, miqdor, oldingi va yangi stol (yuborilmagan yoki berib bo'lingan taomga chiqmaydi). Ikkala hisobda xizmat haqi va foizli
chegirma qayta hisoblanadi, summali chegirma o'z hisobida qoladi.

- Ikki hisobdan birining **schyoti chop etilgan** bo'lsa, menejer tasdig'i so'raladi.
- Taom turgan schyotga **to'lov boshlangan** bo'lsa, taom ko'chmaydi: avval to'lovni qaytaring ([14-bo'lim](#14-pulni-qaytarish)).
- Kompleks va kombo ichidagi taomlari bilan ko'chadi: bir nechta bo'lsa, nechtasini ko'chirishni tanlaysiz (3 ta kombodan 1 tasi),
  ichidan bitta taomni alohida ko'chirib bo'lmaydi. Og'irligi hali kiritilmagan taom avval tortiladi. Vazndan sotilgan, qo'shimchali taom
  bo'linmaydi: hammasi ko'chadi.
- **Oxirgi taom** ochiq hisobga ko'chsa, bo'shagan hisob yopiladi va stol bo'shaydi. Unda chegirma (foizli ham, summali ham) yoki olib
  tashlangan xizmat haqi bo'lsa, ular yangi hisobga o'tmaydi: kassa ko'chirishdan oldin nima yo'qolishini va yangi jamini aytadi,
  rozi bo'lsangiz **Baribir ko'chirish** ni bosing. Jurnalda ham yoziladi. Kerak bo'lsa chegirmani yangi hisobda qayta bering. Bronli, xona puli yoki minimal summasi bor hisob ochiq qoladi. Oxirgi taom bo'sh stolga ko'chsa, butun buyurtma ko'chadi.
- Hisobning bir qismi **to'langan** bo'lib, oxirgi to'lanmagan taom ko'chsa, eski hisob to'langan buyurtma bo'lib yopiladi va stol
  bo'shaydi ("Eski hisobda qolgani to'langan edi: u yopildi"). Shu taom ko'chmay o'chirilsa ham shunday. Internetsiz o'chirilgan
  bo'lsa, hisob internet tiklanib, kassadagi hamma yozuv serverga yetgach yopiladi.
- Internet kerak: internetsiz "Internet yo'q: taomni boshqa stolga internet tiklangach ko'chiring" deb yoziladi, taom joyida qoladi.

## 11. Schyot, chegirma va hisobni bo'lish

Mehmon hisob so'raganda buyurtma ekranida pastdagi **Schyot** tugmasini bosing. Yangi taomlar hali **Saqlash** yoki **Yuborish**
bilan saqlanmagan bo'lsa, ilova "Avval yangi taomlarni yuboring yoki saqlang" deydi.

Schyot ekranida **Buyurtma hisobi** bor: **Taomlar**, **Xona puli**, **Xizmat haqi N%**, **Joy puli**, **Chegirma**,
**Jami**, **Bron zakladi (mavjud)**. Minimal summa yetmagan bo'lsa, "Minimal summa gacha" farq qatori ham bo'ladi. Har biri alohida
qator, chekda ham alohida chiqadi.

### Chegirma

Mehmonga chegirma — foizda (**%**) yoki so'mda. Tugma ikki joyda: buyurtma ekranining tepasida **Chegirma**, schyot ekranida
**Chegirma** (to'lov olinmaguncha).

1. **Chegirma** ni bosing.
2. **Foiz (%)** yoki **Summa (so'm)** ni tanlang.
3. Foiz uchun tez tugmalar: **5%**, **10%**, **15%**. Boshqa foiz yoki summani **Boshqa foiz** / **Summa** maydoniga yozing.
   Oynada taxminiy summa ko'rinadi: "Chegirma: 19 000 so'm (taomlar 190 000 so'm dan)".
4. **Sabab** — majburiy: **Doimiy mijoz**, **Biznes egasi ruxsati**, **Kechikish uchun uzr** yoki **Boshqa sabab** maydoniga yozing.
5. **Chegirma berish**.

**Chegara.** Oynaning tepasida sizning chegarangiz yoziladi, masalan: "Siz 10% gacha o'zingiz bera olasiz. Ko'prog'i — menejer
PIN'i bilan." Chegarani biznes egasi har filial uchun belgilaydi (standart 10%). Summa bilan berilsa, uning taomlar summasidan foizi
hisoblanadi: 190 000 so'mlik taomga 19 000 so'm — 10%, menejersiz; 30 000 so'm — 10% dan ko'p.

- Chegaradan ko'p bo'lsa, oynada "Bu chegaradan ko'p: menejer PIN'i so'raladi" yoziladi. **Chegirma berish** dan keyin
  **Menejer tasdig'i** oynasi chiqadi: menejer o'z PIN'ini teradi.
- Biznes egasi chegarani belgilamagan bo'lsa (yoki 0%) — "Chegirma menejer PIN'i bilan beriladi": har chegirma menejer tasdig'i bilan.
- **Schyot chiqarilgandan keyin** (qog'oz mehmonga berilgan) har qanday chegirma menejer tasdig'i bilan.
- Menejer yoki biznes egasi o'zi kirgan bo'lsa, istalgan chegirmani tasdiqsiz beradi.

**Chegirma qayerda ko'rinadi.** Buyurtma ekranidagi summalarda **Chegirma 10%** qatori (manfiy summa va sababi bilan),
schyot ekranida, mehmonga beriladigan schyot qog'ozida (**Chegirma 10%: -19 000**) va sotuv chekida (**Berilgan chegirma
10%**). Z va X hisobotda **Chegirmalar** qatori bor: smenadagi hamma chegirma summasi.

**Foizli chegirma taomlar bilan o'zgaradi.** 10% berilgandan keyin taom qo'shilsa yoki o'chirilsa, chegirma yangi summadan qayta
hisoblanadi. Summali chegirma (masalan, 20 000 so'm) o'zgarmaydi. Xizmat haqi chegirmadan keyingi summadan olinadi.

**O'zgartirish va olib tashlash.** **Chegirma** ni qayta bossangiz, oyna joriy chegirma bilan ochiladi — yangisini bering.
Olib tashlash: buyurtma summalarida **Chegirma** qatoridagi **Olib tashlash** (yoki schyot ekranida **Chegirmani olib
tashlash**) → tasdiqlang. Olib tashlash uchun sabab va menejer kerak emas.

Chegirma bo'lmaydigan hollar:

- Schyotga **to'lov olingan** bo'lsa: "Schyotga to'lov olingan… avval to'lovni qaytaring". Chegirmani to'lovdan oldin bering.
- Buyurtma yopilgan yoki bekor qilingan bo'lsa.
- **Internetsiz rejimda**: faqat filialda kassir chegirmasi chegarasi belgilangan bo'lsa va faqat shu chegaragacha (menejer PIN'isiz, hamma uchun bir xil), schyot tuzilguncha; boshqa hollarda tugma o'chiq: "Chegirma uchun internet kerak." Internet tiklangach bering ([20-bo'lim](#20-internet-uzilsa)).

Schyot chegirmadan oldin tuzilgan bo'lsa, chegirmadan keyin u qayta tuziladi (**Schyot tuzish**). Har chegirma harakatlar
jurnaliga yoziladi (kim, qancha, sabab, kim tasdiqladi). Chegirma biznes egasi belgilagan foizdan (masalan 10%) kam bo'lmasa, biznes egasiga
Telegram'ga xabar boradi.

### Schyot tuzish

**Schyot tuzish** oynasida uch usul:

| Usul | Qachon | Qanday |
|---|---|---|
| **Bitta schyot** | Bitta odam to'laydi | Shunchaki **Schyot tuzish** |
| **Teng bo'lish** | Hamma teng to'laydi | **Necha kishiga?** ni yozing. Har ulush ko'rinadi. Ulushlar 100 so'mlik butun qadamda chiqadi, qoldig'i birinchi schyotga qo'shiladi: 100 000 so'm uch kishiga 33 400, 33 300 va 33 300 bo'ladi. Qadamni biznes egasi panelda o'zgartiradi |
| **Taom bo'yicha** | Har kim o'ziniki uchun | Schyotni tanlang, so'ng taomni bosing — u shu schyotga o'tadi. Kg taomni bo'lish uchun **Ulush** (masalan, 1.5 kg oshdan 0.5 va 1) |
| **Mehmonlar bo'yicha** | Har mehmon o'z taomi uchun (restoran) | Ofitsiant qatorlarga mehmon raqamini qo'ygan bo'lishi kerak. Har mehmonga bitta schyot; mehmonsiz (umumiy) qatorlar hammaga teng bo'linadi. Faqat internet bor paytda. Batafsil — [restoran.md](restoran.md#3-mehmon-raqami-va-hisobni-mehmon-boyicha-bolish) |

Xona puli, xizmat haqi va joy puli schyotlar orasida proporsional bo'linadi. Har bir schyot **alohida to'lanadi va alohida
sotuv cheki oladi**.

Hali to'lanmagan schyotlarni **Qayta bo'lish** bilan o'zgartirish mumkin. Schyotdan keyin yangi taom qo'shilsa, schyotni qayta
tuzasiz.

### Schyotni chiqarish

**Schyotni chiqarish** — mehmonga beriladigan qog'oz. Unda taomlar, xona puli, xizmat haqi, chegirma, zaklad, to'lanadigan qoldiq, jami
va **Kishi boshiga** summa yoziladi. O'ng tepasida **Hisob #21** deb turadi: bu to'lov cheki emas.

- Schyotni to'lashdan oldin chiqarish shart emas.
- **Birinchi marta chiqqandan keyin buyurtma qulflanadi**: taom qo'shish mumkin (yangi schyot kerak bo'ladi), lekin o'chirish,
  chegirma va xizmat qatorlarini olib tashlash faqat menejer tasdig'i bilan.
- Qayta chiqarish tugmasi **Nusxa chiqarish**: qog'ozda **NUSXA** yoziladi. Kassir uni o'zi chiqaradi, menejer kerak emas
  (biznes egasi bu ruxsatni olib qo'ygan bo'lsa — menejer tasdig'i). Har nusxa jurnalga yoziladi.

## 12. To'lov turlari

1. Schyotni tanlang → **To'lash: 1 250 000 so'm** (to'lov ekrani ochiladi, tepada **To'lanadi** summasi turadi).
2. To'lov turini tanlang: **Naqd**, **Karta**, **QR**, **Zaklad** (faqat zaklad bo'lsa), **Nasiya**.
3. Summani tekshiring (standart — qoldiq), kerakli maydonlarni to'ldiring va pastdagi **To'lash** tugmasini bosing.

Smena ochiq bo'lmasa, to'lov oynasida **Smenani ochish** tugmasi chiqadi.

| Tur | Nima qilasiz |
|---|---|
| **Naqd** | **Mijoz bergan pul**ni yozing (bo'sh qoldirsangiz — aynan summa) yoki tez summalardan birini bosing. **Qaytim** ko'rinadi. Kassa qutisi ochiladi |
| **Karta** | Bank terminali **alohida**: summani terminalda o'zingiz terasiz. Keyin kassada **Karta turi** (Uzcard, Humo, Visa, Mastercard, UnionPay, Mir, Boshqa) va terminal chekidagi **Tranzaksiya raqami**ni yozasiz. Ikkalasi **majburiy** |
| **QR** | Click, Payme yoki UzQR yoqilgan bo'lsa (internet bor): kassa schyot summasiga QR chiqaradi, mijoz to'lagach to'lov **o'zi tasdiqlanadi** ([tolov-va-chek.md](tolov-va-chek.md#3-qr-tolov-kassada)). Tugmalar: **Schyotga chop etish**, **Yangi QR**, **Bekor qilish**, **Doimiy QR (qo'lda tasdiqlash)** — restoranning QR kodi: mijoz to'laydi, pul kelganini o'zingiz tekshirasiz (**To'lov raqami** ixtiyoriy). QR to'lov imkoniyati yo'q bo'lsa ham shu doimiy QR chiqadi. Internetsiz yangi QR chiqmaydi; kutilayotgan QR ekranda qoladi ([tolov-va-chek.md](tolov-va-chek.md#kutilayotgan-qr-bolib-internet-uzilsa)) |
| **Sertifikat** | Sovg'a sertifikati kodi bilan to'lash: skaner yoki yozing, qoldiq ko'rinadi ([tolov-va-chek.md](tolov-va-chek.md#5-sovga-sertifikati)) |
| **Zaklad** | Bron zakladidan ayiriladi. Zaklad bo'lsa, birinchi taklif qilinadi. Mavjud zakladdan ko'p ayirib bo'lmaydi |
| **Nasiya** | Qarzga yoziladi. [16-bo'lim](#16-nasiya-va-qarz-tolovi) |

**Choy puli.** Filialda **Choy puli** imkoniyati yoqilgan bo'lsa, **Naqd**, **Karta** va **QR** oynasining tagida **Choy puli** bo'limi bor
("chekka kirmaydi"): **Choy puli summasi** maydoni — summa schyotdan **tashqari**, ustiga qo'shiladi; naqdda **Qaytimni choy puli qilish**
belgisi ham bor. Shaxsiy rejimda yana **Kimga** tanlovi chiqadi: boshida buyurtmaning ofitsianti; ro'yxatda faqat choy puli
lavozimlaridagi xodimlar (standart — ofitsiantlar) turadi. Boshqa xodimni tanlasangiz, tagida "Buyurtma ofitsiantidan boshqa xodimga —
menejer tasdig'i bilan." yozuvi chiqadi va **To'lash** bosilganda ilova **menejer PIN'i**ni so'raydi (choy pulini boshqarish ruxsati
bor menejer o'zi kirgan bo'lsa, so'ramaydi); tasdiq bir marta ishlaydi. Server ruxsatsiz yoki noto'g'ri xodimni to'lovni
**olishdan oldin** aniq xabar bilan to'xtatadi: pul olinmaydi. To'lov oynasi pastida **Chek: …, choy puli: …** alohida turadi: choy puli
fiskal chekka kirmaydi va savdo hisobotida yo'q ([restoran.md](restoran.md#5-choy-puli-kassada)). Internetsiz to'lov hech qachon
rad etilmaydi: internetda menejer tasdig'ini olib bo'lmagani uchun boshqa xodim tanlangan bo'lsa, ilova "Internetsiz menejer tasdig'i
yo'q: choy puli buyurtma ofitsiantiga yoziladi." deydi va choy puli buyurtmaning ofitsiantiga yoziladi.

Promo-kod, sovg'a sertifikatini sotish, QR to'lovni qaytarish va korxona hisobi (stolovaya): [tolov-va-chek.md](tolov-va-chek.md).

P2P o'tkazma (kartadan kartaga) to'lov turi emas. Mijoz shunday to'lamoqchi bo'lsa, **QR** ni taklif qiling.

**Aralash to'lov.** Bir schyotni bir nechta usulda to'lash mumkin (masalan, 500 000 naqd + qolgani karta): birinchi to'lovni
kiriting va **Qo'shish (aralash to'lov)** ni bosing, so'ng qolganini kiriting. Bir tur schyotga bir marta qo'shiladi. Qoldiqni
keyingi to'lovda olish ham mumkin: schyot **Qisman to'langan** bo'lib turadi.

Tayyor bo'lgach, to'lov qabul qilinadi, fiskal chek so'raladi va (chiqsa) chop etiladi. Hamma schyot to'langach buyurtma
yopiladi va xona bo'shaydi: "Buyurtma yopildi. Xona bo'shadi."

**Aloqa uzilsa.** "Aloqa yo'q: to'lov holati noma'lum. Xuddi shu to'lovni qayta yuborish xavfsiz — ikki marta yozilmaydi" chiqsa,
to'lovni yana bir marta tasdiqlang. Ikki marta pul yozilmaydi. Ishonchingiz komil bo'lmasa, **Navbat** → **Ochiq buyurtmalar**
dan buyurtma holatini ko'ring.

## 13. Fiskal chek va "Fiskal chek kutilmoqda"

Schyot to'liq to'langach, tizim avtomatik **sotuv cheki**ni so'raydi. Chek qog'ozda chop etiladi: unda taomlar, xona puli va
xizmat haqi alohida qatorlarda va to'lov shakli, fiskal rejim yoqiq bo'lsa QQS, fiskal belgi va QR bo'ladi. Fiskal rejim o'chiq
bo'lsa, chek "Sodda" yoki "To'liq" bo'lib chiqadi ([19-bo'lim](#19-printer-sozlamalari)).

> **Muhim.** Hozir fiskal ulanish **sinov (sandbox)** rejimida. Bunday chek qog'ozida fiskal belgi, QR va fiskal haqida
> yozuv bo'lmaydi. Haqiqiy soliq tizimiga ulanish keyinroq qo'shiladi. Biznes egasi bilan tekshiring:
> [biznes egasi qo'llanmasi](ega-pos-sozlash.md#ikki-marta-hisoblamaslik). Eski kassa apparati ishlatilsa, **bir sotuvga ikkita chek chiqarmang**.

### "Fiskal chek kutilmoqda"

Ba'zan pul olingan, lekin chek hali chiqmagan bo'ladi (soliq tizimi javob bermadi). Bu **xato emas**, sotuv yo'qolmaydi:

- Schyot ustida **Fiskal chek kutilmoqda: pul olindi, sotuv cheki hali chiqmadi. Chek chiqmaguncha buyurtma yopilmaydi** yozuvi chiqadi.
- Server chekni o'zi qayta yuboradi.
- Siz ham **Qayta urinish** ni bosishingiz mumkin. Chek chiqsa, u chop etiladi va buyurtma yopiladi. Yana "Chek hali kutilmoqda:
  soliq tizimi javob bermadi" chiqsa, birozdan keyin qayta urining.
- **Keyinroq (Navbatda kuzatish)** — oynani yopib, ishni davom ettirish mumkin.
- **Navbat** bo'limida **Fiskal chek kutilmoqda (N)** ro'yxati bor: har bir buyurtma yonida **Qayta urinish**.
- Zal xaritasi va ochiq buyurtmalar ro'yxatida bunday buyurtma **Fiskal chek kutilmoqda** belgisi bilan turadi.

**Chek kutilayotgan bo'lsa, smena yopilmaydi** ([18-bo'lim](#18-kirim-chiqim-x-va-z-hisobot); yangi imkoniyat yoqilgan bo'lsa, ogohlantirib yopiladi). Kun oxirigacha chek chiqmasa, menejerga ayting.

Chek nusxasi: to'langan schyotda **Chek nusxasi** tugmasi, yoki **Navbat** → **Bugun yopilgan** → buyurtmani
[raqami bilan toping](#bugun-yopilgan-buyurtmani-topish) va bosing.

### Chek rad etilsa yoki chiqmasa

*(Bu imkoniyatlar yoqilgan bo'lsa ko'rinadi.)*

**«Chek rad etildi: … Pul olingan, mijozdan qayta so'ramang. Menejerga ayting.»**

1. Mijozdan pulni qayta olmang.
2. Menejerga ayting. Odatda taomning MXIK kodi xato: u menyuda tuzatiladi.
3. Keyin **Navbat** → **Fiskal chek kutilmoqda** → **Qayta urinish**.

**Chek boshqa kassa apparatida chiqarilgan bo'lsa:**

1. **Navbat** → **Fiskal chek kutilmoqda** → **Chek boshqa kassada chiqarilgan**.
2. O'sha qog'ozdan **Kassa raqami**, **Chek raqami**, sana va vaqtini yozing. Summa o'zi turadi; qog'ozdagi
   summa boshqa bo'lsa, belgilamang.
3. **Sabab**ni tanlang yoki yozing → **Tasdiqlash**. Ruxsatingiz bo'lmasa, menejer PIN kiritadi.
4. «Bu chek soliqqa allaqachon ketgan bo'lishi mumkin» chiqsa, menejer bilan tekshiring. Ishonchingiz komil bo'lsagina
   **Baribir belgilash**.

Belgilangan chek Rizqim'dan boshqa yuborilmaydi.

## 14. Pulni qaytarish

Mehmon pulni qaytarib so'rasa (masalan, taom sifatsiz):

1. **Navbat** → **Bugun yopilgan** → buyurtmani [raqami bilan toping](#bugun-yopilgan-buyurtmani-topish) va bosing (yoki to'langan
   schyot ekranida). Chek **oldingi kunniki** bo'lsa — [eski chekni toping](#eski-chek-boyicha-qaytarish).
2. To'langan schyotda **Pulni qaytarish** ni bosing.
3. Qaytariladigan **to'lovni** tanlang, **Qaytariladigan summa**ni yozing (to'lovdan ko'p bo'lmaydi).
4. Karta to'lovida **Kartaga qaytarish** yoki **Naqd qaytarish** ni tanlang.
5. **Sabab**ni yozing ("Taom sifatsiz", "Xato to'lov", "Mijoz voz kechdi").
6. **Qaytarish** → menejer PIN'i.

Natija: asl sotuv chekiga bog'langan **qaytarish cheki** chop etiladi, biznes egasiga xabar boradi. Pul qayerga borishi to'lov turiga
bog'liq — dialogda to'lovni tanlaganda shu yozib turiladi:

| Qaytarilgan to'lov | Nima bo'ladi |
|---|---|
| **Naqd** | Pul kassadan chiqadi (kassa qutisi ochiladi) |
| **Karta**, kartaga | Bank terminalida **o'sha karta** bilan «Qaytarish» amalini bajaring. Kassadan naqd chiqmaydi. Oldingi kungi to'lovni terminal «Bekor qilish» bilan qaytarmaydi |
| **Karta**, naqd | Pulni kassadan bering. Bank terminalida bu to'lovni **bekor qilmang va qaytarmang**, aks holda mijoz pulni ikki marta oladi |
| **QR** | Pul QR yo'li bilan qaytadi, kassadan naqd chiqmaydi. Kassir qo'lda tasdiqlagan QR ni naqd qaytarish mumkin; to'lov tizimi tasdiqlaganini — yo'q |
| **Bron zakladi** (zaklad) | Kassadan pul chiqmaydi: summa bron zakladiga qaytadi. Keyin uni boshqa schyotga ishlatish, mijozga qaytarish yoki ushlab qolish mumkin ([15-bo'lim](#15-bron-zaklad-va-keldi)). Banketning yakuniy schyoti bo'lsa — tadbir zakladiga qaytadi va **Yakuniy hisob** sahifasida mijozga beriladi ([toyxona.md](toyxona.md#yakunlangandan-keyin-pul-qaytarilsa)) |
| **Nasiya** | Kassadan pul chiqmaydi: summa mijozning qarzidan ayiriladi ([16-bo'lim](#16-nasiya-va-qarz-tolovi)) |

Bitta schyotda bir nechta to'lov bo'lsa (masalan, zaklad + nasiya), har birini alohida qaytaring. Ro'yxatda har to'lovdan hali
qaytarilmagan summa ko'rinadi.

### Eski chek bo'yicha qaytarish

Mehmon kecha yoki undan oldin to'lagan chek bilan kelsa (smena allaqachon yopilgan):

1. **Smena** bo'limida (X va Z tugmalari ostida) yoki yuqoridagi xodim menyusida **Eski chekni topish** ni bosing.
2. Chekdagi raqamni yozing (masalan, **POSAB12CD**; boshi ham yetadi) → **Qidirish** → chekni bosing.
3. **Pulni qaytarish**, keyin odatdagidek.

Pul **bugungi ochiq smenadan** chiqadi. Yopilgan smena va uning Z hisoboti o'zgarmaydi: qaytarish bugungi X va Z da
**Oldingi smenadan qaytarish** qatorida, schyot raqami va sotilgan kuni bilan turadi. Chek boshqa filialniki bo'lsa, ilova
filial nomini aytadi: pul o'sha filialda qaytariladi. Internet kerak.

### To'lov turi xato bosilgan bo'lsa

"Naqd" bosdingiz, mijoz esa kartadan to'lagan (yoki aksincha). Pulni qaytarish va taomni qayta kiritish **shart emas**:

1. **Navbat** → **Bugun yopilgan** → buyurtmani oching (yoki to'langan schyot ekranida).
2. **To'lov turini o'zgartirish** ni bosing. To'lov aralash bo'lsa, qaysi qismi xato ekanini tanlang.
3. Aslida qanday to'langanini tanlang: **Naqd**, **Karta** (karta turi va terminal chekidagi raqam bilan) yoki **QR yoki o'tkazma**.
4. **Sabab**ni yozing → **O'zgartirish** → menejer PIN'i.
5. Ilova chekni qayta chiqarishni so'raydi: unda to'g'ri tur yoziladi.

Faqat to'lov turi o'zgaradi: buyurtma, summa va ombor joyida qoladi. X, Z, kassadagi kutilgan naqd va karta jami darhol
to'g'ri bo'ladi. Shu to'lov bilan olingan choy puli ham yangi turga o'tadi.

- Faqat to'lovni olgan **smena ochiq** ekan va **o'sha kassada** qilinadi. Smena yopilgan bo'lsa, Z o'zgarmaydi: farqni
  hisobchiga ayting.
- Mijoz ilovasi yoki to'lov tizimi o'zi tasdiqlagan to'lov, bron zakladi, nasiya, keshbek va sertifikat o'zgarmaydi: pulni
  qaytaring va qayta oling.
- **Fiskal chek** eski tur bilan yuborilgan va o'zgarmaydi. U panelda **Fiskal cheklar** ro'yxatida **Hisobchi ko'rsin**
  belgisi bilan turadi.
- Internet kerak.

**Hamma to'lov qaytarilsa.** Schyot ekranida "Buyurtmaning hamma to'lovi qaytarildi: endi uni bekor qilish mumkin" va
**Buyurtmani bekor qilish** tugmasi chiqadi: sabab → menejer PIN'i.

- Buyurtma hali **ochiq** bo'lsa (masalan, schyotlardan biri to'langan, qolgani to'lanmagan): yuborilgan taomlar uchun
  **O'CHIRILDI** oshxona cheki chiqadi, joy bo'shaydi.
- Buyurtma **yopilgan** bo'lsa (hamma schyot to'langan edi, keyin hamma pul qaytarildi): **Navbat** → **Bugun yopilgan** →
  buyurtmani bosing. Ro'yxatda u **Pul qaytarilgan** belgisi bilan turadi. **Buyurtmani bekor qilish** → sabab → menejer PIN'i.
  Buyurtma **Bekor qilingan** bo'ladi: oshxonaga oshxona cheki chiqmaydi, yangi chek chiqmaydi (qaytarish cheklari allaqachon bor).
  Bu shunchaki hisobotda buyurtma "sotilgan" bo'lib qolmasligi uchun.
- Buyurtma to'langan **smena yopilgan** bo'lsa (masalan, kechagi chek), **Buyurtmani bekor qilish** tugmasi chiqmaydi va kerak emas: sotuv
  o'sha kunning hisobotida qoladi, qaytarish bugungi smenaga yoziladi. Buyurtma **Pul qaytarilgan** bo'lib turadi.

Pulning bir qismi qaytarilgan bo'lsa, buyurtmani bekor qilib bo'lmaydi.

Qoidalar:

- Naqd, karta, QR, bron zakladi va nasiya to'lovi qaytariladi, smenasi yopilgan bo'lsa ham.
- To'lovni **boshqa kassa** olgan va uning smenasi hali ochiq bo'lsa, pulni o'sha kassada qaytaring.
- Chek chiqmagan ("Fiskal chek kutilmoqda") schyotni qaytarib bo'lmaydi: avval chek chiqishini kuting. Yangi imkoniyat
  yoqilgan bo'lsa, qaytarish mumkin (pastda).
- Hisob bo'yicha kassada pul yetmasa, ilova ogohlantiradi. Pul haqiqatan bo'lsa, **Baribir qaytarish** ni bosing: farq Z da
  ko'rinadi, jurnalga hisob bo'yicha qancha naqd bo'lishi kerakligi yoziladi. Bo'lmasa, avval **Kirim** qiling.
- Zakladdan schyotga ayirilganidan, nasiyadan schyotga yozilganidan ko'p qaytarib bo'lmaydi.
- Mijoz nasiyani to'lab bo'lgan bo'lsa ham qaytarish rad etilmaydi: summa uning qarzidan ayriladi, qarzdan ortgani hisobida
  **mijoz foydasiga** turadi ("Ortiqcha to'lov") va keyingi nasiyasida ishlatiladi. Kassadan naqd berilmaydi.
- Smena shu orada yopilgan bo'lsa ("Smena shu orada yopildi: pul olinmadi va qaytarilmadi"), hech narsa yozilmaydi. Yangi
  smenani oching va qaytaring.

### Cheki chiqmagan sotuvning pulini qaytarish

*(Yangi imkoniyat yoqilgan va kassa ilovasida shu schyotda **Pulni qaytarish** tugmasi ko'rinsa.)*

1. Schyotni oching → **Pulni qaytarish** → to'lov, summa va sababni yozing (menejer tasdig'i bilan).
2. Pulni mijozga bering. Keyin chiqadigan yozuvga qarang:
   - **«Sotuv cheki chiqmagan edi, soliqqa hech narsa yuborilmaydi»** — boshqa hech narsa qilmang. Buyurtma ochiq qolgan
     bo'lsa, qayta schyot chiqaring yoki bekor qiling.
   - **Qaytarish cheki sotuv chekidan keyin o'zi yuboriladi** (bir qismi qaytgan yoki javob kelmagan) — kutish kifoya.
3. Sotuv cheki boshqa kassada chiqarilgan bo'lsa, qaytarish chekini ham **o'sha kassada** chiqaring va menejerga ayting:
   u panelda qo'lda belgilaydi.

Sotuv smenasi yopilgan bo'lsa, pulni qaytarish mumkin, lekin buyurtma bekor qilinmaydi.


## 15. Bron, zaklad va "Keldi"

**Bronlar** bo'limi (siz bron bilan ishlaysiz, agar sizda ruxsat bo'lsa).

### Taqvim

Tepada kunlar (**Bugun**, **Ertaga**, keyingi 6 kun) va oldingi/keyingi kun tugmalari. Jadvalda satrlar — xonalar, ustunlar —
soatlar. Band soatlarda bron nomi va vaqti ko'rinadi. **Xonasiz bronlar** alohida ro'yxatda turadi.

**Telefon bo'yicha** qidiruv: kamida 4 raqam yozing. Mijoz yoki guruhning avvalgi bronlari chiqadi.

### Yangi bron

Tarifda **Bron** bo'lmasa (Start), **Yangi bron** o'chiq turadi va yonida **Asosiy tarifda bor** yozilgan, bo'sh katak bosilsa ham
forma ochilmaydi: sababi aytiladi ([3-bo'lim](#tarif-qulflari-va-tolanmagan-hisob-faktura)). Mavjud bronlar bilan ishlash davom etadi.

1. Bo'sh katakni bosing (o'sha xona va soat tanlanadi) yoki **Yangi bron**.
2. To'ldiring: **Xona yoki joy**, **Sana va vaqt**, **Davomiyligi** (standart — filialda belgilangan vaqt, odatda 4–5 soat), **Mehmonlar**,
   **Tadbir** (Gap, Ziyofat, Tug'ilgan kun, Nahor oshi, Korporativ, Boshqa), **Mijoz ismi**, **Telefon**, **Qayerdan**
   (Telefon, Telegram, Instagram, O'zi keldi), **Minimal summa** (ixtiyoriy), **Izoh**.
3. **Darhol tasdiqlangan** belgisi: o'chirilsa, bron **So'rov** bo'lib qoladi va keyin **Tasdiqlash** bilan tasdiqlanadi.
4. **Saqlash**.

Xona shu vaqtda band bo'lsa, ilova "Band: 18:00–23:00" deb ko'rsatadi: boshqa vaqt yoki xonani tanlang. Bir xona bir vaqtda ikki
marta band qilinmaydi.

Bron tasdig'ida mijozga xona puli, minimal summa va xizmat haqi aytilgan bo'lishi kerak (biznes egasi oldindan e'lon qilish majburiyati).
Buni ilova o'zi yozadi — pastda: [Mehmonga bron tasdig'i](#mehmonga-bron-tasdigi).

### Mehmonga bron tasdig'i

Bron sahifasida (bron **So'rov** yoki **Tasdiqlangan** bo'lsa) **Tasdiq** bo'limi bor. Unda mehmonga boradigan matn ko'rinadi:

```
Bron tasdiqlandi ✅
Rohat choyxonasi, Chilonzor
📅 Juma, 31-oktabr, 19:00–23:00
🚪 Xona: "Katta xona" (20 kishilik) · 12 kishi
💵 Xona puli: 300 000 so'm (dam olish kuni narxi)
💵 Xizmat haqi: 10%
🍽 Oldindan buyurtma: Osh 3 kg, Qozon kabob 2 kg
💳 Zaklad olindi: 500 000 so'm
📞 +998 71 200 00 00 · Bron raqami: 4F2A9C
```

Matnni server tuzadi, kassir yozmaydi. **Xona puli** — o'sha kun uchun xona tarifi: hafta ichi, dam olish kuni yoki bayram
(bayram kunlarini biznes egasi sozlaydi). Kechqurun schyotga ham aynan shu narx tushadi. Xona hali tanlanmagan bo'lsa, "Xona: keyin
belgilanadi" deb yoziladi va xona puli qatori bo'lmaydi. Minimal summa, xizmat haqi yoki joy puli bo'lsa — ular ham yoziladi.
Filial bekor qilish qoidasini kiritgan bo'lsa, u ham matnda ("ℹ️" qatori).

Tugmalar:

- **Yuborish** — matn mehmonga ketadi. Mehmon shu telefon bilan restoran Telegram botiga kirgan bo'lsa — Telegram'ga, aks holda
  filial SMS'ni yoqqan bo'lsa — SMS bilan. Natija bo'limda yoziladi: **Telegram'ga yuborildi** yoki **SMS yuborildi**.
  Ikkalasi ham bo'lmasa (mehmon botga kirmagan, SMS o'chirilgan yoki bronda telefon yo'q), bo'limda sababi yoziladi — unda
  matnni nusxa oling yoki chop eting.
- **Nusxa olish** — matn buferga olinadi. O'z Telegram yoki WhatsApp'ingizda mehmon bilan yozishmani oching va qo'ying.
- **Chop etish** — matn chek printerida varaqcha bo'lib chiqadi ("BRON TASDIG'I", fiskal chek emas). Mehmon bronni joyida
  qilgan bo'lsa, qo'liga bering.

Yuborilgandan keyin bo'lim tepasida **Tasdiq yuborilgan: 19:42, Telegram** turadi. Qayta yuborish mumkin: har bosish — yangi
xabar.

Filial sozlamasida "avtomatik yuborish" yoqilgan bo'lsa (odatda yoqilgan), bron tasdiqlanganda tasdiq o'zi ketadi — Telegram yoki
SMS bo'lsa. Keyin bron vaqti, xonasi yoki mehmonlar soni o'zgarsa, tasdiq **o'zi qayta ketmaydi**: mehmonga yangi matnni
**Yuborish** bilan o'zingiz yuboring. SMS pullik, shuning uchun uni biznes egasi yoqadi ([biznes egasi qo'llanmasi](ega-pos-sozlash.md)).

**Internet uzilsa:** matn serverdan olinadi, shuning uchun bo'limda "Internet kerak" chiqadi — aloqa tiklangach **Qayta
urinish**. **Yuborish** paytida aloqa uzilsa, "Aloqa yo'q: tasdiq yuborilgani noma'lum" deb yoziladi. Yana bosing: so'rov
aynan o'sha bo'lib ketadi, mehmonga ikki marta bormaydi.

### Oldindan buyurtma

Bron sahifasida yoki formada **Oldindan buyurtma** bo'limi: osh, qozon kabob, set oldindan buyuriladi.

1. **Qo'shish** → taomni tanlang → miqdor (kg bo'lsa klaviatura).
2. **Tayyor bo'lish vaqti**ni tanlang: **Kelishida**, **+30 daqiqa**, **+1 soat**, **+2 soat** (yoki vaqtni qo'lda).
3. Oshxona ekrani taomni shu muddatdan oldin **Oldindan buyurtmalar** bo'limida ko'radi ([oshxona qo'llanmasi](oshxona-ekrani.md#10-oldindan-buyurtmalar)).

### Zaklad

Tarifda **Zaklad** bo'lmasa, **Zaklad olish** o'chiq turadi (**Asosiy tarifda bor**); oldin olingan zakladni qaytarish,
ushlab qolish va schyotga ayirish ishlayveradi.

Bron sahifasida **Zaklad** bo'limi:

1. **Zaklad olish** → **Zaklad summasi** → to'lov turi (naqd, karta, QR; karta bo'lsa tur va tranzaksiya raqami). Zaklad — to'lov:
   uni **to'lov olish ruxsati** bor xodim oladi (yoki menejer PIN'i bilan). **Naqd** zaklad kassa qutisiga tushgani uchun faqat **ochiq
   smena** bor kassada olinadi (smena yo'q bo'lsa "Zakladni kassada oling: naqd zaklad ochiq smenali kassada olinadi" deydi: avval smenani
   oching) va shu smenaning X/Z ida chiqadi. Hostes zaklad olmaydi.
2. **Zakladni olish**. **Bo'nak cheki** chiqadi (QR va fiskal belgisiz). Bron "So'rov" bo'lsa, tasdiqlanadi.
3. Zaklad bron sahifasida ko'rinadi: **Olingan**, **Mavjud (ayiriladi)**.

Kechqurun schyot to'lashda zaklad **Zaklad** to'lov turi sifatida birinchi taklif qilinadi. Sotuv cheki baribir **to'liq summaga**
chiqadi, zaklad undagi "oldindan to'langan" qism bo'ladi — shuning uchun hech narsa ikki marta hisoblanmaydi.

**Zakladni qaytarish** (bron bekor bo'lsa) — bron sahifasida zaklad yonidagi **Qaytarish**: sabab ("Mijoz bekor qildi", "Xona band
bo'lib qoldi"), menejer tasdig'i. Naqd bo'lsa, kassa qutisi ochiladi va summa kassadan chiqqan hisoblanadi. Kassa hisobida
naqd kam bo'lsa, kassa bir marta ogohlantiradi ("Kassada pul kam"): pul haqiqatan bo'lsa — **Baribir qaytarish** (menejer PIN'i
qayta so'ralmaydi), bo'lmasa — **Yo'q** (zaklad o'zgarmaydi). Javob kelmasa, sahifada "Oxirgi so'rovning javobi kelmadi"
va so'rovning summasi turadi: mijozga pul berishdan oldin **Javobini so'rash** ni bosing. Kassa serverdan tekshiradi. Zaklad
qaytarilgan bo'lsa, quti ochiladi (ikki marta qaytarilmaydi). Qaytarilmagan bo'lsa, kassa so'raydi: **Hozir bajarish** yoki
**Kerak emas**. **Ushlab qolish** ni bossangiz ham avval shu aniqlanadi. Buni o'sha kassir ilovani yopmasdan qilsin: ilova
yopilsa yoki boshqa xodim kirsa, eslatma o'chadi.

**Zakladni ushlab qolish** (mehmon kelmadi yoki kech bekor qildi) — **Ushlab qolish**: sabab ("Mehmon kelmadi", "Kech bekor
qildi"), menejer tasdig'i. Bu faqat bron bekor, "Kelmadi" yoki yakunlangan bo'lsa mumkin. Zakladni qaytarish yoki ushlab qolishni
bron hal qilinmaguncha qoldirmang: "Zaklad hal qilinmagan" ogohlantirishi turadi.

Qaytarilgan zakladga odatda chek chiqmaydi; ushlab qolingan zakladga chek chiqishi buxgalter qaroriga bog'liq
([biznes egasi qo'llanmasi](ega-pos-sozlash.md#3-fiskal-sozlamalar)).

### "Keldi"

Mehmonlar kelganda:

1. **Bronlar** → bronni oching.
2. **Keldi** ni bosing. Buyurtma ochiladi: xona, mehmonlar soni, oldindan buyurtma qatorlari (ushlab turilgan va muddati bilan)
   va zaklad buyurtmaga bog'lanadi. Xona puli tarif bo'yicha qo'shiladi.
3. Buyurtma ekrani ochiladi. Davom eting: taom qo'shish, yuborish.

Bron allaqachon "Keldi" bo'lsa, tugma **Buyurtmani ochish** bo'ladi. Mehmonlar soni bronda yozilgan sondan farq qilsa, buyurtma
ekranida tepadagi **N mehmon** tugmasi bilan o'zgartiring.

Boshqa tugmalar: **Tasdiqlash** (so'rov uchun), **Kelmadi** (bron vaqti boshlangach; xona bo'shaydi), **Bekor qilish** (sabab
bilan: "Mijoz bekor qildi", "Sana o'zgardi", "Telefon javob bermadi"), qalam belgisi — tahrirlash.

## 16. Nasiya va qarz to'lovi

Nasiya — mijoz hozir to'lamay, keyin to'laydigan hisob. Faqat oldindan ochilgan **nasiya hisobiga** yoziladi: ismi yoki guruh nomi,
telefon, limit. Hisobni menejer yoki biznes egasi ochadi.

### Nasiyaga yopish

1. Schyot to'lovida **Nasiya** ni tanlang.
2. **Telefon yoki ism** yozib **Qidirish**. Hisob ro'yxatda chiqadi: `qarz …`, `yana … mumkin`.
3. Hisobni bosing. **Nasiyaga yoziladi** maydonida summani tekshiring. Limit yetmasa: "Limit yetmaydi: yana … nasiya mumkin".
4. To'lovni tasdiqlang → **menejer PIN'i** (nasiya doim menejer tasdig'i bilan).

Hisob topilmasa va sizda hisob ochish ruxsati bo'lmasa, menejerni chaqiring: kassirda **Yangi hisob** tugmasi chiqmaydi.
Tarifda **Nasiya** bo'lmasa (Start), yangi hisob ochib bo'lmaydi: **Yangi hisob ochish** o'chiq va yonida **Asosiy tarifda bor**
yozuvi turadi. Mavjud hisobga nasiyaga yozish va qarz to'lovi tarifga bog'liq emas.
Bloklangan hisobga yangi nasiya yozilmaydi.

Nasiyaga yopilganda kassaga pul tushmaydi. Sotuv cheki baribir **to'liq summaga** chiqadi (to'lovgacha kechiktirilmaydi). X
hisobotda nasiya "Pul emas (bugun kassaga tushmagan)" qatorida alohida ko'rinadi.

**Korxona hisobi (stolovaya).** Korxonaning xodimi talon kodi bilan ovqatlansa, **Nasiya** ichida **Korxona** rejimi: kod yoki telefon, bugun qancha qolgani ko'rinadi, menejer PIN'i odatda kerak emas. Batafsil: [tolov-va-chek.md](tolov-va-chek.md#8-korxona-hisobi-kassada).

### Qarz to'lovi

Mijoz qarzini to'lashga kelsa:

1. **Nasiya** bo'limini oching. Chapda qarzdorlar ro'yxati: **Jami qarz**, **N qarzdor**. Qidiruv: **Telefon yoki ism**;
   **Faqat qarzdorlar** filtri.
2. Hisobni tanlang. O'ngda **Qarz**, **Limit**, **Yana mumkin** va ko'chirma: **30 kun**, **90 kun**, **Hammasi**
   (**Boshida**, **Nasiyaga yozilgan**, **To'langan**, **Oxirida**).
3. **Qarz to'lovi** → summa (qarzdan ko'p bo'lmaydi), to'lov turi (naqd, karta, QR; karta bo'lsa tur va tranzaksiya raqami).
4. **Qabul qilish**. **Kredit cheki** chop etiladi (QR va fiskal belgisiz), qolgan qarz ko'rsatiladi.

Qismlab to'lash mumkin: har bir to'lovga alohida kredit cheki chiqadi. Aloqa uzilsa, "Qayta yuborish xavfsiz — ikki marta
yozilmaydi".

Hisob ochish va limitni o'zgartirish (**Yangi hisob**, **Tahrirlash**) — menejer va biznes egasi uchun. Hisobni to'xtatsa, yangi nasiya
berilmaydi, lekin qarz to'lovi qabul qilinaveradi.

### Nasiya eslatmasi

Qarzdorga Telegram orqali eslatma faqat **qo'lda** yuboriladi. Tugma filialda nasiya eslatmasi yoqilgan bo'lsa va sizda
**Nasiya hisoblari** ruxsati bo'lsa (biznes egasi, menejer yoki biznes egasi ruxsat bergan kassir) chiqadi. **Nasiya** bo'limida qarzdorni tanlab
**Eslatma yuborish** ni bosing: xabar matni ko'rinadi, **Telegramga yuborish** uni yuboradi. Telegrami yo'q mijozga
**Matndan nusxa olish** bilan matnni olib, o'zingiz yuboring. Bitta mijozga eslatma bir necha kunda bir marta, faqat
09:00-21:00 oralig'ida va restoranga kuniga 50 tadan ko'p emas; yuborib bo'lmasa, sababi oynada yoziladi.

## 17. Onlayn buyurtmalarni qabul qilish

Telegram yoki ilovadan kelgan buyurtmalar **Navbat** bo'limida **Yangi onlayn buyurtmalar (N)** ro'yxatida chiqadi. Click,
Payme yoki Paylov bilan to'langan buyurtma o'zi qabul qilinadi: u bu ro'yxatga tushmaydi, darhol **Ochiq buyurtmalar** da
chiqadi. Hali to'lanmagan onlayn buyurtma hech bir ro'yxatda yo'q: to'langach keladi.

**Ovoz** har bir yangi onlayn buyurtmaga bir marta chalinadi: qabul qilishingizni kutayotganiga ham, to'langani uchun o'zi
qabul qilinganiga ham. **Sozlamalar** da o'chirish mumkin.

- Ovoz **Navbat** bo'limi kassa yoqilgandan keyin kamida bir marta ochilgan bo'lsa chalinadi (keyin boshqa bo'limda
  ishlasangiz ham). Ochganingizda ro'yxatda turgan buyurtmalarga ovoz yo'q: ularni ko'zdan kechiring.
- Aloqa uzilgan payt kelgan buyurtmaga ovoz aloqa qaytgach chalinadi.
- Kassaning o'zida ochilgan buyurtmaga va panelda yoki telefonda kimdir qabul qilgan naqd buyurtmaga ovoz yo'q.

Har kartochkada: raqam (`#E101`), qayerdan kelgani, turi (**Yetkazish**, **Olib ketish**, **Zalda**), to'lov, taomlar, mijoz izohi
(**Izoh:**). Qancha vaqt o'tgani ham yoziladi: **Hozir keldi**, "5 daq oldin". Qabul qilinmay N daqiqadan oshsa (standart
3 daqiqa), kartochka sariq bo'ladi: "… qabul qilinmadi — 3 daqiqadan oshdi".

- **Qabul qilish** — "Qabul qilindi: #E101." va oshxona buyurtmani qayerdan bilishi: "Oshxona cheki shu kassadan chiqadi", "Oshxona cheki «Kassa 2»
  kassasidan chiqadi; chiqmasa, shu yerda xabar chiqadi", "Oshxona ekranida ko'rinadi" yoki "Oshxonada ekran ham, printer ham yo'q:
  buyurtmani oshxonaga o'zingiz ayting". Vaqtga olingan buyurtma oshxonaga keyinroq, vaqtiga qarab ketadi. Mijozga xabar ketadi.
- **Rad etish** — sabab tanlanadi: **Taom qolmagan**, **Restoran yopiq**, **Mijoz so'rovi**, **Kuryer yo'q**, **Boshqa sabab**.
  Kassirga menejer tasdig'i kerak. Mijozga xabar boradi.

Qabul qilingan onlayn buyurtmaning keyingi qadamlari (tayyor, kuryer, yetkazish) — panelda yoki Mini App'da
([panel qo'llanmasi](hamkor-panel.md#4-buyurtmalar-sahifasi)). Kassada ular ochilmaydi: "Onlayn buyurtma: oshxonada. Holatini
oshxona ekrani va hamkor panelida ko'rasiz." Faqat **naqd olib ketish** buyurtmasi ochiladi: uning puli kassada olinadi.

### Onlayn buyurtma pulini olish

Mijoz Mini App yoki ilovada **olib ketish** va **naqd** ni tanlagan bo'lsa, pulni siz olasiz:

1. **Navbat** → **Ochiq buyurtmalar** → buyurtma yonidagi **Pulni olish** (yoki **Tez kassa** dagi **Tayyor** ro'yxatida, raqam yonida).
2. Buyurtma ekranida yana **Pulni olish** → to'lov turi: naqd, karta, QR yoki aralash, oddiy schyotdagidek.
3. Sotuv cheki va fiskal chek kassadan chiqadi, buyurtmada **Puli olingan** belgisi turadi. Endi uni mijozga topshiring.

- Summa buyurtma berilgandagi summa: promokod va keshbek allaqachon ayirilgan. Kassada chegirma berilmaydi va hisob bo'linmaydi.
- Pul smenangizga tushadi; X va Z da alohida qatorda ham ko'rinadi: **Onlayn buyurtma puli** ([18-bo'lim](#18-kirim-chiqim-x-va-z-hisobot)).
- Pul olinmasdan topshirib yuborilsa, topshirish to'xtamaydi, faqat aytiladi. Bunday buyurtma topshirilgan kuni **Bugun yopilgan** da
  **Puli olinmagan** belgisi bilan turadi (kecha bugunga buyurtma qilingan bo'lsa ham): bosib, pulini olish mumkin. Smena tungi kun almashganda ham
  yopilmagan bo'lsa, u yopilguncha olinadi. Keyingi kuni olib bo'lmaydi: o'sha kunning hisoboti chiqib bo'lgan.
- Pul olingan, lekin fiskal chek hali kutilayotgan bo'lsa, qatorda **Fiskal chek kutilmoqda** turadi, **Pulni olish** esa yo'q: mijozdan ikkinchi marta
  so'ramang.
- To'lov turini adashib tanlasangiz (naqd o'rniga karta), **Pulni qaytarish** bilan hammasini qaytaring: buyurtma hali topshirilmagan bo'lsa, unda
  yana **Pulni olish** chiqadi. Aralash to'lovda hamma qismi qaytarilgach chiqadi. Kecha olingan pulda ham shunday: kechagi hisobot
  o'zgarmaydi, qaytarish va yangi to'lov bugungi smenada turadi.
- Bir mijozning bir nechta buyurtmasi bo'lsa, har birining puli alohida olinadi (har birining o'z cheki bor).
- Ilovada to'langan (Click, Payme) buyurtmadan pul olinmaydi. **Yetkazish** buyurtmasining naqd pulini kuryer oladi.
- Puli olingan buyurtma keyin bekor qilinsa (kassada, panelda, Telegram'da), **Bugun yopilgan** da qizil **Pul qaytarilmagan** belgisi va
  qaytariladigan summa turadi. Bosing va **Pulni qaytarish** bilan qaytaring ([14-bo'lim](#14-pulni-qaytarish)). Smena yopilgan bo'lsa, u
  **Smena** → **Mijozga qaytariladigan pul** da turadi: pul bugungi smenadan qaytadi. Mijozga pulni
  restoran qaytarishi aytilgan; siz qaytargach, unga "pulingizni qaytardi" xabari boradi. Mijoz shikoyat bilan pulini so'rasa ham shunday qaytariladi.
- Puli olingan, hali topshirilmagan buyurtma **Navbat** da **Puli olingan** belgisi bilan turadi, internet bo'lmasa ham.
- **Internet bo'lmasa** bu pul olinmaydi: buyurtma boshqa joyda to'langan yoki bekor qilingan bo'lishi mumkin. Internet qaytishini kuting.

**Navbat** bo'limidagi boshqa ro'yxatlar:

- **Fiskal chek kutilmoqda (N)** — [13-bo'lim](#13-fiskal-chek-va-fiskal-chek-kutilmoqda).
- **Ochiq buyurtmalar (N)** — qayerdan kelganidan qat'i nazar hamma ochiq buyurtma, filtr: **Hammasi**, **Zal**, **Olib ketish**, **Onlayn**. Tepada jami summa. Kassa
  buyurtmasini bosing — u ochiladi.
- **Bugun yopilgan (N)** — chek nusxasi, pulni qaytarish va to'liq qaytarilgan buyurtmani bekor qilish uchun. Belgilar:
  **Pul qaytarilgan**, **Bekor qilingan**, **Pul qaytarilmagan** (bekor qilingan onlayn buyurtma, puli hali kassada).

### Bugun yopilgan buyurtmani topish

Ro'yxatda shu filialning bugungi hamma yopilgan buyurtmalari bor, yangisi tepada: pastga aylantirsangiz qolgani chiqadi. **Tez kassa**
ekranida shu ro'yxat tepadagi qidiruv tugmasi (**Bugun yopilgan buyurtmalar**) bilan ochiladi.

- Ro'yxat tepasidagi **Chek yoki talondagi raqam** maydoniga mehmon qog'ozidagi raqamni yozing: talon raqami (`17`), chekdagi
  kod (`#` bilan yoki usiz, bir qismi ham bo'ladi) yoki internetsiz chekdagi `K1-017`. Aynan shu raqam birinchi turadi.
- Kuniga 300 tadan ko'p bo'lsa, ro'yxatda oxirgi 300 tasi turadi ("300+"). Oldingisini raqami bilan qidiring: kassa serverdan so'raydi.
- **Internetsiz** kassa o'zida borini ko'rsatadi va tepada shuni yozadi: oxirgi yuklangan ro'yxat (soati bilan) va shu kassada
  keyin yopilganlar. Chek nusxasi shu kassada to'langan buyurtmaga chiqadi; boshqa kassanikini internet qaytgach oching.
  Pulni qaytarish internet bilan.
- Kechagi va undan oldingi buyurtmalar bu yerda yo'q.

## 18. Kirim-chiqim, X va Z hisobot

**Smena** bo'limi smena ochiq bo'lganda: **Smena ochiq** (savdo kuni, ochilgan vaqt), **Sof tushum**, **Cheklar** soni, **Kassadagi
naqd**, to'lov turlari bo'yicha summalar. **Olingan pul, lekin tushum emas** ostida qarz to'lovlari va zakladlar. **Naqd pul hisobi**
kartochkasi kassadagi naqdni qatorma-qator ko'rsatadi: boshlang'ich + kirganlari − chiqqanlari = **Kutilgan naqd**. Qog'oz va
qalam bilan qo'shsangiz ham shu chiqadi.

### Kassaga kirim va chiqim

Kassadan pul chiqsa yoki kirsa — **albatta yozing**, aks holda kunlik hisob tushmaydi.

- **Kirim**: **Maydalash puli**, **Restoran egasidan**, **Boshqa**.
- **Chiqim (bozorlik, ish haqi)**: chiqim turini tanlang:
  - **Bozorlik** — **Bozorlik**, **Go'sht**, **Non**, **Xo'jalik mollari**, **Boshqa**.
  - **Ish haqi** — **Kunlik ish haqi**, **Avans (xodimga)**, **Mukofot**. **Kimga** — xodimni tanlang (majburiy), shunda kassa
    kamomadi "ish haqi" deb adashib ketmaydi.
  - **Boshqa chiqim** — **Inkassatsiya**, **Restoran egasiga berildi**, **Xo'jalik**, **Kommunal**, **Boshqa**. **Restoran egasiga berildi** va **Inkassatsiya**
    hisobotlarda xarajatga qo'shilmaydi: o'z qatorida, "xarajat emas" deb turadi. Shuning uchun restoran egasiga bergan pulni **Boshqa** deb yozmang.

Naqd **choy pulini** ofitsiantga berish esa **Chiqim** dan emas, **Smena** ekranidagi alohida **Choy pulini berish** tugmasidan (u **Kirim** va
**Chiqim** yonida turadi; **Choy puli** imkoniyati yoqilgan va kassada naqd choy puli bor bo'lsa ko'rinadi). Buning uchun menejer ruxsati
(**tips.manage**) yoki **menejer PIN'i** kerak (kirim-chiqim ruxsatiga qo'shimcha: tugma bosilganda ilova PIN so'raydi). Oynada **Kassadagi naqd choy puli**, **Oldin berilgan**
va **Berilmagan** ko'rinadi; **Kimga** — xodim, **Summa**, **Izoh**, keyin **Berish**. Berilgan summa kassadagi berilmagan naqd choy
pulidan va xodimga shu kun uchun tegishli naqd choy pulidan (shaxsiy choy puli + yopilgan umumiy puldan ulushi − allaqachon berilgani) oshmaydi. Qoidada choy puli ish haqiga kirsa, berilgani hisob-kitobdan ayriladi. X va Z da u
ish haqi qatoriga kirmaydi ([choy-puli-va-ish-haqi.md](choy-puli-va-ish-haqi.md#5-kassadan-tolash-va-choy-pulini-berish)). Internetsiz
rejimda kirim-chiqim kabi bu tugma ham ishlamaydi.

**Summa**ni yozing, **Boshqa** bo'lsa **Izoh** majburiy ("nimaga berildi"). Chiqim kassadagi naqddan oshmaydi.
**Kirim qilish** / **Chiqim qilish** — kassir o'zi qiladi, menejer kerak emas. Kassa qutisi ochiladi. Har yozuv jurnalga
tushadi (kim, qancha, nima uchun).

**Katta chiqim.** Bitta chiqim biznes egasi belgilagan summadan (standart 500 000 so'm) kam bo'lmasa, oynada "Katta chiqim: biznes egasiga xabar
boradi." yoziladi va biznes egasiga Telegram'ga xabar boradi. Chiqim baribir yoziladi — bu faqat ogohlantirish.

Biznes egasi kirim-chiqim ruxsatini kassirdan olib qo'ygan bo'lsa, oldingidek menejer PIN'i so'raladi.

### Mijozga qaytariladigan pul

RIZQIM orqali kelgan **naqd** buyurtma puli qaytarilishi tasdiqlansa, u **Smena** ekranida **Mijozga qaytariladigan pul** degan
kartada chiqadi: buyurtma raqami va summa. Mijoz kelganda **Pulni berish** ni bosing va tasdiqlang: kassa qutisi ochiladi, pul shu
smenadan chiqim bo'lib yoziladi, mijozga xabar boradi. Buni **Chiqim** qilib yozmang, aks holda pul ikki marta chiqadi. Javob
kelmasa, shu tugmani yana bosing: ikki marta yozilmaydi.

Shu kartada **kassada to'langan**, keyin bekor qilingan onlayn buyurtma ham chiqadi, puli kecha olingan bo'lsa ham. Unda
**Schyotni ochish** ni bosing, keyin **Pulni qaytarish** ([14-bo'lim](#14-pulni-qaytarish)): tugmaning o'zi pul bermaydi.

Qaytariladigan pul bo'lmasa, karta ko'rinmaydi. Internet yo'qligida
tugma ishlamaydi.

### X hisobot

X — smenani yopmasdan oraliq hisobot. **X hisobot** tugmasi: savdo (cheklar, qaytarilgan, sof tushum), to'lov turlari va karta
turlari, **Chegirmalar**, **Pul emas (bugun kassaga tushmagan)** — zakladdan ayirilgani va nasiya, **Zaklad va nasiya**, **Qayerdan kelgan**, ofitsiantlar,
**Kassa (naqd)** — har kirim va chiqim o'z qatorida (naqd sotuv, qarz to'lovi, bron zakladi, xarajatlar, restoran egasiga berilgani) — va oxirida **Kassada bo'lishi kerak**. **Chop etish** ni bosing. Istalgan vaqt olish mumkin.

**Onlayn buyurtma puli (N)** — Mini App va ilova buyurtmalaridan kassada olingan pul, **shundan naqd** qatori bilan. U tushumning,
to'lov turlarining va kassadagi naqdning **ichida**: ustiga qo'shmang. Bunday pul bo'lmasa, qator chiqmaydi.

Choy puli yoqilgan filialda X va Z da **Choy puli (tushum emas)** alohida bo'lim bor, **Ofitsiantlar** dan keyin: **Jami (N)**, to'lov usullari,
**Shaxsiy**, **Umumiy choy puli**, **Biriktirilmagan**, xodimlar, **Tuzatishlar**, **Xodimlarga berildi**. U savdo jamiga **kirmaydi**.
Naqd choy puli esa **Kassa (naqd)** bo'limida **Choy puli (naqd)** qatori bilan kassadagi kutilgan naqdga **qo'shiladi**, xodimga berilgani
**Choy puli berildi** qatorida (minus) ayriladi. Chop etilgan X va Z da ham shu qatorlar bor. Tuzatish kutilgan naqdga tegmaydi.

**Ofitsiantlar** bo'limida har ofitsiantning smenadagi sotuvi turadi. Stol boshqa ofitsiantga o'tgan bo'lsa, sotuv biznes egasining **Stol boshqa
ofitsiantga o'tsa, sotuv** sozlamasi bo'yicha yoziladi ([choy-puli-va-ish-haqi.md](choy-puli-va-ish-haqi.md#stol-boshqa-ofitsiantga-otsa-sotuv-kimga)).

### Z — smenani yopish

Kun oxirida:

1. Ochiq buyurtmalar qolmaganini va "Fiskal chek kutilmoqda" yo'qligini tekshiring.
2. **Smena** → **Smenani yopish (Z)**.
3. **Kassadagi naqdni sanang**: kupyuralar (200 000 dan 100 gacha) bo'yicha sonini kiriting. **Sanalgan** va **Farq** ko'rinadi:
   **Farq yo'q**, **Kamomad** yoki **Ortiqcha**.
4. **Smenani yopish (Z)** → "Smena yopildi. Z-hisobot chop etildi."

Z hisobotda yopish raqami (`Z-12`), smenadagi **Chegirmalar** summasi, kutilgan naqd, sanalgan naqd va farq bor. Biznes egasiga qisqa xulosa Telegram'ga boradi.

**Yetkazishdan naqd: Dilshod** qatori *(yangi imkoniyat yoqilgan restoranda, X da ham)*: xodim buyurtmani o'zi yetkazib, olgan naqd pul.
Bu pul xodimda, kassa hisobiga kirmagan.

**Smena yopilmasa** — "Smena yopilmadi" va sababi chiqadi:

- **Ochiq buyurtmalar: N ta** — ularni to'lang yoki bekor qiling. Ular **Zalga qaytish** orqali ko'rinadi.
- **Fiskal kutayotgan cheklar: N ta** — chek chiqishini kuting yoki **Qayta urinish**.

**«Cheki chiqmagan sotuvlar bor»** *(yangi imkoniyat yoqilgan bo'lsa)*: pul olingan, faqat chek yo'q. Sonini va summasini
o'qing, keyin **Smenani yopish** (menejer kerak emas) yoki **Navbatga o'tish** (avval qayta urinib ko'rish). Chek keyin
chiqadi; Z'da «Cheki chiqmagan sotuvlar» qatori turadi.

Ochiq buyurtma ertaga ham qolishi kerak bo'lsa (masalan, xona ertaga yopiladi), menejer **Majburan yopish** ni bosadi: sabab
("Xona ertaga yopiladi", "Chek keyin chiqadi", "Kassir almashdi") va menejer tasdig'i bilan. Ochiq buyurtmalar keyingi smenaga o'tadi.

Smena kuni kalendar kundan alohida: standart bo'yicha **savdo kuni** ertalab soat 05:00 da boshlanadi. Shuning uchun tun yarmidan
keyingi savdo oldingi kunga kiradi.

## 19. Printer sozlamalari

**Sozlamalar** bo'limi → **Printerlar**. Printerlarni biznes egasi panelda qo'shadi ([biznes egasi qo'llanmasi](ega-pos-sozlash.md#7-sexlar-va-printerlar)).
Bu yerda siz ularni tekshirasiz. "Bu kassa uchun printer sozlanmagan" yozilsa, biznes egasiga ayting.

Har printer kartochkasida: vazifasi (**Chek va schyot**, **Sex oshxona cheki: Mangal**, **Yorliq**), ulanish (**LAN**, **USB (Windows)**,
**Ichki printer (Sunmi)**, **Bluetooth**), qog'oz eni (mm), holati.

Tugmalar:

- **Holatini tekshirish** — printer javob beryaptimi.
- **Sinov chop etish** — sinov sahifasi chiqadi. Printer o'zgargach yoki chek qiyshiq chiqsa foydali.
- **Qayta yuborish** — chop etilmay qolgan ishlarni qayta yuboradi ("Chop etilmadi: 2 ta").
- **Matnni rasm sifatida** — faqat "Oddiy" harflarda (quyida) va yorliq printerida ko'rinadi: printer o'zbek harflarini noto'g'ri
  chiqarsa (savol belgilari, "kvadratlar") yoqing. Shu kassada saqlanadi.
- Qog'oz eni — 58 yoki 80 mm. Chek tor yoki keng chiqsa o'zgartiring. Chek qog'ozi kamida 55 mm bo'lsin.

**Cheklar ko'rinishi** (shu kassada saqlanadi, namunasi yonida ko'rinadi):

- **Sotuv cheki: Sodda / To'liq.** Sodda — restoran nomi, joy, taomlar, jami va to'lov. To'liq — manzil va taomlarning MXIK, QQS
  ma'lumoti bilan. Qaytarish, bo'nak va kredit cheklari ham shunday. Restoran fiskal chek bera boshlagach chek doim to'liq chiqadi.
- **Oshxona cheki: Sodda / To'liq.** To'liqda sex nomi va "1-yuborish" yoziladi. Yuborish — taomlar oshxonaga nechanchi marta
  ketgani: mehmon keyin yana buyurtma bersa, oshpaz "2-yuborish" ni ko'rib, bu yangi taomlar ekanini biladi. Shuning uchun
  "2-yuborish" Soddada ham yoziladi; buyurtma bir necha sexga ketsa, sex nomi ham.
- **Harflar: Chiroyli / Oddiy.** Chek juda sekin chiqsa yoki printer eski bo'lsa "Oddiy" ni tanlang.

Chop etishni kassaning o'zi bajaradi (LAN yoki USB orqali), server emas: internet uzilsa ham oshxona cheki chiqaveradi.

**Yorliq printeri** (stiker va paket yorlig'i, fast food): biznes egasi uni **Vazifasi: Yorliq** bilan qo'shadi, kassa unga stikerni o'zi
chiqaradi. **Sinov chop etish** bilan tekshiring; stiker chiqmasa to'lov baribir o'tadi, stiker kutib turadi va **Qayta yuborish**
bilan yuboriladi ([fast-food.md](fast-food.md#6-stiker-va-yorliq-printeri)).

**Printerni topish, Bluetooth va USB printer, skaner, kassa qutisi** va **ichki Wi-Fi** (internet uzilsa ham zal ishlaydi) — [uskunalar.md](uskunalar.md).
<!-- TEKSHIRILMAGAN: "Printerni qidirish", "Sinov cheki" va ichki Wi-Fi hozir yozilmoqda; ularning ekran yozuvlari farq qilishi mumkin -->

**Ofitsiant schyot so'raganda schyot o'zi chiqadi** (filial sozlamasi, standart yoqiq): kassa uni o'zining chek printerida (yoki biznes egasi
tanlagan schyot printerida) chop etadi, siz hech narsa bosmaysiz. Bu fiskal chek emas, faqat hisob; buyurtmani qulflamaydi. Chiqmasa
"Chop etilmadi" banneri chiqadi: **Qayta urinish**. Ofitsiant yana nusxa so'rasa, u **NUSXA** yozuvi bilan chiqadi. Batafsil:
[uskunalar.md](uskunalar.md#8-schyotni-avtomatik-chiqarish).

**Ovoz:** **Yangi onlayn buyurtma ovozi** — yoqish/o'chirish, **Sinab eshitish**.
**Qurilma:** nomi, filial, qurilma raqami, kirgan xodim va **Oshxona cheklari** — ofitsiant va onlayn buyurtmalarning oshxona cheki har
sex uchun qaysi printerdan va qaysi kassadan chiqishi.

## 20. Internet uzilsa

Internet (yoki server) uzilsa, kassa **internetsiz rejimga** o'tadi va savdo to'xtamaydi. Bu qisqa uzilish uchun: bir necha
daqiqadan bir-ikki soatgacha (bir necha soat ham bo'ladi). To'liq internetsiz tizim emas. Shart: kassa va printer elektr bilan
ishlayapti, faqat internet yo'q (elektr o'chishidan UPS himoya qiladi). Bosib chiqarib osib qo'yish uchun bir sahifalik
qisqa varaq: [internet-uzilsa.md](internet-uzilsa.md).

**Qanday bilasiz.** Ish ekrani tepasida lenta chiqadi: **Internetsiz rejim: sotuv davom etadi**. Uning ostida — **Hali yuborilmagan: N ta
yozuv (M ta yangi buyurtma)**: serverga hali yetib bormagan yozuvlar soni, eng eskisi qancha oldin va oxirgi aloqa vaqti. 15
daqiqadan keyin lenta sariq bo'ladi ("aloqa 15 daqiqadan ko'p yo'q"), 2 soatdan keyin qizil ("menejerga ayting"). Tepadagi aloqa
belgisi — **Server javob bermayapti**.

**Nima ishlaydi:**

- Zal xaritasi: oxirgi holat va kassada qilingan o'zgarishlar.
- Yangi buyurtma: olib ketish, zal, xona, **Tez kassa**. Raqami kassaning o'zidan beriladi, masalan **#K1-001**.
- Uzilishdan oldin ochilgan buyurtmalar (kassada saqlangan bo'lsa): yangi taomlar qo'shish.
- Oshxonaga yuborish (oshxona cheki LAN printerga chiqadi), yuborilmagan taomni o'chirish, **Berildi**. Bu asosiy kassa bo'lsa,
  ofitsiantlar Wi-Fi orqali yuborgan taomlarning oshxona cheki ham shu kassadan chiqadi. Internet qaytgach oshxona cheki takror chiqmaydi.
- **Bitta schyot** tuzish va chiqarish. Internet uzilishidan oldin tuzilgan schyotni ham chiqarish va to'lash mumkin.
- **Bugun yopilgan** ro'yxati: kassada saqlangani, shu kassada to'langanlarga **Chek nusxasi** ([17-bo'lim](#bugun-yopilgan-buyurtmani-topish)).
- **Naqd** va **alohida bank terminali** orqali to'lov. Hamma schyot to'langach buyurtma yopiladi va stol bo'shaydi.
- **Chegirma** (schyot tuzilguncha, sabab yozib) — faqat filialda kassir chegirmasining chegarasi belgilangan va ilova internetsiz
  chegirmani qo'llab-quvvatlasa: chegaragacha, menejer PIN'isiz, **menejer ham shu chegaradan oshirolmaydi**. Kattaroq chegirma
  internet qaytgach beriladi. Ilova "Chegirma uchun internet kerak" yoki chegara haqida yozsa — chegirma internet qaytgach.

Narx — kassadagi oxirgi menyu nusxasidan; xizmat haqi, xona puli va choy-non — filial sozlamasi bo'yicha.

**Nima ishlamaydi** (tugma o'chiq yoki "Internet yo'q: bu amal internet tiklangach" yoziladi):

- Hisobni bo'lish (teng yoki taom bo'yicha): faqat bitta schyot.
- QR, bron zakladi va nasiya bilan to'lov; pulni qaytarish; eski chekni topish.
- Mehmonlar sonini o'zgartirish, ko'chirish (bitta taomni ham), birlashtirish, buyurtmani bekor qilish.
- Oshxonaga yuborilgan taomni o'chirish: internetsiz menejer tasdig'i olinmaydi.
- Kirim-chiqim, smena ochish va **Z (smenani yopish)**.
- Bronlar, nasiya hisoblari, Telegram va ilova buyurtmalari (shu jumladan ularning pulini olish).
- PIN bilan **yangi kirish** (PIN internetsiz tekshirilmaydi). Shuning uchun internetsiz paytda ekran o'zi qulflanmaydi: kassadan
  chiqmang va ilovani yopmang. Ilova qayta ochilib qolsa — [PIN'siz davom etish](#pinsiz-davom-etish-ilova-internetsiz-qayta-ochilsa).
- Ofitsiant telefoni faqat ko'rish rejimida: yangi taomni kassada kiriting (ichki Wi-Fi bo'lsa — [uskunalar.md](uskunalar.md)).

### Xodim nima qilishi kerak va nima qilmasligi kerak

**Qiling:**

- Ishlashda davom eting: buyurtma oling, oshxonaga yuboring, schyot bering, naqd yoki karta bilan to'lov oling.
- Mehmonga fiskal chek o'rniga **schyot** bering: sotuv cheki internet qaytgach chiqadi.
- Lentadagi qizil yozuvni (2 soatdan ko'p) ko'rsangiz **menejerga ayting**.

**Qilmang:**

- Ilovani yopmang, o'chirmang, ma'lumotlarini tozalamang (**Clear data**), qayta o'rnatmang.
- Kassani panelda **uzmang** ("Qurilmani o'chirish") va yangi ulash kodini kiritmang: hali yuborilmagan sotuvlar serverga yetmay qoladi.
- Telefon yoki planshetning soatini o'zgartirmang.
- Bir to'lovni "ishonchim komil emas" deb ikki marta olmang: ilova aloqa uzilganini aytsa **xuddi shu amalni qayta bosing** (pastda).

**Chek.** Internetsiz to'lovda sotuv (fiskal) cheki darhol chiqmaydi — mehmonga schyot beriladi. Internet qaytgach to'lov
serverga yetadi, fiskal chek ro'yxatdan o'tadi va kassa **sotuv chekini o'zi chop etadi**, har birini bir marta. Chek hali tayyor
bo'lmasa, tayyor bo'lganda chiqadi. Qayta kirganingizda eski cheklar qayta chiqmaydi. Chek printerida qog'oz tugagan bo'lsa,
tepada **Chek chop etilmadi** chiqadi: qog'oz qo'ying va **Qayta urinish** ni bosing. Kassa qutisi qog'oz tugagan printerda ham
ochiladi.

**Internet qaytgach.** Yozuvlar serverga o'zi, tartib bilan yuboriladi, hech narsa ikki marta yozilmaydi. Lentada "Aloqa tiklandi:
internetsiz sotuvlar serverga yuborilmoqda". Kutmaslik uchun **Yuborish** ni bosing. Hammasi yuborilgach lenta yo'qoladi, zal va
buyurtmalar serverdan yangilanadi.

**Chegaralar:**

- **Yangi buyurtma** ochish uchun kassa oxirgi 24 soat ichida serverga ulangan va menyu nusxasi 24 soatdan yangi bo'lishi kerak.
  Aks holda ilova "Internet kerak: yangi buyurtma ochilmaydi" deydi. **24 soatdan keyin ham ochiq buyurtmalarga schyot tuzish,
  naqd va karta to'lovi olish va buyurtmani yopish ishlayveradi** — to'lov hech qachon bloklanmaydi, tepada qizil lenta turadi.
- 500 ta buyurtma hali serverga yuborilmagan bo'lsa, yangi buyurtma internet qaytgach ochiladi.
- Fiskal cheklar serverga yetmay 24 soat o'tsa — ogohlantirish, 40 soatda — qizil ogohlantirish: virtual kassa 48 soatda
  bloklanadi. Menejer va biznes egasiga darhol ayting.
- Kassa soati serverdan 5 daqiqadan ko'p farq qilsa, ogohlantirish chiqadi: soatni to'g'rilang.
- **Hamma yozuv serverga yuborilmaguncha smena yopilmaydi (Z)** va **kassani uzib bo'lmaydi**: uzilsa, yuborilmagan sotuvlar yo'qolardi.

### PIN'siz davom etish (ilova internetsiz qayta ochilsa)

Internetsiz paytda PIN bilan yangi kirib bo'lmaydi. Agar kassa ilovasi internet yo'qligida qayta ishga tushsa (elektr o'chdi,
ilova yopilib qoldi), PIN ekrani shunday deydi: **"Internet yo'q: PIN bilan kirib bo'lmaydi."** Agar yaqinda (PIN bilan kirilganidan
**12 soat ichida**) shu kassada kirgan xodim bo'lsa, ekranda **Davom etish: <ism>** tugmasi chiqadi.

- Tugmani bossangiz, siz **faqat ochiq buyurtmalarni yakunlash va to'lov olish** mumkin (schyot, to'lov, buyurtmani yopish). Yangi
  buyurtma, yangi taom, taomni o'chirish va chegirma **yo'q**. Tepada lenta: **"PIN'siz davom etilmoqda: <ism>..."**.
- PIN bilan kirilganidan **12 soat o'tgach**, internet hali yo'q bo'lsa ham, to'lov olish va ochiq buyurtmani yopish (va buning
  uchun kerak bo'lsa schyot) **to'xtamaydi**; boshqa hamma ish yopiladi. Lenta: "PIN bilan kirilganiga 12 soat o'tdi: endi faqat
  to'lov olish va ochiq buyurtmani yopish mumkin... Bu to'lovlar menejer tekshiruviga tushadi."
- Internet qaytishi bilan (server birinchi marta javob berishi bilan) kassa sizni PIN ekraniga qaytaradi ("Internet tiklandi: PIN'siz
  davom etish tugadi. PIN bilan kiring."). Qurilma soati orqaga surilgan bo'lsa ham u to'xtaydi: soatni o'zgartirmang.
- Bu davrdagi to'lovlar X va Z hisobotda alohida **"PIN'siz davom etilgan"** bo'limida (to'lovlar soni va summasi) ko'rinadi. Ular
  yo'qolmaydi va rad etilmaydi; 12 soatdan keyingilari menejerga "Tekshiriladigan yozuvlar"da tekshirish uchun
  tushadi. Menejer ularni ko'rib chiqadi.
- PIN bilan kirilganidan 12 soat o'tgan bo'lsa va ilova internetsiz **qayta ochilsa**, **Davom etish** tugmasi chiqmaydi: internet
  qaytishini kuting. Ilova PIN'ni saqlamaydi.

### Zaxira: navbatni faylga saqlash va menejerga berish

Kassa yuborilmagan yozuvlarni ikki joyda saqlaydi: o'zining jurnalida va o'zining zaxira papkasida (nusxa). Shunga qaramay, agar internet **2
soatdan ko'p** yo'q bo'lsa, kassa o'zi pastda xabar chiqaradi: **"Internet uzoq vaqtdan beri yo'q. Yuborilmagan yozuvlarni faylga saqlab qo'yish
mumkin."** (tugma **Faylga saqlash**) va shu paytda **qisqa hisobot**ni chop etadi (printer sozlangan bo'lsa).

**Kassir (yoki menejer) qiladi:**

1. **Sozlamalar** → **Zaxira** kartasi → **Navbatni faylga saqlash**.
2. Ekranda: "Yozuvlar faylga saqlandi (N ta yozuv, shundan M ta to'lov)" va **fayl joyi** (papka) chiqadi. Fayl nomi
   `rizqim-navbat-....rzq`. Joyi: Android'da ilovaning zaxira papkasi (kartada yozilgan), Windows'da `Hujjatlar\RIZQIM\...`.
   Fayl katta bo'lsa bir nechta fayl yoziladi: hammasini oling.
3. Faylni **fleshkaga yoki telefonga** ko'chiring va **menejerga bering**. Faylni **ochmang va tahrir qilmang** (Bloknot ham):
   bitta belgi o'zgarsa ham server uni qabul qilmaydi.
4. Zaxira kartasi "Zaxira papkasi yo'q" yoki "Nusxa yozib bo'lmadi" desa — menejerga ayting va quyidagi **qisqa hisobot** va qog'oz
   chekingizni saqlang.

Internet qaytsa, fayl kerak bo'lmaydi (yozuvlar o'zi yuboriladi). U kassa o'chib qolsa, almashtirilsa, qayta o'rnatilsa yoki internetga
uzoq chiqolmasa uchun. Kassani **uzishdan oldin** faylni oling.

**Menejer qiladi** ([hamkor-panel.md](hamkor-panel.md): biznes egasi yoki shu filial menejeri):

1. Kompyuterda **business.rizqim.uz** ga kiring → **Qurilmalar** → **Kassadagi yozuvlar faylini yuklash**.
2. **Kassa fayli (.rzq)** maydonida faylni tanlang → **Yuklash**. Fayl kassa o'zi yuborgan bilan bir xil: ikki marta yuklash
   zararsiz.
3. Natijani o'qing: **Yozildi** (qo'shilgan), **Avval kelgan** (allaqachon bor edi), **Rad etilgan**, **Ziddiyat**, **O'tkazib
   yuborilgan**. "Fayl to'liq o'qilmadi: N ta yozuv qoldi" chiqsa — **Shu faylni yana yuklash** (qoldiq 0 bo'lguncha).
4. Rad etilgan va "Ziddiyat" qatorlari **Tekshiriladigan yozuvlar**da turadi: menejer odatdagidek ko'rib chiqadi. Olingan pul hech
   qachon tashlanmaydi.
5. Faylni imkon qadar **3 kun ichida** yuklang (kechroq bo'lsa, kassir tekshiruvi o'tmaydi: sotuvlar rad etiladi, to'lovlar menejer
   tekshiruviga yoziladi). Faylni faqat **yozuvlarini o'zi yubora olmaydigan** kassa uchun yuklang; ishlab turgan kassa uchun kerak emas.
6. Fayl rad etilsa ("Navbat fayli emas", "o'zgartirilgan", "kalit yo'q") — asl faylni kassadan qaytadan oling; hal bo'lmasa RIZQIM
   yordamiga yozing ([OPERATIONS.md](../OPERATIONS.md) 25-bo'lim).

**Qisqa hisobot (chop etiladi).** **Sozlamalar** → **Zaxira** → **Qisqa hisobotni chop etish** (yoki kassa 2 soatdan keyin o'zi
chiqaradi). Chekda: **QISQA HISOBOT — Internetsiz rejim**, uzilgan vaqt, chop etilgan vaqt, **Buyurtmalar** va **To'lovlar** soni,
**Naqd**, **Karta**, **Jami**, choy puli (agar bor), **Kassadagi naqd** (naqd + naqd choy puli) va **Karta (bank terminali)**, hamda
buyurtmalar ro'yxati (raqam va summa, "to'lanmagan" bo'lsa shunday). Pastda: "Bu fiskal chek emas. Internet qaytgach hamma yozuv
serverga yuboriladi." Uni kassadagi naqd va bank terminali jami bilan solishtiring, **menejerga bering va saqlang**: kassa butunlay
o'chib qolsa, smenani shu qog'oz va kassadagi pul sanog'i bo'yicha tiklaydi. Printer sozlanmagan bo'lsa "chek printeri sozlanmagan"
deydi: biznes egasiga ayting.

**Halol cheklov.** Faqat bitta Android kassa bo'lib, u internetsiz paytda **butunlay yo'qolsa yoki buzilsa** va faylga hech kim
saqlamagan bo'lsa, o'sha paytdan beri bo'lgan sotuvlarni faqat qog'oz qisqa hisobot va bank terminali cheklari bo'yicha qayta kiritish mumkin.
Shuning uchun uzoq uzilishda faylni va qisqa hisobotni oling.

### Yangilanish xabarlari (Yangilash va Davom etish)

Kassa serverdan ilovaning yangi versiyasi borligini bilib oladi. Xabar **hech qachon savdoni to'xtatmaydi**: smena, buyurtma,
schyot, to'lov, chek, qaytarish va internetsiz rejim versiyaga qaramay ishlaydi.

| Xabar | Qanday ko'rinadi | Nima qilish kerak |
|---|---|---|
| **Yangi versiya mavjud** | Ko'k xabar: "X versiyasi chiqdi" (izoh bilan), tugmalar **Yangilash** va **Keyinroq**; Sozlamalardagi tinch qator | Qulay vaqtda (smenalar orasida) yangilang yoki **Keyinroq** |
| **Ilovani yangilash kerak** | Qizil, yopilmaydigan xabar: "Bu versiya endi qo'llab-quvvatlanmaydi. Kassa ishlashda davom etadi: qulay vaqtda yangilang." Ilova ochilganda, smena yopilgach va smena ochish ekranida butun oyna chiqadi, **Davom etish** tugmasi bilan | **Davom etish** ni bosing va ishlang; yangilashni menejer/biznes egasiga ayting |

- **Yangilash** tugmasi o'chiq bo'lsa, tagidagi sababni o'qing: **"Avval yuborilmagan yozuvlar serverga yetsin: internet qaytishini kuting."** yoki
  **"Avval joriy to'lovni yakunlang."** Yangilash pulga tegmasligi uchun shunday. Tugma yangilash havolasini ochadi; o'rnatishni
  menejer yoki biznes egasi bajaradi (ulanish va yuborilmagan yozuvlar saqlanadi).
- **Davom etish** doim ishlaydi.
- Oshxona ekrani va mijoz ekranida faqat kichik **Yangilash kerak** belgisi bor; xabarning o'zi kassada.

Menejer uchun: yangi versiyani o'rnatishda eski o'rnatilgan ilova ustidan o'rnating (ulanish va yuborilmagan yozuvlar yo'qolmaydi); ilovani
o'chirib qayta o'rnatmang.

**Tekshiriladigan yozuvlar.** Internet qaytgach server holati ustun. Masalan, siz internetsiz taom qo'shgan buyurtmani boshqa
qurilma yopgan bo'lsa, server bu yozuvni qabul qilmaydi. Lentada "Tekshiriladigan yozuvlar: N ta — menejer ko'rib chiqsin" va **Xatolar (N)**
tugmasi chiqadi. Menejer **Sozlamalar** → **Tekshiriladigan yozuvlar** da har birini ko'radi: qo'lda to'g'rilagach **Hal qilindi**,
kerak bo'lmasa **Yopish**. Olingan pul (to'lov) rad etilmaydi.

Ro'yxatda uchraydigan sabablar:

| Yozuv | Ma'nosi |
|---|---|
| "Internetsiz sotilgan narx menyuda bo'lmagan: server narxi qo'yildi" | Kassadagi menyu nusxasidagi narx serverda o'sha paytda bo'lmagan. Taom **server narxida** yozildi, buyurtma jami kassada ko'ringanidan boshqacha bo'lishi mumkin |
| "Yozuv serverda saqlanmadi" | Yozuvda noto'g'ri yoki juda katta son bor. Menejer tekshiradi; qolgan yozuvlar yuborilaveradi |
| "Taom shu orada boshqa hisobga ko'chirilgan (Stol 7)" | Internetsiz turgan qurilma eski stoldan yuborgan, o'chirgan yoki berildi degan taom boshqa stolda. Oshxonaga **yuborilmagan** bo'lsa, o'sha stolning hisobini ochib yuboring |
| "'Shashlik'ning bir qismi (1 ta) shu orada boshqa hisobga ko'chirilgan (Stol 7)" | Eski stolda qolgani oshxonaga ketgan, ko'chgan qismi ketmagan: Stol 7 ning hisobini ochib yuboring. Kurs yuborilganda ham shunday |
| "To'liq o'chirilmadi: 'Shashlik'ning bir qismi (1 ta) … (Stol 7)" | Eski stolda qolgani o'chirildi, ko'chgan qismi Stol 7 da turibdi: u ham kerak bo'lmasa, o'sha hisobda o'chiring |
| "Qo'shimcha menyuda topilmadi" | Taomning qo'shimchasi menyudan o'chirilgan. Yozuv qabul qilinmadi |

**Narx serverda boshqacha bo'lsa.** Internet qaytgach tepada sariq lenta chiqadi: "Narx serverda boshqacha: internetsiz sotuv server
narxida yozildi" va qaysi taom qancha bo'lgani ("'Choy' internetsiz 4000 so'mdan sotilgan, serverda 5000 so'm qo'yildi").
Ochiq buyurtma va schyot serverdan o'zi yangilanadi. Mehmon hali to'lamagan bo'lsa, yangi jamini ko'rsating. O'qib
bo'lgach **Tushunarli** ni bosing. Kassa soati noto'g'ri bo'lgani uchun yozuv vaqti tuzatilgan bo'lsa, bu faqat ma'lumot uchun:
hech narsa qilish kerak emas.

**Elektr o'chsa yoki ilova yopilsa.** Kassada qilgan har bir ishingiz darhol diskka yoziladi: qayta yoqilgach yuborilmagan yozuvlar va
internetsiz ochilgan buyurtmalar joyida qoladi va internet qaytgach o'zi yuboriladi. Internetsiz qayta ochilsa, PIN bilan
kirib bo'lmaydi; yaqinda kirgan xodim uchun **Davom etish: <ism>** chiqadi ([yuqorida](#pinsiz-davom-etish-ilova-internetsiz-qayta-ochilsa)),
aks holda yangi sotuv internet qaytgach.

To'lov, qaytarish yoki kirim-chiqim paytida internet uzilsa: ilova "Aloqa yo'q: to'lov holati noma'lum" kabi yozadi. **Xuddi shu amalni
qayta bosing** — u ikki marta yozilmaydi va menejer PIN'i qayta so'ralmaydi.

## 21. Muammolar va yechimlar

| Muammo | Nima qilish kerak |
|---|---|
| Ulash kodi qabul qilinmayapti | Kod 10 daqiqada eskiradi va bir marta ishlaydi. Panelda **Yangi kod** yarating |
| Kassa o'zi **Kassani ulash** ekraniga qaytdi | Panelda bu qurilma o'chirilgan. Yangi kod bilan qayta ulang |
| Kassa (Linux kompyuterda) har ochilganda **Kassani ulash** ekranini so'raydi, ekranda «Saqlangan ulanishni o'qib bo'lmadi» yozuvi bor | Kompyuterda parollar ombori (`gnome-keyring` yoki KWallet) ishlamayapti, ulash kodi saqlanmaydi. Uni o'rnating va tizimga kirib, ishga tushiring (o'rnatish: [IT xodimi uchun](#linuxda-kalitlar-ombori)), keyin kassani qayta ulang. Android va Windows'da bu muammo yo'q |
| **PIN noto'g'ri** | Qayta tering. Ko'p xato bo'lsa kuting. Unutgan bo'lsangiz, menejer panelda yangi PIN o'rnatadi |
| Ismim PIN ekranida yo'q | Sizga PIN qo'yilmagan. Menejerdan so'rang, keyin **Yangilash** |
| Bo'limlardan biri ko'rinmayapti (**Bronlar**, **Nasiya**, **Smena**) | Lavozimingizda ruxsat yo'q. Biznes egasiga ayting |
| **Yangi bron**, **Zaklad olish** yoki **Yangi hisob** o'chiq, yonida **Asosiy tarifda bor** | Restoran tarifida bu imkoniyat yo'q. Biznes egasiga ayting: tarifni **Tarif va to'lov** sahifasida ko'radi. Kassaning to'lov, chek va smenasi ishlayveradi ([3-bo'lim](#tarif-qulflari-va-tolanmagan-hisob-faktura)) |
| Tepada sariq yoki qizil lenta: **To'lov muddati o'tdi** / **Sozlamalar yopiq** | Restoran hisob-fakturasi to'lanmagan. Biznes egasiga ayting; kassa to'xtamaydi, biznes egasi to'lagach lenta yo'qoladi |
| "PIN qo'yilgan menejer yo'q" | Menejer tasdig'i uchun menejerga PIN o'rnatilishi kerak (**Xodimlar** bo'limi) |
| To'lov: "Smena ochilmagan" / **Smenani ochish** chiqdi | [Smenani oching](#4-smenani-ochish) |
| To'lov yoki qaytarish: "Smena shu orada yopildi" | Boshqa kassa yoki menejer Z bilan smenani yopdi, pul olinmadi. Yangi smena oching va qayta bajaring |
| "Schyotning bir qismi to'langan: … Avval o'sha to'lovni qaytaring" | O'zgarish to'langan taom yoki xizmat haqiga tegadi. Avval to'lovni qaytaring ([14-bo'lim](#14-pulni-qaytarish)) |
| Birlashtirishda "Ikkala buyurtma ham boshqa-boshqa bronga tegishli" | Ikki bronning buyurtmasini birlashtirib bo'lmaydi. Alohida to'lang |
| Nasiyani qaytarishda "Nasiya hisobi topilmadi" | Menejerga ayting: u mijoz hisobini tekshiradi. Mijoz qarzini to'lab bo'lgani qaytarishga to'siq emas: ortgani uning hisobida qoladi |
| Schyot tuzilmayapti: "Avval yangi taomlarni yuboring yoki saqlang" | Buyurtmadagi yangi taomlarni **Saqlash** yoki **Yuborish** |
| Buyurtmani birlashtirib/ko'chirib bo'lmayapti | Schyot chiqarilgan yoki to'lov olingan bo'lishi mumkin; xonaga ko'chirishda xona band bo'lmasin |
| Taomni boshqa stolga ko'chirib bo'lmayapti | Taom turgan schyotga to'lov boshlangan, og'irligi kiritilmagan yoki tanlangan hisob shu orada yopilgan: [10-bo'lim](#10-kochirish-va-birlashtirish) |
| Taomni tanlab bo'lmayapti (**Tugadi**, **Stop-listda**) | Taom tugagan. Menejer stop-listdan chiqarishi yoki qozon ochishi mumkin |
| Tepada **Internetsiz rejim** | Internet yo'q, savdo davom etadi: [20-bo'lim](#20-internet-uzilsa) |
| Sotuv cheki chiqmadi (**Chek chop etilmadi**) | Qog'oz qo'ying, printerni tekshiring, **Qayta urinish** |
| Oshxona cheki oshxonaga chiqmadi (**Oshxona cheki chop etilmadi**) | **Qayta urinish**. Printer yoqilganini, LAN kabelini, qog'ozini tekshiring; **Sozlamalar** → **Sinov chop etish** |
| **Oshxona cheki chiqmadi (N)** | Oshxona cheki o'z vaqtida o'zi chiqmagan. Oshxona bilmasa **Chiqarish**, bilsa **Yopish** |
| Chekdagi harflar noto'g'ri | **Sozlamalar** → printer → **Matnni rasm sifatida** |
| **Fiskal chek kutilmoqda** | [13-bo'lim](#13-fiskal-chek-va-fiskal-chek-kutilmoqda). **Qayta urinish**; chiqmasa menejerga ayting |
| Chekda fiskal belgi va QR yo'q | Hozircha fiskal ulanish sinov rejimida; biznes egasi bilan gaplashing |
| Smena yopilmayapti | Ochiq buyurtmalar yoki kutayotgan cheklar bor — [18-bo'lim](#18-kirim-chiqim-x-va-z-hisobot) |
| Kassada kamomad yoki ortiqcha | Kirim-chiqim yozilganini tekshiring (bozorlik, ish haqi). Z hisobotdagi **Farq** ni menejerga ko'rsating |
| Onlayn buyurtma chiqmayapti | Aloqa belgisini tekshiring. **Navbat** da **Yangilash**. Ovoz yoqilganini ko'ring |
| Boshqa kassa buyurtmani o'zgartirdi | Ilova buyurtmani qayta yuklaydi; yo'qolgan o'zgarishni qayta kiriting |
| Ekran qulflanib qoldi | PIN bilan oching. Saqlanmagan yangi taomlar yo'qolgan bo'lishi mumkin: qayta qo'shing |
| Chegirma berishda menejer PIN'i so'raldi | Chegirma sizning chegarangizdan (masalan 10%) ko'p yoki schyot allaqachon chiqarilgan. Menejerni chaqiring yoki kamroq bering ([Chegirma](#chegirma)) |
| **Chegirma** tugmasi o'chiq | Internetsiz rejim yoki buyurtma yopilgan. Schyotga to'lov olingan bo'lsa, chegirma bo'lmaydi |
| Yopilgan buyurtmani bekor qilib bo'lmayapti | Faqat hamma to'lovi to'liq qaytarilgan buyurtma bekor qilinadi ([14-bo'lim](#14-pulni-qaytarish)) |

## 22. Klaviatura tugmalari

Klaviaturasi bor kassada (Windows, Linux monoblok) ko'p ishni sichqonchasiz bajarish mumkin. Ro'yxatni istalgan ish
ekranida **F1** (yoki **Ctrl+/**) ko'rsatadi.

| Tugma | Nima qiladi | Qayerda |
|---|---|---|
| F1, Ctrl+/ | Tugmalar ro'yxati | hamma ish ekranida |
| F2 | **Taom qidirish** maydoniga o'tish | tez kassa, buyurtma |
| F3 | **Zal** (filialda zal bo'lmasa — tez kassaga qaytadi) | bo'limlar |
| F4 | **Keyingi mijoz** | tez kassa (to'lovdan keyin) |
| F5 | **Hozir yuborish**: ushlab turilgan taomlarni oshxonaga | buyurtma |
| F6 / F7 | Naqd / Karta ni tanlaydi (pul olinmaydi) | to'lov |
| F8 | To'lov oynasini ochadi (**To'lash** yoki **Schyot**); pul olinmaydi | tez kassa, buyurtma, schyot |
| F9 | Schyotni yoki to'langan chek nusxasini chop etadi | schyot |
| **Ctrl+Enter** | **To'lash** — pul faqat shu tugma bilan olinadi | to'lov |
| Ctrl+1…9 | Chapdagi bo'limlar (tartib bo'yicha) | bo'limlar |
| ↑ / ↓ | Savat qatorini tanlash (avval savatni bosing) | savat |
| Ctrl+Plus / Ctrl+Minus | Tanlangan qator miqdori +1 / −1 (kg taomda ishlamaydi) | savat |
| Ctrl+Delete | Tanlangan qatorni olib tashlash | savat |
| Ctrl+N | Savatni tozalash (avval so'raydi) | tez kassa |
| Ctrl+L | Ekranni qulflash | hamma ish ekranida |
| Esc | Orqaga yoki oynani yopish; to'lovga qism qo'shilgan bo'lsa so'raydi | hamma ish ekranida |

- Oddiy **Enter** hech qachon to'lamaydi: shtrix-kod skaneri ham pul ololmaydi.
- Skaner kod yuborayotgan paytda tugmalar ishlamaydi.
- Oyna (dialog) ochiq bo'lsa faqat **Esc** ishlaydi.
- Smenani yopish (Z), pulni qaytarish, buyurtmani bekor qilish va kassani uzish uchun tugma yo'q.
- To'lov so'rovi ketayotganda yoki QR kutilayotganda **Esc** va **F1** ishlamaydi.
