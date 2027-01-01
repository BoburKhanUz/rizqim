# Hamkor paneli: biznes egasi va menejer uchun qo'llanma

Hamkor paneli (**Rizqim Hamkor**) — restoran egasi va menejeri uchun veb-sahifa. Kompyuterda yoki planshetda ishlaydi.
Buyurtmalarni qabul qilasiz, menyuni yuritasiz, xodimlarni qo'shasiz, hisobotlarni ko'rasiz.

Telefondan ishlash kerak bo'lsa, [Telegram Mini App qo'llanmasiga](mini-app-xodim.md) qarang.
Oshxona planshetini ulash — shu qo'llanmaning 8-bo'limida; oshpaz ishi — [oshxona ekrani qo'llanmasida](oshxona-ekrani.md).
Kassa tizimini (zal xaritasi, xona narxi, fiskal chek, printerlar) sozlash — [ega-pos-sozlash.md](ega-pos-sozlash.md); kassir ishi — [kassa.md](kassa.md).
To'yxona va banket (**Tadbirlar**, paket va narxlar, to'lov qoidalari, hisobot) — [toyxona.md](toyxona.md). Dark kitchen (**Brendlar**,
**Masalliqlar**, **Qayerdan qancha tushum**) — [dark-kitchen.md](dark-kitchen.md).

## Mundarija

1. [Kim nimani ko'radi](#1-kim-nimani-koradi)
2. [Panelga kirish](#2-panelga-kirish)
3. [Yuqori panel va filial tanlash](#3-yuqori-panel-va-filial-tanlash)
4. [Buyurtmalar sahifasi](#4-buyurtmalar-sahifasi)
5. [Menyu](#5-menyu)
6. [Stop-list va qozon](#6-stop-list-va-qozon)
7. [Xodimlar](#7-xodimlar)
8. [Sozlamalar va qurilmalar](#8-sozlamalar-va-qurilmalar)
9. [Filiallar va ish vaqti](#9-filiallar-va-ish-vaqti)
10. [Yetkazish hududlari](#10-yetkazish-hududlari)
11. [Hisobotlar va CSV](#11-hisobotlar-va-csv)
12. [Moliya](#12-moliya)
13. [Marketing](#13-marketing)
14. [Xatolar va yechimlar](#14-xatolar-va-yechimlar)

## 1. Kim nimani ko'radi

Chap tomondagi menyuda faqat sizga ruxsat berilgan bo'limlar ko'rinadi. Bo'lim ko'rinmasa — sizda unga ruxsat yo'q.
Ruxsatni biznes egasi beradi.

| Bo'lim | Biznes egasi | Menejer |
|---|:-:|:-:|
| Bosh sahifa | ha | ha |
| Buyurtmalar | ha | ha |
| Shikoyatlar | ha | ha |
| Menyu | ko'radi va o'zgartiradi | faqat ko'radi |
| Stop-list | ha | ha |
| Qozon | ha | ha |
| Xodimlar | ha | ha, o'zidan past lavozimlar bilan |
| Filiallar | ha, hammasi | faqat o'z filiali |
| Yetkazish hududlari | ha | yo'q |
| Sozlamalar: Restoran, Xizmat haqi | ha | yo'q |
| Sozlamalar: Qurilmalar | ha | ha |
| Kassa sozlamalari | ha | yo'q |
| Ruxsatlar | ha | yo'q |
| Hisobotlar | ha | ha |
| Moliya | ha | yo'q |

Muhim:

- Menejer filialga biriktirilgan bo'lsa, u faqat o'z filialidagi buyurtmalar, xodimlar va qurilmalarni ko'radi.
- Panel biznes egasi va menejer uchun mo'ljallangan. Kassir, ofitsiant, oshpaz va kuryer uchun alohida ilovalar bor.
- Ruxsatlar lavozimga qarab beriladi. Biznes egasi ularni **Ruxsatlar** bo'limida o'zgartirishi mumkin (masalan, menejerga Moliyani ko'rishni berish).
  Shunda menyuda yangi bo'lim paydo bo'ladi. [Ruxsatlar](#ruxsatlar-xodim-nimani-ozi-qiladi) haqida pastda.
- Menyuni menejer hozircha faqat ko'radi (keyinchalik o'zgarishi mumkin).

## 2. Panelga kirish

Parol yo'q. Telefon raqamingizga SMS kod keladi.

1. Panel manzilini oching va **Hamkor paneliga kirish** sahifasida **Telefon raqami** maydoniga raqamingizni yozing.
   Faqat +998 dan keyingi 9 ta raqamni yozing: `90 123 45 67`.
2. **Kod yuborish** tugmasini bosing.
3. SMS orqali kelgan 6 xonali kodni **SMS kod** maydoniga yozing.
4. **Kirish** tugmasini bosing.

Kod kelmasa, 60 soniya kuting va **Kodni qayta yuborish** tugmasini bosing. Raqam xato yozilgan bo'lsa, **Raqamni o'zgartirish** ni bosing.
Juda ko'p urinsangiz, "Juda ko'p urinish" xabari chiqadi. Biroz kutib, qayta urining.

**Qaysi raqam bilan kirasiz?** Faqat "kirish raqami" sifatida yozilgan raqam bilan. Biznes egasi uchun bu — restoran ochilganda yozilgan raqam.
Boshqa xodimlar uchun — [Xodimlar](#7-xodimlar) bo'limida biznes egasi yozgan raqam. Raqamingiz xodim sifatida topilmasa,
panel sababini yozadi. Biznes egasi bilan bog'laning.

**Ikki restoranda ishlasangiz.** Bitta raqam bir nechta restoranda bo'lsa, kodni kiritgandan keyin **Qaysi hisobga kirasiz?**
ro'yxati chiqadi. Restoran nomi, lavozim va filialga qarab kerakli qatorni bosing. Notanish restoranni tanlamang.

**Chiqish.** Yon menyuning pastidagi **Chiqish** tugmasi sizni tizimdan chiqaradi. Umumiy kompyuterda ishlagan bo'lsangiz, albatta chiqing.
Panel brauzerning bir nechta varag'ida ochiq bo'lsa, ular bitta kirish bilan ishlaydi: bittasida chiqsangiz, hammasidan chiqasiz (uzoq
turib qolgan varaqdan chiqsangiz ham).

**Til.** Menyudagi **Til** orqali o'zbekcha, ruscha yoki inglizcha tanlanadi.

## 3. Yuqori panel va filial tanlash

Sahifaning yuqorisida:

- **Filial** — qaysi filial bilan ishlayotganingiz. Biznes egasi va filialsiz menejer **Barcha filiallar** yoki bitta filialni tanlaydi.
  Tanlov shu brauzerda eslab qolinadi. Filialga biriktirilgan menejerda **Filialingiz: ...** deb yoziladi, tanlab bo'lmaydi.
  Buyurtmalar, hisobotlar, stop-list, qozon va taomning **Filiallar** bo'limi tanlangan filialga qarab ishlaydi. **Barcha filiallar**
  tanlangan bo'lsa, stop-list, qozon va **Filiallar** bo'limi sahifaning o'zida filialni so'raydi.
- **Jonli** — yangi buyurtmalar sahifani yangilamasdan o'zi chiqadi. **Ulanmoqda...** yoki **Har 15 soniyada yangilanadi**
  yozuvi bo'lsa, ulanish vaqtincha yo'q (yoki hali o'rnatilmoqda): ro'yxat har 15 soniyada o'zi yangilanadi. Hech narsa qilish shart
  emas. Ulanib bo'lmasa, **Ulanmoqda...** o'rniga **Har 15 soniyada yangilanadi** yoziladi.
- Karnay belgisi — yangi buyurtma ovozini o'chiradi va yoqadi (**Yangi buyurtma ovozini o'chirish** / **yoqish**).
- Menyudagi **Buyurtmalar** yonida va brauzer sarlavhasida yangi buyurtmalar soni ko'rinadi, masalan `(3)`.

## 4. Buyurtmalar sahifasi

**Bosh sahifa** — bugungi qisqa xulosa: buyurtmalar soni, tushum, o'rtacha chek, faol, yetkazilgan va bekor qilingan
buyurtmalar, eng ko'p sotilgan taomlar. Yuqorida **Hozir** bloki bor: ekrandagi holat va **Buyurtmalarni ochish** tugmasi.

Undan pastda **Kechagi kun** kartasi (hisobot ruxsati borlarga): kechagi foyda va o'tgan haftaning shu kunidan farqi. Kartani bossangiz,
nega ko'paygani yoki kamaygani so'mda yoziladi: [kunlik-hisobot.md](kunlik-hisobot.md#3a-kechagi-kun-nega-kop-yoki-kam). Kecha sotuv
bo'lmagan bo'lsa, karta chiqmaydi.

**Buyurtmalar** bo'limi — asosiy ish joyi. Sahifani ochiq qoldirsangiz, yangi buyurtmalar o'zi paydo bo'ladi.

### Ovoz

Yangi buyurtma kelsa, signal chalinadi. Brauzer ovozga faqat siz sahifaning istalgan joyini bir marta bosganingizdan keyin ruxsat beradi.
Sahifa ochilganda **Ovoz chiqishi uchun sahifaning istalgan joyini bir marta bosing** yozuvi chiqsa, shuni bajaring.
Ovozni karnay belgisi bilan o'chirasiz. Tanlov brauzerda eslab qolinadi.

### Ustunlar

Buyurtmalar ustunlarga bo'lingan. Har bir ustunda nechta buyurtma borligi yozilgan.

| Ustun | Ma'nosi |
|---|---|
| **Yangi** | Hali qabul qilinmagan. Birinchi navbatda shuni ko'ring |
| **Tayyorlanmoqda** | Qabul qilingan, oshxonada |
| **Tayyor** | Pishgan, mijoz yoki kuryer kutmoqda |
| **Yo'lda** | Kuryer biriktirilgan yoki buyurtma bilan yo'lda |
| **Bugun yakunlangan** | Bugun yetkazilgan, bekor qilingan yoki rad etilgan. Ustun nomini bossangiz, yig'iladi |

Ustun ichida eng eski buyurtma tepada turadi. Yakunlangan ustunda — eng yangisi.

**To'lov kutilmoqda.** Mijoz Click yoki Payme'ni tanlab, hali to'lamagan bo'lsa, buyurtma **Yangi** ustunining oxirida kulrang turadi:
ovoz chalinmaydi, songa kirmaydi, uni qabul qilib bo'lmaydi. Hech narsa pishirmang. Mijoz to'lasa, signal chaladi va buyurtma
**to'langan** holda o'zi **Tayyorlanmoqda** ga o'tadi. To'lamasa, 30 daqiqada yoki filial yopilganda o'zi bekor bo'ladi.

**Keyinroq olib ketish.** Mijoz vaqtni tanlagan bo'lsa, kartochkada "Bugun 17:00 ga" va "Tayyorlashni 16:30 da boshlang" yoziladi. Hozir
qabul qiling, pishirishni o'sha vaqtda boshlang: kutish vaqti ham shundan sanaladi.

**Yopilgandan keyin to'langan buyurtma.** Mijoz to'lov sahifasini ochiq qoldirib, siz yopilgach to'lashi mumkin. Bunday buyurtma
o'zi qabul bo'lmaydi: **Yangi** ustunida "To'langan" bo'lib turadi. Pishira olsangiz, **Qabul qilish**ni bosing. Bo'lmasa, **Rad etish**ni
bosing. Mijozga restoran yopiqligi aytilgan. Xabar sizga darhol keladi, lekin kechasi javob berish shart emas: restoran ochilganda
Telegram va telefon yana bir marta eslatadi, hamkor ilovasining signali ham shunda chaladi.
Mijoz keyinroq olib ketishga buyurtma berib, o'sha vaqt o'tgach to'lasa ham shunday bo'ladi: unga olib ketish vaqti o'tgani aytilgan.
Siz javob bermasingizdan Payme yoki Paylov pulni mijozga qaytarsa, buyurtma o'zi bekor bo'ladi va sizga xabar keladi: tayyorlamang.
Siz qabul qilguncha mijozning o'zi ham bunday buyurtmani bekor qila oladi: signal to'xtaydi, xabarda pulni kim qaytarishi yoziladi.
Pul to'g'ridan-to'g'ri o'zingizning hisobingizga tushgan bo'lsa, uni mijozga siz qaytarasiz.

### Buyurtma kartochkasi

Kartochkada: raqam (`#E101`), turi (**Yetkazish**, **Olib ketish**, **Zalda**), qayerdan kelgani (**Telegram**, **Mobil ilova**, **Zal (POS)**,
**Olib ketish (POS)**, **Agregator**), mijoz ismi, birinchi 3 ta taom, summa va **kutish vaqti**.
Oshxonada bo'lgan buyurtmada **Oshxona: 2/5** yozuvi bor — 5 ta taomdan 2 tasi tayyor.
Kartochka tagidagi tugma — keyingi qadam. Kartochkani bossangiz, yon tomondan to'liq ma'lumot ochiladi.

**Puli kassada olinmagan** — mijoz naqd olib ketish buyurtmasini bergan, filialda kassa smenasi ochiq, lekin kassir pulni hali
olmagan (kassada **Pulni olish**). Topshirishni to'xtatmaydi. Kassasi yo'q yoki smenasi yopiq filialda bu yozuv chiqmaydi.

### Ranglar nimani bildiradi

- **Kutish vaqti** (soat belgisi bilan): kulrang — hammasi joyida. **Sariq** — shoshiling. **Qizil** — kechikdi.
  Yangi buyurtma uchun sariq 5 daqiqadan, qizil 10 daqiqadan boshlanadi. Qolganlari uchun — 20 va 40 daqiqadan.
- **Yangi** buyurtmaning chap cheti sariq chiziq bilan ajratilgan.
- **Bosh sahifa**da "10 daqiqadan ortiq qabul qilinmagan" buyurtmalar soni yozilgan, **Buyurtmalarni ochish** tugmasi o'sha sahifaga olib boradi.
- Holat belgisi: sariq — qabul kutmoqda; ko'k — jarayonda; yashil — yetkazildi; qizil — bekor qilindi yoki rad etildi;
  kulrang — qaytarildi. Rang bilan birga yozuv ham bor.

### Qidirish va filtrlar

Ekran tepasida: **Buyurtma raqami** (masalan, `A105`), **Turi** va **Qayerdan kelgan**. Hammasini qaytarish uchun **Filtrlarni tozalash**.
Ekranda eng so'nggi 500 ta faol buyurtma ko'rsatiladi.

### Buyurtmani qabul qilish va keyingi qadamlar

Kartochkadagi tugma buyurtma holatiga qarab o'zgaradi:

| Buyurtma holati | Tugma | Natija |
|---|---|---|
| Yangi | **Qabul qilish** | Buyurtma qabul qilinadi |
| Qabul qilindi | **Tayyorlashni boshlash** | Oshxonaga ketadi |
| Tayyorlanmoqda | **Tayyor bo'ldi** | Tayyor ustuniga o'tadi |
| Tayyor, yetkazish | **Kuryerni biriktirish** | Kuryer tanlanadi |
| Tayyor, yetkazish *(yangi imkoniyat yoqilgan bo'lsa)* | **Yo'lga chiqdi** | Buyurtmani o'zingiz olib borasiz: [Kuryeringiz bo'lmasa](#kuryeringiz-bolmasa) |
| Tayyor, olib ketish yoki zal | **Mijozga topshirish** | Buyurtma yakunlanadi |
| Kuryer kutilmoqda | **Yo'lga chiqdi** | Kuryer yo'lga chiqdi |
| Yo'lda | **Yetkazib berildi** | Buyurtma yakunlanadi |

Oshxonada oshxona ekrani bo'lsa, oshpaz o'zi taomlarni "tayyor" deb belgilaydi. Buyurtma ham shunga qarab o'zgaradi.

### Buyurtmani rad etish yoki bekor qilish

Bu tugmalar kartochkada emas, kartochkani ochganda **Amallar** bo'limida turadi (qizil tugma).

1. Buyurtma kartochkasini bosib oching.
2. **Amallar** bo'limida **Rad etish** (yangi buyurtma uchun) yoki **Bekor qilish** (qabul qilingan buyurtma uchun) tugmasini bosing.
3. **Sababni tanlang** ro'yxatidan sababni belgilang. Sabablar: **Mijoz so'rovi**, **Mijoz kelmadi** (faqat olib ketish uchun),
   **Taom qolmagan**, **Restoran yopiq**, **Kuryer yo'q** (faqat yetkazish uchun), **To'lov muddati o'tdi**, **Boshqa sabab**.
4. Xohlasangiz **Izoh (ixtiyoriy)** yozing.
5. **Rad etish** yoki **Bekor qilish** tugmasi bilan tasdiqlang. Fikringiz o'zgarsa — **Orqaga**.

Sababsiz rad etib bo'lmaydi: "Sababni tanlang." xabari chiqadi. Sabab buyurtma tarixida saqlanadi.

### Naqd buyurtma pulini mijozga qaytarish

Mijoz naqd to'lagan pul sizda, shuning uchun uni siz qaytarasiz. RIZQIM qaytarishni tasdiqlasa, sizga xabar keladi va buyurtma
ichida **Mijozga ... naqd qaytaring** yozuvi chiqadi.

- **Kassangiz bo'lsa**: pulni kassadan bering — **Smena → Mijozga qaytariladigan pul**. Shunda kassadagi hisob to'g'ri qoladi.
- **Kassangiz bo'lmasa**: pulni mijozga bering, keyin shu yerda **Pul qaytarildi** ni bosing. Tugma pul qaytarish ruxsati bor xodimda
  ko'rinadi.

- **Puli kassada olingan bo'lsa** (olib ketish, naqd yoki karta): buyurtmada "Bu buyurtmaning puli kassada olingan: uni restoran
  kassadan qaytaradi." yoziladi. Kassada **Smena → Mijozga qaytariladigan pul → Schyotni ochish** ni bosib qaytaring. Panelda belgi
  qo'yilmaydi; kassa qaytargach "Pul mijozga kassadan qaytarildi" chiqadi.

Belgi bir marta qo'yiladi va qaytarib olinmaydi. Mijozga "restoran pulingizni naqd qaytardi" degan xabar boradi.

### Kuryer biriktirish

1. Yetkazish buyurtmasi **Tayyor** ustuniga o'tgach, **Kuryerni biriktirish** tugmasini bosing.
2. **Kuryerni biriktirish** oynasida ro'yxatdan kuryerni tanlang.
3. **Biriktirish** ni bosing.

"Bu filialda bo'sh kuryer yo'q" chiqsa, kuryer hali qo'shilmagan yoki boshqa filialda. [Xodimlar](#7-xodimlar) bo'limida kuryerni qo'shing.
Buyurtma tafsilotida kuryer ismi ko'rinadi.

### Kuryeringiz bo'lmasa

*Yangi imkoniyat yoqilgan restoranda.* Kuryer shart emas: buyurtmani o'zingiz yoki xodimingiz olib boradi.

1. Buyurtma tayyor bo'lgach, olib boradigan odam o'z telefonida **Yo'lga chiqdi** ni bosadi. Buyurtma uning nomiga yoziladi.
2. Mijozga berib, naqd bo'lsa pulini olib, **Yetkazib berildi** ni bosadi.

- Ikki kishi bossa, buyurtma birinchisida qoladi. Ikkinchisiga "Buyurtmani Dilshod olib ketdi." deb chiqadi.
- Kuryeringiz bo'lsa, **Kuryerni biriktirish** oldingidek ishlaydi.
- Olingan naqd pul smenaning X va Z hisobotida alohida yoziladi: "Yetkazishdan naqd: Dilshod, 112 000 so'm". Bu pul kassa hisobiga
  kirmagan: uni xodimdan o'zingiz oling.
- **RIZQIM yetkazadi** (hududingizda RIZQIM kuryerlari ishlayotgan bo'lsa **Kim yetkazadi** da chiqadi): oldindan to'langan buyurtmani qabul qilganingizda
  RIZQIM kuryeri o'zi qidiriladi, siz hech narsa bosmaysiz. Kartochkada bir qator turadi: "RIZQIM kuryeri qidirilmoqda", topilsa "RIZQIM kuryeri: Jasur, +998…".
  Ovqat pishgach odatdagidek **Tayyor** ni bosing. 3 daqiqada kuryer topilmasa yoki u kech qolsa "Kuryer topilmadi, o'zingiz yetkazing" deb chiqadi va
  menejer bilan biznes egasiga xabar boradi: buyurtmani o'zingiz olib borasiz, yetkazish haqi sizda qoladi. Naqd buyurtmani doim o'zingiz yetkazasiz.
  Ba'zan kuryer ovqatni olgan, lekin telefonida internet bo'lmagan bo'ladi: unda "RIZQIM kuryeri ovqatni oldi, o'zingiz yetkazmang" degan xabar keladi.
  Kutgingiz kelmasa, buyurtma tayyor bo'lgach **Yo'lga chiqdi** ni bosib o'zingiz olib ketavering. Mijoz to'laydigan narx o'zgarmaydi.
- Umuman yetkazmasangiz: **Sozlamalar → Restoran → Kim yetkazadi → Faqat olib ketish**. Mijoz o'zi olib ketadi yoki taksi yuboradi;
  taksi pulini RIZQIM hisoblamaydi.

### Kuryerlar haqi

Kuryer ilovasi yoqilgan restoranda **Kuryerlar** → **Pul** sahifasining pastida **Kuryerlar haqi** bor. Kunlarni tanlang: har kuryer nechta buyurtma yetkazgani va
qancha haq yig'gani chiqadi, kuryer o'z ilovasida ham shu raqamni ko'radi. Pulni berib, **To'landi deb belgilash** ni bosing. Bu faqat belgi: kassadan pul
yozilmaydi. Belgi bir marta qo'yiladi va qaytarilmaydi.

### Buyurtma ma'lumoti (yon oyna)

Kartochkani bossangiz: taomlar (har birining oshxonadagi holati: **Kutmoqda** / **Tayyor**), mijoz izohi, mijoz ismi va
telefoni (bosib qo'ng'iroq qilasiz), yetkazish manzili va hududi, to'lov usuli va holati, hisob (**Taomlar**, **Chegirma**, **Yetkazish**,
**Xizmat haqi**, **Joy puli**, **Jami**) va **Holatlar tarixi**. **Yopish** oynani yopadi.

### Buyurtma o'zgarmay qolsa

Qizil xabar sababini yozadi. Eng ko'p uchraydigani: **Buyurtma holati allaqachon o'zgargan** — boshqa qurilma yoki oshxona
buyurtmani o'zgartirgan. Ro'yxat o'zi yangilanadi, qayta urining.

### Shikoyatlar

Mijoz buyurtma ustidan shikoyat yuborsa, restoranning buyurtmalar chatiga va menejerlarga xabar keladi (menejer bo'lmasa — biznes egasiga),
panel menyusida esa **Shikoyatlar** yonida javob kutayotganlar soni ko'rinadi. Bo'limni oching: javobsizlari tepada turadi. Javobni
yozib **Javob yuborish**ni bosing — u mijozga darhol boradi. Mijoz javobdan qoniqmasa, shikoyatni RIZQIM'ga yuborishi mumkin; shundan
keyin javob yozib bo'lmaydi, RIZQIM qarori shu yerda ko'rinadi. Javob yozish uchun buyurtmalarni boshqarish ruxsati kerak.

## 5. Menyu

**Menyu** bo'limida ikkita ro'yxat bor: **Taomlar** va **Qo'shimchalar**. Menyuni faqat biznes egasi o'zgartiradi.
O'zgartirish ruxsati bo'lmasa, tepada "Sizda menyuni o'zgartirish ruxsati yo'q: faqat ko'rish mumkin." yozuvi chiqadi.

### Taom qo'shish

1. **Menyu** → **Taomlar** → **Taom qo'shish**.
2. **Asosiy ma'lumotlar**: **Nomi**, **Kategoriya**, **Tavsif**, **Tartib raqami** (kichik raqam oldinroq turadi), **Rasm tanlash**
   (JPG, PNG yoki WebP, 5 MB gacha).
3. **Faol (mijozlarga ko'rinadi)** belgisi yoqilgan bo'lsin. O'chirsangiz, taom mijozlarga ko'rinmaydi.
4. **Turlari va narxlari** bo'limida kamida bitta tur bo'lsin: **Tur nomi** (masalan, "Mini", "Katta", "1 litr") va **Narxi (so'm)**.
   Yana tur kerak bo'lsa — **Tur qo'shish**. Ortiqchasini **Turni o'chirish** bilan olib tashlaysiz.
5. **Saqlash**.

Taom saqlangandan keyin pastda yana bo'limlar ochiladi: **Qo'shimchalar guruhlari**, **Savdo yo'li narxlari va ko'rinishi**, **Filiallar**.

### Taom turlari

Tur — bir taomning o'lchami yoki xili: kichik va katta porsiya, 0,5 litr va 1 litr. Har birining o'z narxi bor.
Bitta narxli taomda faqat bitta (**Standart**) tur bo'ladi.

### Kilogrammda sotiladigan taom

1. Turning **O'lchov birligi** ni **kg** (yoki **litr**) qiling. Birlik **Dona** bo'lsa — odatiy taom.
2. **1 kg narxi (so'm)** maydoniga bir kilogramm narxini yozing.
3. **Qadam (kg)**: mijoz miqdorni shu qadam bilan o'zgartiradi. Bo'sh qoldirsangiz, 0,1.
4. **Eng kam miqdor (kg)**: qadamga karrali bo'lsin. Bo'sh qoldirsangiz, bitta qadam.

Masalan: narx 80 000, qadam 0,1, eng kam 0,5 — mijoz kamida 0,5 kg (40 000 so'm) buyurtma qiladi.
Qoldiq bu yerda o'zgartirilmaydi: **qozon** yoki **stop-list**dan foydalaning.

### Qo'shimchalar (sous, qo'shimcha)

Qo'shimcha — taomga qo'shiladigan tanlov: "Sous tanlang", "Qo'shimchalar".

1. **Menyu** → **Qo'shimchalar** → **Guruh qo'shish**.
2. **Guruh nomi** (masalan, "Sous tanlang"), kerak bo'lsa ruscha nomi.
3. Qoidalar: **Eng kam tanlov**, **Eng ko'p tanlov** (bo'sh — cheklanmagan), **Majburiy tanlov** (mijoz kamida bittasini tanlashi shart).
4. **Tanlovlar** bo'limida har bir tanlovga **Nomi** va **Qo'shimcha narxi (so'm)** yozing (bo'sh — bepul).
   Donali taomda qo'shimcha har bir donaga, kilogrammli taomda butun qatorga bir marta qo'shiladi.
5. **Saqlash**. Guruh saqlangach, **Qaysi taomlarda taklif qilinadi** bo'limida taomlarni belgilab, **Taomlarni saqlash** ni bosing.

Yoki taom oynasidagi **Qo'shimchalar guruhlari** bo'limidan **Taomda taklif qilinadi** ni belgilab, **Guruhlarni saqlash** ni bosing
(saqlangach **Saqlandi.** yozuvi chiqadi).
Guruh yo'q bo'lsa, avval **Qo'shimchalar** bo'limida yarating.

### Savdo yo'li narxlari

Bitta taom Telegramda va mobil ilovada har xil narxda sotilishi mumkin.

1. Taomni oching → **Savdo yo'li narxlari va ko'rinishi**.
2. **Telegram** va **Mobil ilova** uchun alohida **Savdo yo'li narxi** yozing. Bo'sh qoldirsangiz, asosiy narx ishlaydi.
3. Taomni (yoki bitta turini) biror savdo yo'lida ko'rsatmaslik uchun **Taomni butunlay yashirish** yoki **Yashirilgan** belgisini qo'ying.
   Yashirilgan taom o'sha savdo yo'lida ko'rinmaydi va buyurtma qilinmaydi.
4. **Savdo yo'li narxlarini saqlash**.

### Filialda sotilmaydigan tur

Taom oynasining **Filiallar** bo'limida (yuqori panelda tanlangan filial; **Barcha filiallar** bo'lsa, shu yerda filialni tanlang)
u yerda sotilmaydigan turini o'chiring. Bu stop-listda ham ko'rinadi.

### "Qozon bo'yicha sotiladi"

Osh kabi qozonda pishadigan taomlar uchun **Qozon bo'yicha sotiladi** ni yoqing. Filialda ochiq qozon bo'lmasa, taom **tugadi** deb ko'rsatiladi.
**Qozon bo'yicha** yorlig'i ro'yxatda ko'rinadi. [Stop-list va qozon](#6-stop-list-va-qozon) bo'limiga qarang.

### Kombo va tez qo'shimchalar (fast food, qahvaxona)

- **Kombo**: oddiy taom qo'shing (masalan, "Lavash kombo", narxi — komboning asosiy narxi), keyin **Menyu** → **Kombo** →
  **Kombo qo'shish**: qismlar (Asosiy, Ichimlik, Sous), har qismda tanlovlar, narx farqi va bitta standart tanlov. Chek va
  fiskal chek qanday chiqishi, kassada va Mini App'da qanday ishlashi: [fast-food.md](fast-food.md#2-kombo-panelda-sozlash).
  Imkoniyat yoqilmagan filialda bu bo'lim ishlamaydi (**Sozlamalar** → **Filial turi**).
- **Tez tanlov**: qo'shimchalar guruhida **Kassada tez tanlash** bo'limi — turlari menyu tugmasi yonida yoki hajm bir bosishda,
  standart turi oldindan belgilangan ([fast-food.md](fast-food.md#5-tez-qoshimchalar-hajm-bir-bosishda)).

### Taomni o'chirish

Taom qatoridan **O'chirish** → tasdiqlang. Oldingi buyurtmalar o'zgarmaydi. Vaqtincha sotmaslik kerak bo'lsa — o'chirmang,
**Faol** belgisini olib tashlang yoki stop-listga qo'ying.

## 6. Stop-list va qozon

Ikkalasi ham filial bo'yicha ishlaydi. Sahifa tepasidagi ikkita yorliq (**Stop-list** va **Qozon**) orqali o'tasiz.
Filial — yuqori paneldagi tanlov (sahifada **Filial: ...** deb yoziladi). Yuqorida **Barcha filiallar** tanlangan bo'lsa,
sahifaning o'zida **Filial** ro'yxati chiqadi: avval to'g'ri filialni tanlang. Menejerda doim o'z filiali.

### Stop-list: taom tugadi

1. **Stop-list** bo'limini oching.
2. **Menyu** ro'yxatidan tugagan taomni toping (qidiruv yordam beradi).
3. **Tugadi** tugmasini bosing. Taom shu zahoti mijozlarga sotilmaydi.
4. Qaytarish uchun: **Sotuvga qaytarish**.

Faqat bitta turi yoki qo'shimcha tugagan bo'lsa ham shu yerdan belgilanadi. Ro'yxat turlari: **Taom**, **Turi**, **Qo'shimcha**.

Vaqtincha to'xtatish: taom qatoridagi soat belgisini bosing (**Sabab va vaqt bilan to'xtatish**), **Sabab (ixtiyoriy)** va
**Qachongacha (ixtiyoriy)** ni yozing. Vaqt o'tgach taom o'zi sotuvga qaytadi.

Tepada **Hozir stop-listda: 3** deb nechta taom to'xtatilgani yoziladi. Hamkor ilovasi yoqilgan restoranda masalliq to'xtatilsa, usiz
qilinmaydigan taomlar ro'yxatda **Sotilmaydi, stopda: Go'sht** deb turadi: masalliqni qaytarsangiz ular ham qaytadi.

### Qozon

Qozon — bir marta pishirilgan va porsiyalab sotiladigan taom (osh, sho'rva). Qoldiq har buyurtmada o'zi kamayadi.
Sahifa har 5 soniyada yangilanadi.

1. **Qozon** bo'limida **Qozon ochish** ni bosing.
2. **Taom** va kerak bo'lsa **Turi** ni tanlang (turi tanlanmasa, taomning hamma turi shu qozondan oladi).
3. **Taxminan nechta porsiya chiqadi** — bu taxmin. Shu taomning oldingi qozoni bo'lgan bo'lsa, son tayyor turadi va ostida
   "Oldingi qozondan 90 porsiya chiqqan" deb yoziladi; boshqacha bo'lsa, o'zgartiring.
4. **Izoh (ixtiyoriy)**: masalan, "Tushlik qozoni". Qozonni ochish bilan tasdiqlang.

Bitta qozon — bitta pishirish: yana osh pishirilsa, yangi qozon oching (oldingisi hali tugamagan bo'lsa ham). Bir taomning ikki
qozoni ochiq bo'lsa, ular bitta kartochkada: tepada jami, ostida har qozonning o'z soni va tugmalari.

Kartochkada qoldiq va holati (**Ochiq**, **Yopilgan**) ko'rinadi. Tugmalar:

- **Tugadi** — qozon bo'shadi, taom sotuvdan olinadi. Shu taomning boshqa qozoni ochiq bo'lsa, taom o'sha qozondan sotiladi.
- **Qoldiqni to'g'rilash** — haqiqiy qoldiq boshqacha bo'lsa, **Haqiqiy qoldiq** ni yozing.
- **Hisobdan chiqarish** — osh sotilmay qolgan yoki buzilgan bo'lsa (restoranda shu imkoniyat yoqilgan bo'lsa).

Misollar:

- **100 yozildi, 90 chiqdi:** qozon bo'shaganda **Tugadi** ni bosing. Hisobotda 90 porsiya bo'ladi.
- **100 yozildi, 104 chiqdi: hech narsa qilinmaydi.** Qoldiq 0 bo'lgach "Taxmindagi son sotildi. Qozon bo'shasa, Tugadi ni bosing" deb
  turadi, kassa va ofitsiant sotaveradi. Hisobotda 104 porsiya bo'ladi. Telegram va QR menyu 0 da to'xtaydi; osh hali ko'p bo'lsa,
  **Qoldiqni to'g'rilash** bilan qolganini yozing.

**Qozondan qancha chiqdi** hisobotida har qozondan nechta porsiya chiqqani (**Sotildi**) va hisobdan chiqarilgani yoziladi.

**Yopilganlarni ko'rsatish** eski qozonlarni ko'rsatadi. Oshpaz ham qozonni ocha va tugata oladi. **Tugadi** adashib
bosilgan bo'lsa, shu kunning o'zida oshxona ekranida **Qayta ochish** bosiladi: qozon o'sha paytdagi soni bilan qaytadi.

## 7. Xodimlar

**Xodimlar** bo'limida har bir xodimning ismi, lavozimi, filiali, kirish usuli va PIN holati ko'rinadi.
Qidiruv: ism, telefon yoki xodim kodi. **Barcha lavozimlar** ro'yxati lavozim bo'yicha saralaydi.

### Lavozimlar

| Lavozim | Nima qiladi |
|---|---|
| **Biznes egasi** | Hamma narsa. Biznes egasini o'zgartirib bo'lmaydi |
| **Menejer** | Buyurtmalar, stop-list, qozon, xodimlar PIN'i, qurilmalar, hisobotlar |
| **Kassir** | Kassa: buyurtma va to'lov qabul qilish |
| **Ofitsiant** | Zal buyurtmalari |
| **Oshpaz** | Oshxona ekrani, qozon |
| **Kuryer** | Yetkazish |

Lavozimni faqat o'zingizdan past darajada bera olasiz. Biznes egasi menejer qo'sha oladi, menejer esa kassir, ofitsiant, oshpaz va kuryer qo'shadi.
Boshqacha qilib bo'lmaydi.

### Xodim qo'shish

1. **Xodimlar** → **Xodim qo'shish**.
2. **Ismi**, **Lavozimi**, **Filial** ni tanlang. Yangi xodimga filial shart; **Butun restoran** keyin, [lavozimni o'zgartirish](#lavozimni-ozgartirish) oynasida tanlanadi.
3. **Kirish telefoni** — ixtiyoriy. Raqam yozsangiz, xodim shu raqamga kelgan SMS kod bilan panelga va ilovalarga kiradi.
   Bo'sh qoldirsangiz, xodim faqat taklif havolasi orqali ulanadi.
4. Saqlang. **Taklif havolasi** oynasi chiqadi. **Nusxalash** ni bosib, havolani xodimga yuboring (Telegram'da bosganda ulanadi).

Havola faqat hozir ko'rsatiladi, keyin xodimlar ro'yxatida chiqmaydi: nusxalab oling. Havola yo'qolsa, qalam belgisi (tahrirlash)
orqali xodimga **Kirish telefoni** yozing: u SMS kod bilan kiradi.

Ro'yxatdagi belgilar: **SMS bilan kiradi** yoki **Kirish raqami yo'q**; **PIN bor** yoki **PIN yo'q**; **Telegram ulangan**;
**Taklif kutilmoqda** (xodim havolani hali bosmagan); **Faqat ko'rish** (bu xodim bilan ishlash ruxsatingiz yo'q).

### Lavozimni o'zgartirish

Faqat biznes egasi qila oladi: qator ichidagi lavozim tugmasini (qalqon belgisi) bosing, yangi lavozim va filialni tanlang. Biznes egasi o'z lavozimini o'zgartira olmaydi.

Ish haqi har kun o'sha kungi lavozim bo'yicha hisoblanadi, lavozim davr o'rtasida o'zgarsa ham:
[Choy puli va ish haqi](choy-puli-va-ish-haqi.md#davr-ortasida-lavozimi-ozgargan-xodim).

Kuryerda yakunlanmagan yetkazish yoki qaytarilmagan taom bo'lsa, lavozimi o'zgarmaydi: avval uni boshqa kuryerga bering yoki yakunlang (bekor qilingan
buyurtma taomini esa «Kuryerlar» sahifasida "qaytdi" yoki "yo'qoldi" deb belgilang). Buyurtma allaqachon boshqa kuryerga berilgan bo'lsa, o'sha kuryer
taomni olib, ilovada «Ovqatni oldim»ni bosguncha ham kutiladi. Lavozim
o'zgarganda kuryer smenasi tugaydi. Kuryerning restoranga qarzi bo'lsa, u «Pul» sahifasida qoladi va o'sha yerda qabul qilinadi.

### PIN kod (oshxona ekrani va kassa uchun)

PIN — 4 dan 6 gacha raqam. Xodim kassa yoki oshxona planshetiga shu PIN bilan kiradi. Panelga PIN bilan kirib bo'lmaydi.

1. Xodim qatoridagi kalit belgisini bosing (**PIN kod**).
2. **PIN kod** maydoniga yangi PIN yozing. Oddiy kodlar (0000, 1234) qabul qilinmaydi.
3. **PIN o'rnatish** (yoki **PINni almashtirish**).
4. **PIN saqlandi** oynasida **Xodim kodi** chiqadi. PIN'ni xodimning o'ziga ayting. Boshqalarga bildirmang.

PIN'ni olib tashlash: **PINni o'chirish** → **Ha, o'chirish**. Xodim yangi PIN qo'yilguncha qurilmaga kira olmaydi.
PIN almashsa yoki o'chirilsa, xodim kassadan darhol chiqariladi.

PIN faqat biznes egasi, menejer, kassir, ofitsiant va oshpaz uchun. Menejer PIN'ni o'z filialidagi o'zidan past xodimlarga va o'ziga qo'ya oladi.

### Kirish telefoni va nega uni o'zgartirib bo'lmaydi

Kirish telefoni — xodim SMS orqali kiradigan raqam. Uni ikki yo'l bilan qo'yish mumkin:

- **Siz yozasiz** (xodim formasida). Bu "siz kafolatlagan" raqam.
- **Xodim o'zi tasdiqlaydi**: ilovada SMS kod kiritib raqamni isbotlaydi. Bu "SMS bilan tasdiqlangan" raqam.

Xodim o'zi SMS bilan tasdiqlagan raqamni siz o'zgartira olmaysiz. Raqamni o'zgartirmoqchi bo'lsangiz, panel
"Bu raqamni xodimning o'zi SMS kod bilan tasdiqlagan, uni bu yerda o'zgartirib bo'lmaydi." deb yozadi va maydonni qulflaydi.
**Eski raqamni qaytarish** tugmasi avvalgi raqamni tiklaydi.

Sababi: xavfsizlik. Aks holda kimdir raqamni almashtirib, boshqa odamning hisobiga kirishi mumkin edi.
Boshqa maydonlarni (ism, filial) saqlash raqamni o'zgartirmaydi.

Raqam almashishi kerak bo'lsa:

1. Xodim yangi raqamini ilovada SMS kod bilan tasdiqlaydi; yoki
2. Ishdan ketgan xodimni o'chirib, yangisini qo'shing.

Siz yozgan raqamni o'zgartirsangiz yoki o'chirsangiz, xodim hamma ilovadan chiqarib yuboriladi va qayta kirishi kerak bo'ladi.
Har bir o'zgarish harakatlar jurnaliga yoziladi.

### Xodimni o'chirish

Qatordagi chiqindi savat belgisi → **O'chirish**. Xodim restorandan olib tashlanadi va ilovalarga kira olmaydi. Buni faqat biznes egasi qiladi.

Xodimga to'lanmagan ish haqi bo'lsa, oyna buni aytadi: yopilgan hisob-kitobdagi to'lanmagan summa va hali yopilgan hisob-kitobga
kirmagan ishlagan kunlari, kuryerning to'lanmagan yetkazish haqi. O'chirishga bu xalaqit bermaydi: ishlagan kunlari hisob-kitobda va umumiy choy pulini bo'lishda o'sha paytdagi
ismi va lavozimi bilan qoladi, pulini keyin ham to'laysiz (qarang: [Choy puli va ish haqi](choy-puli-va-ish-haqi.md)).

### Ruxsatlar: xodim nimani o'zi qiladi

Faqat biznes egasi ko'radi. **Ruxsatlar** bo'limida har bir lavozim (Menejer, Kassir, Ofitsiant, Oshpaz, Kuryer) uchun oddiy tilda yozilgan ro'yxat turadi, masalan
"Pulni qaytarish — mijozga pulni qaytaradi". Tugmani yoqsangiz, xodim bu ishni o'zi qiladi; o'chirsangiz, kassa menejer PIN'ini so'raydi.
O'zgarish darhol saqlanadi. Pul bilan bog'liq ishlar (pulni qaytarish, bekor qilish, chegirma, kassadan pul chiqarish) alohida belgilangan va ruxsat berishdan
oldin tizim so'raydi. O'zgargan qator **O'zgartirilgan** deb belgilanadi, **Standartga qaytarish** tugmasi uni Rizqim'ning standart holatiga qaytaradi.
To'liq tushuntirish va kassirning standart qoidalari — [Kassa sozlash qo'llanmasi](ega-pos-sozlash.md#ruxsatlar-sahifasi-xodim-nimani-ozi-qiladi).

## 8. Sozlamalar va qurilmalar

**Sozlamalar** da uchta ichki bo'lim: **Restoran**, **Xizmat haqi**, **Qurilmalar**. Menejerga faqat **Qurilmalar** ochiq.

### Restoran

- **Restoran ma'lumotlari**: **Restoran nomi**, **Vaqt mintaqasi** (masalan, `Asia/Tashkent`; hisobotlar va ish vaqti shu bo'yicha),
  **Restoran telefoni**, **Tavsif**, **Manzil**, **Xarita havolasi**.
- **Buyurtma qabul qilish**: **Restoran ochiq** (o'chirilsa, buyurtma qabul qilinmaydi), **Yetkazib berish**, **Olib ketish**,
  **Yetkazish narxi**, **Eng kam buyurtma**, **Ochilish vaqti**, **Yopilish vaqti**.
  Yangi imkoniyat yoqilgan restoranda **Yetkazib berish** o'rnida **Kim yetkazadi** turadi: **O'zim yetkazaman**, **Faqat olib ketish**,
  RIZQIM kuryerlari ishlaydigan hududda **RIZQIM yetkazadi** ham.
  Yetkazish hududi chizilgan bo'lsa, narx va eng kam buyurtma hududdan olinadi; narx km bo'yicha bo'lsa, eng kam buyurtma shu yerdan olinadi.
- **To'lov usullari**: **Naqd pul**, **Click**, **Payme**. **Tez orada** deb yozilganlari hali ulanmagan.

O'zgartirgach **Saqlash** ni bosing.

**Kassada QR to'lov** uchun shu yerda restoranning **o'z** Click/Payme kalitlari kiritiladi, to'lov tizimini yoqish esa **Kassa sozlamalari** → **QR to'lov** da: [tolov-va-chek.md](tolov-va-chek.md#2-qr-tolov-panelda-sozlash). Sovg'a sertifikatlari alohida **Sertifikatlar** sahifasida, korxona hisoblari (stolovaya) **Nasiya** sahifasida: [tolov-va-chek.md](tolov-va-chek.md#5-sovga-sertifikati), [tolov-va-chek.md](tolov-va-chek.md#7-korxona-hisobi-va-talon-panelda-sozlash).

### Xizmat haqi

Zal buyurtmalari uchun: **Xizmat haqi** (hisobdan foiz, 0 dan 30 gacha) va **Joy puli** (**Har bir mehmon uchun** yoki **Har bir stol uchun**).
Telegram orqali kelgan buyurtmalarga qo'llanmaydi. Filialga alohida sozlash uchun **Qaysi uchun** ro'yxatidan filialni tanlang.

### Qurilmalar: oshxona planshetini ulash

Bu yerda restoranga ulangan kassa (**Kassa (POS)**) va **Oshxona ekrani** planshetlari ko'rinadi.
Har bir qurilmada nomi, holati (**Faol** / **O'chirilgan**) va **Oxirgi faollik** yoziladi.

Yangi planshetni ulash:

1. **Sozlamalar** → **Qurilmalar** → **Ulash kodini yaratish**.
2. **Qurilmani ulash** oynasida **Turi** ni tanlang: **Oshxona ekrani**.
3. **Filial** ni tanlang (oshxona ekrani uchun filial shart).
4. **Nomi** ni yozing, masalan "Oshxona 1" (bo'sh qoldirsangiz, o'zi nomlanadi).
5. **Kod yaratish** ni bosing.
6. **Ulash kodi** chiqadi: `ABCD-EFGH` ko'rinishida 8 belgi. Kod **10 daqiqa** amal qiladi va faqat **bir marta** ishlaydi.
   Kodni **Nusxalash** mumkin.
7. Planshetda oshxona ilovasini oching, kodni kiriting va **Ulash** ni bosing (batafsil: [oshxona ekrani qo'llanmasi](oshxona-ekrani.md)).
8. Planshet ulangach, u **Qurilmalar** ro'yxatida paydo bo'ladi.

Kod muddati tugasa, **Yangi kod** ni bosing. Bir restoranda bir vaqtda ko'pi bilan 5 ta faol kod bo'ladi.

Qurilma bilan qilinadigan boshqa ishlar (qalam va to'siq belgilari):

- **Nomini o'zgartirish**.
- **O'chirish**: qurilma darhol tizimdan chiqariladi, qayta ulash uchun yangi kod kerak. Planshet yo'qolsa yoki almashtirilsa, shunday qiling.
- **O'chirilganlarni ham ko'rsatish** — eski qurilmalarni ko'rsatadi.

Eslatma: kassa va oshxona ekrani qurilmalari soni oylik to'lovga ta'sir qilishi mumkin (tarifga qarang, [Moliya](#12-moliya)).
Oshxona ekrani **Asosiy** tarifdan boshlab bor; Start tarifda **Kod yaratish** o'chiq turadi. Tarifdagidan ortiq qurilma har oy
qo'shimcha to'lanadi; to'lanmagan hisob-faktura sababli sozlamalar yopilganda esa ortiqcha qurilma ulanmaydi.

### Fast food: qadoq, oldindan buyurtma, stiker va 24/7

Fast food va qahvaxona turidagi filialda **Kassa sozlamalari** da qo'shimcha yorliqlar bor (imkoniyat yoqilgan bo'lsa; faqat biznes egasi):

- **Qadoq qoidalari** — olib ketish va yetkazishda paket yoki idish qatorini o'zi qo'shish (nomi, narxi, MXIK);
- **Oldindan buyurtma** — mijoz olib ketish vaqtini tanlashi: eng kam muddat, vaqt qadami, necha kun oldin, tayyorlash vaqti;
- **Stiker va yorliq** — rulon o'lchami (40 × 30 yoki 58 × 40 mm), qaysi taomlarga stiker, paketga yorliq;
- **24/7** — kechayu kunduz ishlaydigan filial uchun savdo kunlari hisoboti;
- **Sexlar** da yangi turlar (**Grill**, **Fritur**, **Ichimliklar**, **Barista**, **Yig'ish**) va **Vaqt maqsadi**.

Hammasi qadamma-qadam: [fast-food.md](fast-food.md). Imkoniyatlarni **Filial turi** sahifasida yoqasiz
([ega-pos-sozlash.md](ega-pos-sozlash.md#filial-turi-birinchi-qadam)).

### Nasiya eslatmasi

Biznes egasi **Kassa sozlamalari** da filialni tanlab, **Nasiya eslatmasi (Telegram)** ni yoqadi (standart: o'chiq) va
**Eslatmalar oralig'i (kun)** ni belgilaydi (1 dan 30 gacha, standart 3). Keyin **Nasiya** sahifasida qarzdor qatorida
**Eslatma yuborish** ni bosing (biznes egasi va menejer; kassirga **Ruxsatlar** sahifasida ruxsat beriladi): matn ko'rinadi,
**Telegramga yuborish** yuboradi. Telegrami yo'q yoki faqat telefoni bor qarzdorga **Matndan nusxa olish** bilan matnni
o'zingiz yuborasiz; pullik SMS yuborilmaydi. Eslatma faqat qo'lda, 09:00-21:00 da yuboriladi, restoranga kuniga 50 tagacha.
Filialda o'chirilgan bo'lsa, yuborish tugmasi chiqmaydi, nusxa olish qoladi. Mijoz xabardagi tugma bilan eslatmalarni
o'zi o'chirishi mumkin.

## 9. Filiallar va ish vaqti

**Filiallar** bo'limida har bir filial kartochkasi ko'rinadi: nomi, **Hozir ochiq** / **Hozir yopiq**, ish vaqti, manzil, telefon va **Yetkazish radiusi**.

### Ish vaqtini o'zgartirish

1. Filial kartochkasidagi qalam belgisini bosing.
2. **Ish vaqti** bo'limida **Ochilish** va **Yopilish** vaqtini yozing.
3. Kechasi ishlaydigan filial uchun yopilish vaqtini ochilishdan oldingi vaqt qiling (masalan, 18:00 – 02:00). Panel **tungi** deb belgilaydi.
4. Kechayu kunduz ochiq filial uchun **24 soat** ni belgilang. Ikkala vaqt bo'sh bo'lsa, filial restoran ish vaqti bo'yicha ishlaydi.
   **Mijoz faqat shu vaqtda buyurtma bera oladi** (restoran vaqti boshqacha bo'lsa ham); kassa va zal soatga qaramaydi.
5. **Holati**: **Faol**, **Faol emas**, **Vaqtincha yopiq**. Vaqtincha yopiq yoki faol bo'lmagan filialga buyurtma tushmaydi.
   Bu holatlar **o'zi tugamaydi**: ochish uchun yana **Faol** ni tanlaysiz. Bir-ikki soatga kerak bo'lsa pauza qo'ying (pastda).
6. **Saqlash**.

### Pauza: oshxona ulgurmayapti

Restoraningizda hamkor ilovasi yoqilgan bo'lsa, filial kartochkasida **Pauza qo'yish** tugmasi bor (telefondagi ilovada: **Pauza**).
Vaqtni tanlaysiz: 15 daqiqa, 30 daqiqa, 1 soat, 2 soat yoki **Filial yopilguncha**. Vaqti tugagach filial **o'zi ochiladi**
(bir daqiqagacha kechikishi mumkin). Ertaroq ochish: **Hozir ochish**.

| Pauza paytida to'xtaydi | Pauza paytida davom etadi |
|---|---|
| shu filialga Telegram va ilovadan yangi buyurtma | kassa va zal: sotuv, to'lov, chek, smena |
| boshqa ochiq filialingiz bo'lmasa, restoran mijozga **yopiq** ko'rinadi | qabul qilingan buyurtmalar: ularni pishirib, topshirasiz |
| | pauzadan oldin tushgan, hali javob berilmagan buyurtma: unga baribir javob bering |
| | stop-list: ilovada, panelda va kassada |

- Mijozga pauza sababi va vaqti aytilmaydi. Xodimlarga alohida xabar bormaydi: boshqa telefon yoki panel pauzani bir
  daqiqa ichida ko'radi. Panelda **Buyurtmalar** tepasida **filial pauzada** degan yozuv turadi.
- Yana pauza qo'ysangiz, yangi vaqt **hozirdan** sanaladi va eskisining o'rniga o'tadi.
- Pauza paytida **Holati** «Pauzada» deb turadi. Boshqasini tanlab saqlasangiz, pauza tugaydi va siz tanlagan holat qoladi:
  **Vaqtincha yopiq** filialni siz ochguningizcha yopadi. Boshqa maydonlarni (ish vaqti,
  telefon) o'zgartirish pauzaga tegmaydi.
- Qo'lda yopilgan filialga pauza qo'yib bo'lmaydi: avval **Faol** qiling.
- Filial vaqtida ochilmasa: **Hozir ochish** ni bosing. Ochilgan-u buyurtma kelmasa, ish vaqtini va **Holati** ni tekshiring.
  Yana bo'lsa, RIZQIM yordamiga yozing.

### Javobsiz buyurtma uchun SMS (hamkor ilovasi)

Yangi buyurtmaga 3 daqiqa hech kim javob bermasa, SMS boradi: avval **biznes egasiga**, keyin **qo'shimcha raqamlarga** (ko'pi 2 ta), keyin
**menejerlarga**, jami ko'pi bilan 3 ta raqamga. Har filialning sozlamasi alohida, telefondagi ilovada: **Javobsiz buyurtma uchun SMS**.

- Qo'shimcha raqam qo'shishda shu raqamga SMS kod boradi: raqam egasi kodni sizga aytishi kerak. Raqamlar qisqartirib
  ko'rsatiladi (`+99890*****67`).
- SMS ni o'chirsangiz, **hech kimga** bormaydi, sizga ham. Ilovadagi signal ishlayveradi, lekin telefonda internet bo'lmasa
  buyurtmadan xabar yetmasligi mumkin.

### Boshqa maydonlar (biznes egasi)

**Telefon**, **Manzil**, **Viloyat**, **Tuman**, **Kenglik** / **Uzunlik** (xaritadagi nuqta; Yandex yoki Google xaritasida nuqtani bosib olinadi),
**Yetkazish radiusi**.

### Filial qo'shish va o'chirish (faqat biznes egasi)

- **Filial qo'shish** — yangi filial formasi.
- Chiqindi savat belgisi — filialni o'chiradi. Buyurtmalari bor filial yoki restoranning yagona filialini o'chirib bo'lmaydi.
  Bunday holda **Faol emas qilish** tugmasi chiqadi: filial o'chmaydi, lekin buyurtma qabul qilmaydi.
- **Faol emas** qilishdan oldin oyna filialga nima bog'langanini aytadi: ochiq buyurtmalar, yetkazish hududlari, xodimlar, kassalar. Faol emas
  filialning hududi ishlamaydi: u yerga boshqa filial yetkazsin desangiz, hududni o'sha filialga biriktiring.

Menejer faqat o'z filialining ma'lumotlarini va ish vaqtini o'zgartiradi.

## 10. Yetkazish hududlari

Faqat biznes egasi uchun. Hudud — xaritada chizib belgilangan joy, uning o'z yetkazish narxi va shartlari bor.
Hudud chizilmaguncha yetkazish filial radiusi va restoran narxi bilan ishlaydi. Birinchi hududni chizgan zahoti narx hududlar bo'yicha hisoblana boshlaydi.

### Yetkazish narxi usuli

Sahifaning boshida **Yetkazish narxi qanday hisoblansin?** degan tanlov bor, sahifa nomi ham **Yetkazish narxi** bo'ladi
(ko'rinmasa, restoraningizda hali yoqilmagan — RIZQIM bilan bog'laning):

- **Bitta narx** — hamma manzilga bir xil narx, u **Sozlamalar** dan olinadi.
- **Hududlar** — har bir hududning o'z narxi (pastda "Hudud chizish").
- **Km bo'yicha** — manzil uzoqroq bo'lsa, narx ko'proq; tizim o'zi hisoblaydi.

**Km bo'yicha** uchun to'rtta raqam yoziladi. Masalan: **Boshlang'ich narx** 8 000 so'm, **Shu narxga kiradigan masofa** 2 km,
**Keyingi har 1 km narxi** 1 500 so'm, **Eng ko'p narx** 30 000 so'm. Yonidagi jadvalda mijoz 1, 3, 5 va 10 km uchun
qancha to'lashi darrov ko'rinadi. **Shu summadan yetkazish bepul** ixtiyoriy: bo'sh qoldirsangiz, hech qachon bepul emas.
Narx 500 so'mgacha yaxlitlanadi. **Saqlash** ni bosmaguningizcha hech narsa o'zgarmaydi.

Bir nechta filial bo'lsa, birinchi marta yozilgan narx hammasiga yetadi; boshqasiga boshqa narx kerak bo'lsa, **Alohida narx qo'yish**
ni bosing. Alohida narxi yo'q filiallar narxni o'sha filialdan oladi: u o'zgarsa, ularniki ham o'zgaradi. Jadvalda **Yetkazilmaydi** deb chiqsa, masofa filialning yetkazish radiusidan uzoq (**Filiallar** da o'zgartiriladi).
Filial xaritada belgilanmagan bo'lsa, undan yetkazilmaydi. Usulni almashtirsangiz, chizilgan hududlar o'chib ketmaydi.

### Hudud chizish

1. **Yetkazish hududlari** → **Yangi hudud**.
2. Formada: **Nomi** (masalan, "Markaz"), kerak bo'lsa **Filial** (tanlansa, bu hududdagi buyurtmani faqat shu filial qabul qiladi;
   bo'sh bo'lsa — **Eng yaqin ochiq filial**).
3. Narx va shartlar: **Yetkazish narxi**, **Eng kam buyurtma**, **Bepul yetkazish chegarasi**, **Taxminiy vaqt**.
   Bepul chegara bo'sh bo'lsa — hech qachon bepul emas; 0 bo'lsa — doim bepul.
4. **Ustuvorlik**: hududlar ustma-ust tushsa, kattasi tanlanadi.
5. Xaritada **Yangi shakl** ni bosing, nuqtalarni birma-bir bosib chizing, so'ng birinchi nuqtani bosing yoki **Shaklni yopish**.
   Xato nuqtani **Oxirgi nuqtani olib tashlash** bilan qaytaring, **Hammasini tozalash** — qaytadan boshlash.
6. **Hududni saqlash**.

Xaritada qizil nuqtalar — filiallar; yashil — faol hudud; kulrang — faol emas; to'q sariq — tanlangan hudud.

Hudud shaklini o'zgartirish: ro'yxatdan hududni oching, nuqtani sudrab joyini o'zgartiring, shakl chetini bosib nuqta qo'shing,
nuqtani o'ng tugma bilan bosib (telefonda uzoq bosib) o'chiring. **Hudud faol** belgisini olib tashlasangiz, u yerga yetkazilmaydi.
O'chirish: **Hududni o'chirish**. Eski buyurtmalarda hudud o'sha paytdagidek qoladi.

Xarita yuklanmasa, **GeoJSON** maydoniga tayyor shaklni qo'yib **Xaritaga qo'llash** ni bosish mumkin.

## 11. Hisobotlar va CSV

**Hisobotlar** — savdo ko'rsatkichlari tanlangan davr bo'yicha.

1. **Davr** ni tanlang: **Bugun**, **Kecha**, **Oxirgi 7 kun**, **Oxirgi 30 kun**, **Shu oy** yoki **Boshqa davr**
   (shunda **Boshlanish sanasi** va **Tugash sanasi** yoziladi).
2. **Guruhlash**: **Kun**, **Hafta**, **Oy**.
3. Filial — yuqori paneldagi tanlovdan olinadi. Hisobot sarlavhasida qaysi filial va qaysi vaqt mintaqasi ekani yoziladi.

Sahifada: **Tushum**, **Buyurtmalar**, **O'rtacha chek**, **Bekor qilingan**; **Tushum dinamikasi** grafigi (**Grafik** / **Jadval**);
**Qayerdan kelgani bo'yicha**, **Filial bo'yicha**, **To'lov usuli bo'yicha**, **Buyurtma turi bo'yicha**; **Eng ko'p sotilgan taomlar**
(**Soni bo'yicha** / **Tushum bo'yicha**). Tushum faqat yetkazilgan buyurtmalardan hisoblanadi.

### Tayyorlash vaqti

**Tayyorlash vaqti** bo'limi (hisobot ruxsati bor xodimga): oshxona qanchada tayyorlayapti. Filial, davr (ko'pi bilan 31 kun) va sex
tanlanadi; sahifada mediana va 90% vaqt, maqsaddan oshganlar soni, sex, taom va soat bo'yicha jadvallar. Tushlik soatida qaysi
sex ortda qolayotganini shu yerdan ko'rasiz: [fast-food.md](fast-food.md#11-tayyorlash-vaqti-hisoboti).

### Tahlil: band vaqt, solishtirish, filiallar, bekor qilishlar, sifat

**Hisobotlar** → **Tahlil** yorlig'i (restoran egasi va hisobot ruxsati bor menejer uchun). Davrni tanlaysiz (ko'pi bilan 93 kun), pastdagi bloklar shu davr va yuqori paneldagi filial bo'yicha chiqadi. Filialga biriktirilgan menejer faqat o'z filialini ko'radi.

- **Solishtirish**: **Yo'q**, **Oldingi davr** yoki **O'tgan yil**. Jadvalda tushum, buyurtmalar, yetkazilgan, o'rtacha chek va bekor qilinganlar uchun hozirgi va oldingi davr, hamda farqi ("+150 000 so'm · +12%") chiqadi. Oldingi davrda 0 bo'lsa, foiz o'rniga **—** yoziladi (0 dan foiz hisoblanmaydi).
- **Hafta kunlari bo'yicha**: dushanbadan yakshanbagacha tushum va buyurtmalar. Eng kuchli kun boshqa rangda.
- **Hafta kuni va soat bo'yicha band vaqt**: kunlar × 24 soat jadvali; katakda shu soatda joylashtirilgan buyurtmalar soni, rang to'qroq bo'lsa band. Katak ustiga olib borsangiz ("Juma, 19:00: 9 ta buyurtma") yoziladi.
- **Filiallar**: faqat bir nechta filial bo'lsa chiqadi. Har filial uchun buyurtmalar, tushum, o'rtacha chek, bekor qilish ulushi, **Tayyorlashni boshlash** (qabul qilingandan tayyorlash boshlangunga qadar) va yetkazish vaqti; solishtirish yoqilgan bo'lsa tushum farqi ham.
- **Bekor qilishlar**: bekor qilingan buyurtmalar soni, yo'qotilgan tushum, sabablar (sodir bo'lganlari), kim bekor qilgani, to'lanmay o'zi bekor bo'lgan onlayn buyurtmalar va qisman qaytarishlar.
- **Xizmat sifati** (faqat Telegram va mobil buyurtmalar): qabul qilish ulushi va vaqti, **Tayyor bo'lguncha** (qabul qilingandan tayyor bo'lgunga qadar), baho. "Restoran yopiq turgan vaqt" qatori daqiqalarni ikkiga bo'lib ko'rsatadi: shundan **restoran egasi tomonidan** (ochiq/yopiq tugmasi, filial pauzasi) va **platforma tomonidan** (to'xtatish, qarz bloki). Hisob jurnal boshlanishidan keyin boshlangan bo'lsa, tagida "Hisob shu kundan boshlab: ..." yoziladi. Davr jurnaldan oldin tugagan bo'lsa, qatorda **Ma'lumot yo'q** turadi.

Har blok tagida **Asos** yozilgan: raqamlar qaysi sanaga qarab hisoblangani. Buyurtma bloklari buyurtma joylashtirilgan sana va soat (restoran vaqti) bo'yicha; qisman qaytarishlar — qaror qilingan sana bo'yicha va tushumdan ayirilmaydi; **Soatlik** va **Kunlik** bo'limlari — to'lov/kassa smenasi bo'yicha. Shu sababli bu bo'limlardagi tushum raqami bir-biriga aynan teng bo'lmasligi mumkin: ularni bir narsa deb solishtirmang.

Har blokda **CSV** va **XLSX** tugmalari: fayl shu davr va filial bo'yicha yuklanadi (**Filiallar** — tanlangan solishtirish bilan). **Soatlik** bo'limida ham shu ikkita tugma bor. Juda tez-tez yuklasangiz, biroz kutish kerak.

### Mijozlar: yangi va qaytgan mijozlar, qaytish jadvali, doimiy mijozlar

**Hisobotlar** → **Mijozlar** yorlig'i. Davrni tanlaysiz; pastda:

- **Davr natijalari**: faol mijozlar, yangi (restoranda birinchi buyurtmasi shu davrda) va qaytgan (birinchi buyurtmasi avval bo'lgan) mijozlar, qaytganlar ulushi, bir mijozga to'g'ri keladigan buyurtmalar, tushum va uning yangi / qaytgan mijozlarga bo'linishi. Kassada yoki agregatordan kelgan buyurtmaning mijozi yo'q: ular alohida satrda ("Mijozsiz buyurtmalar") aytiladi, mijoz sonlariga kirmaydi, tushumga kiradi.
- **Oylar**: har oy uchun yangi va qaytgan mijozlar (ustunlar va jadval) hamda "30 kunda qaytgan" — oyning yangi mijozlaridan 30 kun ichida yana buyurtma berganlar ulushi. Oy tugagach 30 kun o'tmaguncha bu son **—** turadi.
- **Mijozlar nechta buyurtma bergan**: 1, 2, 3–4, 5–9 va 10+ buyurtma bergan mijozlar soni.
- **Yangi mijozlar keyingi oylarda qaytadimi** (jadval): qator — restoranda birinchi buyurtma oyi, ustun — shundan keyingi oy, katak — o'sha oyda yana buyurtma bergan mijozlar foizi (rang to'qroq bo'lsa, ko'proq qaytgan). Oylar sonini 6 dan 24 gacha tanlash mumkin. Mijozi kam qatorda foiz keskin o'zgaradi: bitta mijoz ham katta farq qiladi.
- **Doimiy mijozlar**: butun vaqt bo'yicha eng ko'p buyurtma bergan 20 tagacha mijoz (kamida 2 ta buyurtma): qisqartirilgan ism ("Aziz R."), yashirilgan telefon, buyurtmalar, tushum, oxirgi buyurtma. Yuqori paneldan bitta filial tanlansa, bu jadval chiqmaydi (u butun restoranniki). Yuklab olinadigan faylda telefon umuman yo'q.

**—** (chiziqcha) degani "bu son hisoblanmagan yoki ko'rsatib bo'lmaydi": 0 emas. Chiziqcha ikki holatda chiqadi: (1) tungi hisob hali bir marta ham bajarilmagan (yangi va qaytgan mijozlar ertasiga chiqadi), (2) siz bitta filialga biriktirilgan menejersiz: yangi va qaytgan mijoz butun restoranning birinchi buyurtmasiga qarab aniqlanadi, shuning uchun bu sonlar sizga ko'rsatilmaydi. Biznes egasi yuqori paneldan filial tanlasa, chiziqcha chiqmaydi: raqamlar shu filial bo'yicha, yangi va qaytgan mijoz esa baribir butun restoran bo'yicha aniqlanadi, doimiy mijozlar ro'yxati yashirin turadi. "30 kunda qaytgan" ustunidagi chiziqcha — 30 kun hali o'tmagan yoki yangi mijoz yo'q. Qaytish jadvali va **Buyurtmagacha yo'l** butun restoran uchun: filialga biriktirilgan menejer "Bu hisobot butun restoran uchun: uni faqat biznes egasi yoki butun restoran menejeri ko'ra oladi." izohini ko'radi (**Buyurtmagacha yo'l**ga filial tanlovi ta'sir qilmaydi). Kassaga PIN bilan kirilganda bu hisobotlar ko'rinmaydi: panelga o'z hisobingiz bilan kiring.

Mijoz hisobi har tunda yangilanadi, shuning uchun bugungi buyurtmalar ertasiga qo'shiladi. Bu ma'lumot **statistika yoqilgandan keyingina** paydo bo'ladi: undan oldin **"Statistika hali yig'ilmayapti"** yozuvi turadi, bu xato emas. **CSV** va **XLSX** tugmalari hisobotni (davr bo'yicha) va qaytish jadvalini yuklaydi.

### Buyurtmagacha yo'l: mijoz Mini Appda qayergacha yetib boradi

**Hisobotlar** → **Buyurtmagacha yo'l** yorlig'i. Mini App ochgan mijozlar qadamma-qadam: restoranni ko'rdi → savatga qo'shdi → buyurtmani rasmiylashtirdi → buyurtma berdi → tasdiqlandi → yetkazildi. Har qadam yonida kirishlar soni, **boshidan** (birinchi qadamga nisbatan) va **oldingisidan** foiz, ustunning uzunligi ham shuni ko'rsatadi. Keyingi qadamga yetgan mijoz oldingilarida ham sanaladi.

- **Faqat tugagan haftalar va kamida 5 mijoz kirgan haftalar ko'rsatiladi.** Davom etayotgan hafta ko'rsatilmaydi, qisman ham emas. Mijoz kam kirgan haftaning sonlari yashirilgan: ularda bir-ikki kishining harakati ko'rinib qolishi mumkin. Bunday hafta jadvalda sanasi va sababi bilan turadi: **"Hafta tugamagan"** yoki **"Kam tashrif: ko'rsatilmaydi"**; uning sonlari yo'q (0 emas).
- **Haftalar** jadvali: har hafta bo'yicha ko'rdi, savat, rasmiylashtirish, buyurtma, tasdiqlandi, yetkazildi va **Kirishi yozilmagan buyurtma** (Mini App yoki mobil ilovadan kelgan, lekin harakati yozilmagan buyurtmalar: savdo hisobotida bor, yuqoridagi qadamlarda yo'q).
- **Ko'rilgan va savatga solingan taomlar**: har taomni nechta mijoz ko'rgan, nechtasi savatga qo'shgan, nechta buyurtma berilgan va savat ulushi. Taom menyudan to'g'ridan-to'g'ri ham qo'shilishi mumkin, shuning uchun ulush 100% dan oshishi mumkin. Faqat ko'rsatilgan haftalar qo'shiladi.

Bu hisobot butun restoran uchun: filialga biriktirilgan menejer uni ko'rmaydi. Ma'lumot **statistika yoqilgandan keyingina** yig'ila boshlaydi; shu vaqtgacha **"Statistika hali yig'ilmayapti"** turadi. Birinchi haftalar ko'rinishi uchun statistika yoqilgandan keyin kamida bir hafta tugashi kerak. **CSV** va **XLSX** tugmalari shu qadamlarni va taomlar jadvalini yuklaydi.

### CSV yuklab olish

CSV — Excel yoki Google Sheets'da ochiladigan fayl.

1. **Fayl turi** ni tanlang: **Buyurtmalar**, **Savdo** yoki **Taomlar**.
2. **CSV yuklab olish** ni bosing. Fayl kompyuteringizga tushadi: "Fayl yuklab olindi: ...".

Chegaralar: davrda buyurtmalar juda ko'p bo'lsa, "Bu davrda buyurtmalar juda ko'p" chiqadi: qisqaroq davr tanlang.
Juda tez-tez yuklasangiz (daqiqada 6 ta, kuniga 100 ta), biroz kutish kerak.

## 12. Moliya

Moliya bo'limi biznes egasiga ochiq (menejerga biznes egasi ruxsat bersa). Balans, pul yechish va to'ldirish tugmalari faqat biznes egasiga ko'rinadi.

- **Hamyon** — Rizqim sizga to'laydigan mablag'. Hamyonda doim **minimal qoldiq** qolishi kerak (sahifada yozilgan).
- **Qarz hisobi** — Rizqim oldidagi qarz (komissiya, obuna). Manfiy bo'lsa, oldindan to'langan. **Kredit limiti** va **Komissiya** foizi ham shu yerda.
- **Komissiya nimadan olinadi:** faqat taomdan, yetkazish haqidan emas. Masalan taom 100 000 + yetkazish 12 000: 10% komissiya **10 000** so'm.
  Chegirma bergan bo'lsangiz, chegirmadan keyingi summadan. Bu qoida 2026-yil 30-dekabrda qabul qilingan: undan oldingi buyurtmalarda yetkazish haqi ham hisobga kirgan, ular o'zgarmaydi.
- Qarz kredit limitidan oshsa, qizil xabar chiqadi: "Buyurtma qabul qilish hozir bloklangan". Balansni to'ldiring.

### Pul yechish

1. **Pul yechish** tugmasi.
2. **Summa (so'm)** va **Karta raqami** (16 ta raqam), kerak bo'lsa **Izoh (ixtiyoriy)**.
3. **So'rov yuborish**. Holatini **Pul yechish so'rovlari** ro'yxatida ko'rasiz (**Kutilmoqda**, **To'langan**, **Rad etilgan**).

### Balansni to'ldirish

1. **Balansni to'ldirish** tugmasi.
2. **Summa** va **To'lov tizimi** ni tanlang.
3. **To'lov sahifasini yaratish**, so'ng **To'lov sahifasini ochish**. To'lov tugagach balans yangilanadi.

### Tarixlar

Pastdagi bo'limlar: **Qarz hisobi**, **Hamyon tarixi**, **Onlayn to'lovlar**, **Pul yechish so'rovlari**, **Tarif va hisob-fakturalar**.
Hammasida **Turi**, **Holati** bo'yicha filtr va sahifalash bor.

**Davr akti.** Moliya → **Davr akti** tabi (shuningdek `/finance/statement` sahifasi). Davrni tanlang: **O'tgan oy** (boshida shu),
**Shu oy**, **Oxirgi 3 oy**, **Shu yil** yoki **Boshqa davr** (ko'pi bilan 366 kun, boshlanish sanasi kelajakda
bo'lmasin; kunlar restoran vaqtida, ikkalasi ham kiradi). Ekranda: restoran nomi, yuridik nomi, STIR, davr va vaqt
mintaqasi; ikki hisob — **Hamyon** (RIZQIM restoranga beradigan pul) va **Qarz** (restoran RIZQIM'ga beradigan pul) —
har birida davr boshidagi qoldiq, qatorlar (nomi, soni, summasi) va davr oxiridagi qoldiq; **Xulosa**; **Sof holat**
(hamyon − qarz: boshida, o'zgarish, oxirida). Summasi nol qatorlar yashirin — **nollarni ko'rsatish** ularni ochadi.
**Ma'lumot uchun** bloki (yetkazilgan buyurtmalar, tushum, kim yig'gani, to'lov usullari, chegirmalar, yetkazish haqi,
qisman qaytarilgan) pul qatori emas va qoldiqlarga kirmaydi. Davr hali tugamagan bo'lsa yoki tugaganiga 10 daqiqa
bo'lmagan bo'lsa **yopilmagan** belgisi chiqadi. Raqamlarni panel o'zi hisoblamaydi — serverdan kelganicha, tiyingacha
ko'rsatadi.

**CSV** va **XLSX** tugmalari aktni fayl qilib yuklaydi (XLSX da hamyon va qarz yozuvlari alohida varaqlarda; fayl ko'pi
bilan CSV — 200 000, XLSX — 100 000 yozuvni sig'diradi, ko'p bo'lsa davrni qisqartiring). **Chop etish sahifasi** — aktning
toza ko'rinishi, **Chop etish** tugmasi bilan. Agar yozuvlar o'zini isbotlamasa, akt raqamsiz "Bu davr uchun akt
tayyorlanmadi" xabarini beradi — RIZQIM jamoasi o'zi xabardor bo'ladi. Akt ma'lumot uchun, rasmiy solishtirma dalolatnoma
emas. Uni biznes egasi va biznes egasi Moliya ruxsatini bergan, filialga biriktirilmagan menejer ko'radi; filialga biriktirilgan xodimga
"Davr akti faqat butun restoran uchun" deb yoziladi (panelda tab ko'rinmaydi).

### Tarif va hisob-fakturalar

- **Joriy tarif**, davr, sinov muddati tugashi, amaldagi komissiya, qurilmalar soni, asosiy oylik to'lov va qurilma narxi.
- **Joriy davr uchun taxminiy hisob-faktura** — hozirgi hisob.
- **Hisob-fakturalar**: **Raqam**, **Davr**, **Summa**, **To'lov muddati** va holati (**To'lanmagan**, **To'langan**, **Bekor qilingan**).
  Hisob-faktura oy tugagach, keyingi oyning 1-sanasida chiqadi. Summa qarz hisobiga yoziladi va balansni to'ldirib to'lanadi.
  Sinov davrida hisob-faktura chiqmaydi.
- "Tarif biriktirilmagan" yozuvi bo'lsa, oylik to'lov yo'q, komissiya restoranning o'z foizida olinadi.
  Tarifni Rizqim jamoasi biriktiradi.

### Tarif va to'lov sahifasi

Chap menyuda **Tarif va to'lov** (Moliya ruxsati bor xodimga ko'rinadi). Bu sahifada:

- **Joriy tarif** — Start, Asosiy yoki Pro; holati (**Sinov davri**, **Faol**, **To'lov muddati o'tgan**, **Sozlamalar yopiq**),
  **To'lov davri** (oylik yoki yillik), **Oylik narx**, **Joriy davr**. Sinov davrida "Sinov davri: 5 kun qoldi" yoziladi;
  sinov 14 kun, hisob-faktura chiqmaydi.
- **Qurilmalar** — kassa va oshxona ekrani: tarifga nechta kiradi, hozir nechta faol (`1 / 1 ta`). Tarifdan ortiqlari uchun
  oyiga qo'shimcha narx: **qo'shimcha kassa 59 000 so'm**, **qo'shimcha oshxona ekrani 29 000 so'm**. Ofitsiant telefonlari
  **cheksiz va bepul**.
- **Imkoniyatlar** — tarifga nima kirgani: **Bron**, **Zaklad**, **Nasiya**, **Oshxona ekrani**, **Xizmat haqi**,
  **Filiallar hisoboti**, **Yandex va Uzum buyurtmalari**, **Banket**. Tarifda yo'qlari yonida qaysi tarifda borligi yoziladi:
  **Asosiy tarifda bor** yoki **Pro tarifda bor**. Zal, xona puli, choy-non, smena va RIZQIM buyurtmalari har tarifda bor.
- **Hisob-fakturalar** — raqam, davr, summa, **Qoldiq** (hali to'lanmagani), to'lov muddati va holati; muddati o'tganiga
  **Muddati o'tgan** belgisi qo'yiladi.
- **Qanday to'lanadi** — Moliya sahifasida **Balansni to'ldirish** (Click yoki Payme). To'lov avval eng eski hisob-fakturani
  yopadi, qolgani komissiya qarziga o'tadi. Hisob-faktura to'liq yopilishi bilan cheklovlar **darhol** ochiladi.

### "Asosiy tarifda bor" yozuvi

Tarifda yo'q imkoniyat o'z sahifasida xato bilan emas, tushuntirish bilan ko'rinadi. Masalan Start tarifda:

- **Bronlar** sahifasida **Bron — Asosiy tarifda bor** lentasi chiqadi, **Bron qo'shish** tugmasi o'chiq turadi; taqvim va mavjud
  bronlar ochiq qoladi.
- **Nasiya** sahifasida **Hisob ochish** o'chiq; mavjud hisoblar, ko'chirma va qarzdorlar ro'yxati ishlayveradi.
- **Sozlamalar → Xizmat haqi**da **Foiz** maydoni o'chiq (**Xizmat haqi Asosiy tarifda bor. Hozir faqat joy puli sozlanadi.**);
  joy pulini o'zgartirish mumkin. Xuddi shunday zalning o'z xizmat haqi oynasida.
- **Qurilmalar → Ulash kodini yaratish**da **Turi: Oshxona ekrani** tanlansa, "Oshxona ekrani Asosiy tarifda bor" yoziladi
  va **Kod yaratish** o'chiq turadi.

Sahifa eskirib qolgan bo'lsa-yu, server baribir rad etsa, shu gap qizil xabar bilan chiqadi: "Bron Asosiy tarifda bor. Hozirgi
tarifingizda yo'q." Tarifni Rizqim jamoasi o'zgartiradi; o'zgargach sahifani yangilang.

### To'lanmagan hisob-faktura: lenta va cheklov

Hisob-faktura muddatidan keyin panelning tepasida (har sahifada) lenta chiqadi:

| Qachon | Lenta | Nima bo'ladi |
|---|---|---|
| muddatdan 1, 3 va 7-kuni | **To'lov muddati o'tdi — X kundan keyin sozlamalar yopiladi** (sariq) | hamma ishlaydi; Telegramga ham eslatma keladi |
| muddatdan 8-kunidan | **Sozlamalar yopiq — to'lov qiling** (qizil) | yangi sozlamalar va tarifdan ortiq imkoniyatlar yopiladi |

Lentada hisob-faktura raqami, qoldiq va **To'lash** tugmasi (Tarif va to'lov sahifasiga) bor.

**Yopilganda nima o'zgarmaydi:** kassa to'lov qabul qiladi, schyot yopadi, chek (fiskal ham) chiqaradi, smena va pulni qaytarishni
bajaradi; menyu, stop-list, xodimlar, printerlar va filialning kassa sozlamalari ham ochiq qoladi. **Nima yopiladi:** xizmat haqi
va joy puli, zal va stollar, xona narxlari, choy-non sozlamalari, sexlar, tarifdagidan ortiq yangi qurilma (buzilgan qurilmani
o'chirib, o'rniga yangisini ulash mumkin). To'lov tushishi bilan hammasi darhol ochiladi.

## 13. Marketing

**Marketing** bo'limi (chap menyuda **Hisobotlar** dan keyin) restoraningizning mijozlar uchun havolasini, uning QR kodini va o'z
kampaniyalaringizni ko'rsatadi. Ko'rish uchun hisobotlarni ko'rish ruxsati kerak, o'zgartirish uchun **Sozlamalar** ruxsati
(PIN bilan kirgan xodim o'zgartira olmaydi). Bo'lim butun restoran uchun: bitta filialga biriktirilgan menejer o'rniga
"butun restoran uchun" degan izoh ko'radi.

- **Restoran havolasi.** Mini App va bot havolalari, yonida **Nusxa olish**. Telegram bot hali sozlanmagan bo'lsa, havola o'rniga izoh turadi.
- **Sonlar.** Jami (havola va hamma kampaniyalar) va faqat restoran havolasi bo'yicha: ro'yxatdan o'tganlar, buyurtma berganlar, buyurtmalar
  va tushum. Faqat sonlar, mijozning ismi yoki raqami ko'rsatilmaydi; buyurtma va tushum — faqat shu restoranning yetkazilgan buyurtmalari, mijoz Mini App yoki mobil ilovada o'zi bergan (kassadagi buyurtmalar kirmaydi).
  Tepada **"Statistika hali yoqilmagan"** degan izoh tursa, havola ishlaydi, lekin sonlar hozircha 0 bo'lib turadi.
- **QR kod.** Rasm shu yerning o'zida ko'rinadi; **PNG yuklab olish**, **SVG yuklab olish** va **Chop etish** (SVG bosmaxona uchun qulay).
- **Kampaniyalar.** Instagram, varaqa, bloger kabi har reklama joyi uchun alohida havola. Har birining soni, holati (faol, kutilmoqda, tugagan, o'chiq),
  tugash sanasi va o'z QR kodi (PNG/SVG) bor. **Yangi kampaniya** — nomi, reklama joyi va ixtiyoriy tugash vaqti; kod va havolani server beradi va u
  o'zgarmaydi. **O'zgartirish** nom va tugash vaqtini o'zgartiradi, **O'chirib qo'yish** havolani sanashdan to'xtatadi (sonlar saqlanadi).
  Kampaniya o'chirilmaydi. Bir vaqtda ko'pi bilan 20 ta kampaniya yoqiq bo'lishi mumkin, restoranda jami 200 tagacha; chegaraga yetsa, panel buni aytadi
  (keraksizini o'chirib qo'ying yoki mavjudidan foydalaning).
- **Kampaniya hisoboti.** Kampaniya qatoridagi **Hisobot** tugmasi shu kampaniyaning davr bo'yicha hisobotini ochadi (davrni tanlaysiz, ko'pi bilan 93 kun). Tepada jami: **Mini App kirishlar**, ro'yxatdan o'tganlar, buyurtma bergan mijozlar, buyurtmalar va tushum; pastda kunma-kun ustunlar va jadval. Kirishlar — ilova necha marta ochilgani, odamlar soni emas, va ular Toshkent kuni bo'yicha sanaladi (boshqa vaqt mintaqasidagi restoranda ham): kunlar bir necha soatga siljib ko'rinishi mumkin. Buyurtma va tushum — faqat shu restoranning yetkazilgan buyurtmalari, mijoz Mini App yoki mobil ilovada o'zi bergan (kassadagi buyurtmalar kirmaydi). Mijozning ismi yoki raqami, platforma komissiyasi va boshqa restoranlar ko'rsatilmaydi. Ma'lumot **statistika yoqilgandan keyingina** paydo bo'ladi; undan oldin **"Statistika hali yig'ilmayapti"** turadi.

## 14. Xatolar va yechimlar

| Xabar yoki holat | Nima qilish kerak |
|---|---|
| **Ma'lumot yuklanmadi** | Internetni tekshiring, **Qayta urinish** ni bosing |
| **Xatolik yuz berdi. Qayta urinib ko'ring.** (butun sahifa o'rnida) | Sahifa ochilmay qoldi. **Qayta urinish** ni bosing. Panel shu xatoni (ism, telefon va tokensiz) platforma jamoasiga o'zi yuboradi, siz hech narsa yozishingiz shart emas |
| **Serverga ulanib bo'lmadi** | Internetni tekshiring. Biroz kutib qayta urining |
| **Bu amal uchun ruxsatingiz yo'q** | Bu ishni sizning lavozimingiz qila olmaydi. Biznes egasi bilan gaplashing |
| **Bu hisob uchun panelga kirish yo'q** | Panel faqat biznes egasi va menejer uchun. Boshqa raqam bilan kiring |
| **Juda ko'p urinish** | 1–2 daqiqa kuting |
| SMS kelmayapti | 60 soniya kuting, **Kodni qayta yuborish**. Raqam kirish raqami sifatida yozilganini biznes egasidan so'rang |
| Yangi buyurtma ovozi yo'q | Sahifani bir marta bosing. Karnay belgisi yoqilganini tekshiring. Brauzer ovozni bloklamaganini ko'ring |
| Buyurtma o'zi chiqmayapti | **Jonli** o'rniga "Har 15 soniyada yangilanadi" yozilgan bo'lsa, kuting — ro'yxat baribir yangilanadi |
| Menyu bo'limi yo'q | Sizda menyuni ko'rish ruxsati yo'q |
| Planshet kodni qabul qilmayapti | Kod 10 daqiqada eskiradi va bir marta ishlaydi: **Yangi kod** yarating |
| Tugma o'chiq, yonida **Asosiy tarifda bor** | Tarifingizda bu imkoniyat yo'q ([Tarif va to'lov sahifasi](#tarif-va-tolov-sahifasi)). Tarifni Rizqim jamoasi o'zgartiradi |
| Tepada sariq yoki qizil lenta **To'lov muddati o'tdi** / **Sozlamalar yopiq** | Hisob-faktura to'lanmagan: **To'lash** → Moliya → **Balansni to'ldirish**. To'lov tushishi bilan lenta yo'qoladi, kassa hech qachon to'xtamaydi |
