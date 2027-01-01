# Telegram Mini App: biznes egasi, menejer va kuryer uchun qo'llanma

Mini App — Telegram ichida ochiladigan ilova. Telefondan ishlash uchun qulay: buyurtmani qabul qilish, taom tugaganini
belgilash, kuryer sifatida yetkazish. Katta ishlar (menyu, hisobotlar, yetkazish hududlari) uchun kompyuterdagi
[hamkor paneli](hamkor-panel.md) qulayroq.

## 1. Kirish

Parol yoki SMS kod kerak emas: ilova sizni Telegram hisobingiz orqali o'zi taniydi.

1. Telegramda restoran botini oching va ilovani ishga tushiring.
2. Siz biznes egasi taklif qilgan xodim bo'lsangiz, ilova ish ekraningizni o'zi ochadi:
   biznes egasi uchun **Hisobot**, menejer uchun **Buyurtmalar**, kuryer uchun **Yetkazishlar**.

Xodim sifatida qo'shilish uchun biznes egasidan **taklif havolasi** oling va uni Telegramda bosing. Bir martalik havola sizni xodim qilib ulaydi.

Muammo bo'lsa:

- **Kirib bo'lmadi** — "Ilovani Telegram ichida qaytadan oching." Ilovani yopib, botdan qayta oching.
- Mijoz ekrani (katalog) ochilsa — siz hali xodim sifatida ulanmagansiz. Biznes egasidan taklif havolasini so'rang.
- **Internet yo'q** — internetni tekshiring.

Tilni o'zgartirish: **Profil** → **Ilova tili** (O'zbekcha, Русский, English).

## 2. Telefonda nima bor, panelda nima bor

| Ish | Telefon (Mini App) | Kompyuter (hamkor paneli) |
|---|:-:|:-:|
| Buyurtmalarni qabul qilish, rad etish, kuryer biriktirish | ha | ha |
| Stop-list va qozon | ha | ha |
| Xodim qo'shish, PIN o'rnatish | ha (biznes egasi) | ha |
| Filial ish vaqti | ha | ha |
| Taom qo'shish va narxini o'zgartirish | ha, oddiy shaklda (biznes egasi) | ha, to'liq |
| Kg bo'yicha sotiladigan taom, qo'shimchalar, savdo yo'li narxlari | yo'q | ha |
| Yetkazish hududlarini xaritada chizish | yo'q | ha |
| Filial manzili, hududi va radiusi | yo'q (panelda o'zgartiriladi) | ha |
| Hisobotlar, CSV | faqat qisqa **Hisobot** (biznes egasida) | to'liq hisobot, CSV |
| Moliya: balans, pul yechish | ha (biznes egasi) | ha |
| Oshxona planshetini ulash | yo'q | ha |
| Lavozimni o'zgartirish | yo'q | ha |
| Yangi buyurtma ovozi | ha (**Buyurtmalar** ekrani) | ha |

Ilova ochiq turganda yangi buyurtmalar o'zi chiqadi va **Buyurtmalar** ekrani yangi buyurtmada qisqa signal chaladi (panel
bilan bir xil ovoz). Telegram ovozni faqat ekranga bir marta tegingandan keyin ruxsat beradi: ekran ochilganda "Yangi buyurtma
ovozi uchun ekranga bir marta teging." yozuvi chiqsa, istalgan joyga teging. Ovozni sarlavha yonidagi qo'ng'iroqcha tugmasi
o'chiradi va yoqadi (telefonda eslab qolinadi). Ilova yopiq yoki fonda bo'lsa signal chalinmaydi: buyurtmalarni doim kuzatib
turadigan joyda (kassada, oshxonada) hamkor panelini ochiq qoldiring.

## 3. Pastki menyu: kim nimani ko'radi

Ekran pastida tugmalar bor. Lavozimga qarab:

- **Biznes egasi**: **Hisobot**, **Menyu**, **Buyurtmalar**, **Xodimlar**, **Profil**.
- **Menejer**: **Buyurtmalar**, **Stop-list**, **Profil**.
- **Kuryer**: **Yetkazishlar**, **Profil**.

Qolgan bo'limlar (**Stop-list va qozon**, **Filiallar va ish vaqti**, **Balans va to'lovlar**, **Restoran ma'lumotlari va ish vaqti**,
**Shikoyatlar**) **Profil** ekranida ro'yxat bo'lib turadi (biznes egasi uchun **Restoran sozlamalari**, menejer uchun **Filial**).

## 4. Buyurtmalar (biznes egasi va menejer)

**Buyurtmalar** ekrani. Tepada sizning ismingiz va "Menejer boshqaruvi" yozuvi.

- Biznes egasida bir nechta filial bo'lsa, **Filial bo'yicha** ro'yxati chiqadi: **Barcha filiallar** yoki bitta filial. Menejer faqat o'z filialini ko'radi.
- Ikkita yorliq: **Faol (N)** va **Yakunlangan** (barcha yakunlangan buyurtmalar; paneldagi Buyurtmalar sahifasidagi ustun esa faqat bugungisi —
  **Bugun yakunlangan**).
- Faol buyurtmalar tepasida to'rtta hisoblagich: **Yangi**, **Tayyorlash**, **Tayyor**, **Kuryer**. Birini bossangiz, faqat shu buyurtmalar
  ko'rinadi. Yana bossangiz — hammasi qaytadi (**Hammasini ko'rsatish**).

### Buyurtma kartochkasi

Raqam (`#E101`), holat belgisi, vaqt, mijoz ismi, summa, turi (**Yetkazish**, **Olib ketish**, **Zalda**), to'lov usuli (to'langan bo'lsa
"To'langan"), manzil, mijoz izohi (sariq qutida) va **Tarkibi** (taomlar). Ochilmagan bo'lsa, **Tarkibi** ni bosing.

Rangli belgilar:

- **Kutmoqda: 12 daq** — serverdagi kutish vaqti (oshxona ekrani bilan bir xil hisob). Ranglar paneldagi Buyurtmalar sahifasidagi bilan bir xil:
  yangi buyurtma 5 daqiqadan sariq, 10 daqiqadan qizil; qabul qilingan yoki oshxonadagi buyurtma 20 daqiqadan sariq, 40 daqiqadan qizil.
- **To'lov kutilmoqda** — mijoz Click yoki Payme'da hali to'lamagan. Kartochka kulrang, **Qabul qilish** yo'q. To'lansa, signal chalinadi
  va buyurtma o'zi qabul bo'ladi; to'lanmasa, o'zi bekor bo'ladi.
  Siz yopilgach to'langan bo'lsa, o'zi qabul bo'lmaydi: qabul qilish yoki rad etishni o'zingiz tanlaysiz.
- **Bugun 17:00 ga · Tayyorlashni 16:30 da boshlang** — mijoz keyinroq olib ketadi. Hozir qabul qiling, vaqtida pishiring.
- **Oshxona: 2/5 tayyor** — oshxonada taomlar qancha tayyor. Hammasi tayyor bo'lsa yashil.
- **Puli kassada olinmagan** — naqd olib ketish buyurtmasi, filialda kassa smenasi ochiq, pulni kassir hali olmagan. Topshirish to'xtamaydi,
  lekin avval pul olinganini kassirdan so'rang. Telegramdagi buyurtma xabarida ham topshirilganda shu aytiladi.
- Holat belgisi: sariq — **Yangi**; ko'k — jarayonda; yashil — **Yetkazildi** (olib ketish va zaldagi buyurtmada **Topshirildi**); qizil — **Bekor qilindi** yoki **Rad etildi**.

### Tugmalar

Tugmalar buyurtma holatiga qarab chiqadi:

| Holat | Tugma |
|---|---|
| Yangi | **Qabul qilish**, **Rad etish** |
| Qabul qilindi | **Tayyorlashni boshlash**, **Bekor qilish** |
| Tayyorlanmoqda | **Tayyor bo'ldi**, **Bekor qilish** |
| Tayyor (yetkazish) | kuryerni tanlash va **Kuryerni biriktirish**, **Bekor qilish** |
| Tayyor (yetkazish), yangi imkoniyat yoqilgan bo'lsa | yana **Yo'lga chiqdi**: buyurtmani o'zingiz olib borasiz |
| Tayyor (olib ketish, zal) | **Mijozga topshirish**, **Bekor qilish** |
| Kuryer kutilmoqda | **Yo'lga chiqdi** |
| Yo'lda | **Yetkazib berildi** |

### Rad etish yoki bekor qilish

1. **Rad etish** (yangi buyurtma) yoki **Bekor qilish** ni bosing.
2. Ochilgan oynada sababni tanlang (masalan, **Taom qolmagan**, **Restoran yopiq**, **Mijoz so'rovi**, **Boshqa sabab**).
3. Xohlasangiz izoh yozing va tasdiqlang.

Sababsiz tasdiqlab bo'lmaydi. Yakunlangan buyurtmada sabab kartochkada ko'rinadi.

### Kuryer biriktirish

1. Tayyor yetkazish buyurtmasida **Kuryerni biriktirish** ro'yxatini oching.
2. Kuryerni tanlang (ism va Telegram nomi ko'rinadi). Tanlamaguncha **Kuryerni biriktirish** tugmasi o'chiq turadi.
3. **Kuryerni biriktirish** ni bosing.

Ro'yxat bo'sh bo'lsa, kuryer qo'shilmagan: **Xodimlar** bo'limidan qo'shing.

**Kuryeringiz bo'lmasa** *(yangi imkoniyat yoqilgan restoranda)*: olib boradigan odam **Yo'lga chiqdi** ni bosadi, mijozga bergach
**Yetkazib berildi** ni bosadi. Ikki kishi bossa, buyurtma birinchisida qoladi. Batafsil —
[hamkor paneli qo'llanmasida](hamkor-panel.md#kuryeringiz-bolmasa).

**Kuryerlar puli** sahifasining oxirida **Kuryerlar haqi** turadi: tanlangan kunlarda kim qancha yetkazgani va haqi. Pulni berib, **To'landi deb belgilash** ni
bosing; bu belgi, kassadan pul yozilmaydi.

### Buyurtma tafsiloti

Kartochkadagi **Batafsil** ni bosing. Ochiladi: mijoz (ism, telefon, **Qo'ng'iroq qilish**), yetkazish manzili (**Xaritada ochish**),
hudud, kuryer, **Taomlar**, **Hisob** (taomlar summasi, chegirma, yetkazish, xizmat haqi, joy puli, **Jami**), to'lov, qayerdan kelgani, filial,
**Holatlar tarixi** va **Har bir holat vaqti**. Ba'zi lavozimlar uchun mijoz ma'lumoti yashirilgan.

Yakunlangan buyurtmalar **Yakunlangan** yorlig'ida; ro'yxat oxirida yana yuklash tugmasi bor.

### Telegramga kelgan buyurtma kartasi

Yangi buyurtma restoran chatiga va menejerlarga bot xabari bo'lib ham keladi. Uni shu xabarning tugmalari bilan yuritsa bo'ladi:

| Holat | Tugma |
|---|---|
| Yangi | **Qabul qilish**, **Rad etish** |
| Qabul qilindi | **Tayyorlashni boshlash**, **Bekor qilish** |
| Tayyorlanmoqda (yetkazish) | **Yetkazishga berish**, **Bekor qilish** |
| Tayyorlanmoqda (olib ketish) | **Olib ketishga tayyor**, **Bekor qilish** |
| Tayyor (yetkazish) | **Yetkazishga berish**, **Bekor qilish** |
| Tayyor (olib ketish) | **Mijozga topshirildi**, **Bekor qilish** |
| Kuryer biriktirildi | **Yo'lga chiqdi** |
| Yo'lda | **Yetkazildi** |

**Olib ketishga tayyor** buyurtmani yakunlamaydi: mijozga "tayyor, olib ketishingiz mumkin" xabari boradi. Mijoz taomni olgach
**Mijozga topshirildi** ni bosing.

Buyurtmaga kassada, panelda yoki boshqa telefonda javob berilgan bo'lsa, eski kartadagi tugma hech narsani buzmaydi: bosganingizda
karta yangilanadi va hozirgi holatga mos tugmalar chiqadi. Bir nechta filialingiz bo'lsa, kartada filial nomi ham bor.

## 5. Stop-list va qozon (biznes egasi va menejer)

Menejer: pastki menyuda **Stop-list**. Biznes egasi: **Profil** → **Stop-list va qozon** (yoki **Menyu** ichidagi **Stop-list va qozon** tugmasi).

Biznes egasi yoki filialga bog'lanmagan (butun restoran) menejerda bir nechta filial bo'lsa, tepada **Filial** ni tanlaysiz; filialga
bog'langan menejer doim o'z filialida ishlaydi. Ikkita yorliq: **Stop-list** va **Qozon**.

### Taom tugadi

1. **Stop-list** yorlig'ida qidiruvdan foydalaning (**Taom yoki qo'shimcha qidirish**) yoki **Ko'rinish** filtri bilan **To'xtatilgan (N)** ni tanlang.
2. Taom yonidagi **Sotuvda** tumblerini o'chiring. Taom darhol sotuvdan chiqadi, qatorda **Tugadi** belgisi paydo bo'ladi.
3. Qaytarish uchun tumblerni yoqing.

Faqat qo'shimcha (masalan, sous) tugagan bo'lsa, **Qo'shimchalar** bo'limida o'sha qatorni o'chiring. Taom to'xtatilgan bo'lsa,
uning qo'shimchalari ustida "Taom to'xtatilgan" yoziladi.

### Qozon

1. **Qozon** yorlig'ida **Yangi qozon ochish** ni bosing.
2. **Taom**, kerak bo'lsa **Turi** (yoki **Hamma turlari**), **Taxminan nechta porsiya chiqadi**, **Izoh (ixtiyoriy)** ni yozing.
   Shu taomning oldingi qozoni bo'lgan bo'lsa, son tayyor turadi: "Oldingi qozondan 90 porsiya chiqqan".
3. **Qozonni ochish**.

Ochiq qozon kartochkasida **Qoldi: 12 / 40** ko'rinadi. Tugmalar: **Sanash** (qoldiq mos kelmasa, **Hozirgi qoldiq** ni
yozing) va **Tugadi** (qozon bo'shadi, taom sotuvdan olinadi; boshqa qozoni ochiq bo'lsa, o'shandan sotiladi). Yana osh pishirilsa, yangi qozon oching.

- **100 yozildi, 90 chiqdi:** qozon bo'shaganda **Tugadi** ni bosing.
- **100 yozildi, 104 chiqdi: hech narsa qilinmaydi.** Qoldiq 0 bo'lsa ham kassa va ofitsiant sotaveradi. Qozon bo'shaganda **Tugadi** ni bosing.

## 6. Xodimlar va PIN (biznes egasi)

Pastki menyuda **Xodimlar**. Yuqorida "Jami N ta xodim".

### Xodim qo'shish

1. **Yangi xodim qo'shish** shaklida **Lavozim** (**Menejer**, **Kassir**, **Ofitsiant**, **Oshpaz**, **Kuryer**), **Ism-familiya**
   va **Filialga biriktirish** ni to'ldiring.
2. **Kirish telefoni (ixtiyoriy)**: `+998XXXXXXXXX`. Yozsangiz, xodim shu raqamga kelgan SMS kod bilan hamkor paneliga kiradi.
3. **Xodim qo'shish** ni bosing.
4. Chiqqan **taklif havolasini** **Nusxa olish** yoki **Ulashish** bilan xodimga yuboring. U Telegramda bosganda ulanadi.
5. Yana qo'shish uchun **Yangi xodim qo'shish** (yoki **Barcha xodimlar**).

### Xodim bilan ishlash

Ro'yxatdagi xodim kartochkasida belgilar: **Taklif kutilmoqda**, **Telegram ulangan**, **PIN o'rnatilgan** / **PIN yo'q**, kirish raqami.
Pastga qaragan strelkani (**Boshqarish**) bossangiz, qilsa bo'ladigan ishlar ochiladi:

- **Kirish raqami**: **Raqam qo'shish** yoki **Raqamni o'zgartirish**. Xodim raqamni o'zi SMS bilan tasdiqlagan bo'lsa,
  "SMS bilan kirish yoqilgan" yozuvi chiqadi va raqamni o'zgartirib bo'lmaydi (xavfsizlik uchun).
- **Kassa uchun PIN kod**: **PIN o'rnatish** / **PIN almashtirish** — 4 dan 6 gacha raqam; oddiy kodlar (0000, 1234) qabul qilinmaydi.
  **Kod: 1234** (raqam har xodimda boshqa) — xodimning kassaga kirish kodi. **PIN ni o'chirish** — xodim yangi PIN qo'yilguncha kassa va oshxona ekraniga kira olmaydi.
- **Filialni o'zgartirish** — ro'yxatdan yangi filial.
- **Xodimni o'chirish** — tasdiqlashdan keyin xodim ilovalarga kira olmaydi. To'lanmagan ish haqi bo'lsa, savolda aytiladi; uni
  o'chirgandan keyin ham hamkor panelida to'laysiz.

"Bu xodimni faqat ko'rishingiz mumkin." yozuvi bo'lsa, bu xodim bilan ishlash ruxsatingiz yo'q.

PIN nima uchun kerak: kassa yoki oshxona planshetiga kirish ([oshxona ekrani qo'llanmasi](oshxona-ekrani.md)).
Lavozimni o'zgartirish yoki planshetni ulash — kompyuterdagi [panelda](hamkor-panel.md).

## 7. Menyu (biznes egasi)

**Menyu** ekrani — menyudagi taomlar ro'yxati (paneldagi kabi "taom" deyiladi). Mini Appda taomni qo'shish va tahrirlash
soddalashtirilgan.

1. **Qo'shish** tugmasi. Yoki mavjud taomni bosing.
2. **Rasm yuklash**. **Asosiy ma'lumotlar**: **Sotuvda** tumbleri, **Kategoriya**, **Nomi**, **Ta'rifi (ixtiyoriy)**.
3. **Turlari va narxlari**: har bir turga **Nomi** (masalan, Mini, Katta, 1 L) va **Narxi (so'm)**.
4. Saqlang.

Ro'yxatda har bir taomda **Sotuvda** tumbleri bor: o'chirsangiz taom mijozlarga ko'rinmaydi (**Faol emas** yorlig'i chiqadi). Qalam — tahrirlash; chiqindi savat — o'chirish.
Kg bo'yicha sotiladigan taom (**Kilolab sotiladi** yorlig'i bor), qo'shimchalar va savdo yo'li narxlari faqat panelda tahrirlanadi.

## 8. Filial ish vaqti (biznes egasi va menejer)

**Profil** → **Filial ish vaqti** (menejer) yoki **Filiallar va ish vaqti** (biznes egasi).

1. Filial kartochkasida **Tahrirlash** ni bosing.
2. **Ochilish vaqti** va **Yopilish vaqti** ni yozing. Kechasi ishlasa, yopilish vaqti ochilishdan oldin bo'ladi (**Tungi smena**).
3. Kechayu kunduz ochiq bo'lsa, **Kechayu kunduz ochiq** ni yoqing. Ikkala vaqtni bo'sh qoldirsangiz, filial restoran ish vaqti bo'yicha ishlaydi.
   **Mijoz faqat shu vaqtda buyurtma bera oladi**; kassa soatga qaramaydi.
4. Kerak bo'lsa **Vaqtincha yopiq** ni yoqing: yopiq filialga buyurtma tushmaydi. U **o'zi ochilmaydi**, keyin shu yerda o'chirasiz.
5. **Saqlash**.

Hamkor ilovasi yoki panelda pauza qo'yilgan filial **Pauzada** deb turadi va soat nechagacha ekani yoziladi, masalan
**14:00 gacha pauza**: u vaqtida o'zi ochiladi. **Tahrirlash** da **Ochiq** ni tanlasangiz hozir ochiladi,
**Vaqtincha yopiq** ni tanlasangiz siz ochguningizcha yopiq turadi: ikkalasi ham pauzani tugatadi. Boshqa
narsani o'zgartirib saqlash pauzaga tegmaydi. Batafsil: [hamkor-panel.md, 9-bo'lim](hamkor-panel.md#9-filiallar-va-ish-vaqti).

Kartochkada **Hozir ochiq** yoki **Hozir yopiq** ko'rinadi. Manzil, hudud va radiusni o'zgartirish uchun hamkor panelidan foydalaning.

## 9. Hisobot, balans va sozlamalar (biznes egasi)

- **Hisobot** (biznes egasiga ochiladigan birinchi ekran): **Bugun**, **Hafta**, **Oy**, **Yil**. Umumiy savdo, to'lov turlari bo'yicha taqsimot,
  **Eng ko'p sotilganlar**, **Kuryerlar reytingi**. Tepadagi **Tushum va Excel hisobot** tugmasi (yoki **Profil** → **Tushum va
  Excel hisobot**) istalgan davr hisobotini va CSV faylini ochadi.
  **Batafsil tahlil** (ochilganda yuklanadi): oldingi davrga nisbatan tushum, buyurtmalar va o'rtacha chek farqi ("+150 000 so'm · +12%",
  oldingi davrda 0 bo'lsa foiz o'rniga **—**), hafta kunlari bo'yicha tushum va eng ko'p bekor qilish sabablari (uchtagacha). Asos —
  buyurtma joylashtirilgan sana (restoran vaqti). To'liq jadvallar va yuklab olish — hamkor panelining
  [Tahlil bo'limida](hamkor-panel.md#tahlil-band-vaqt-solishtirish-filiallar-bekor-qilishlar-sifat).
- **Hisobot** → **Tannarx kartasi** (faqat tannarxni ko'rish ruxsati bor foydalanuvchiga): nechta taomda retsept borligi, nechta
  taom zararga sotilayotgani, o'rtacha tannarx ulushi (%) va eng katta beshta zarar. Raqamlar tanlangan davrga bog'liq emas — **bugungi**
  retsept va narxlar bo'yicha. Karta faqat ko'rish uchun: masalliq narxi va retseptlar hamkor panelining **Tannarx** bo'limida
  kiritiladi ([tannarx.md](tannarx.md)).
- **Profil** → **Balans va to'lovlar**: hamyon va qarz hisobi, **Balansni to'ldirish**, pul yechish so'rovi (karta raqami bilan). Batafsil — panelning
  [Moliya bo'limida](hamkor-panel.md#12-moliya).
- **Profil** → **Restoran ma'lumotlari va ish vaqti**: **Restoran sozlamalari** (logo, banner, **Restoran ochiq**, **Ish vaqti**, **Yetkazib berish**,
  **Olib ketish**, **To'lov tizimlari**). Yangi imkoniyat yoqilgan restoranda **Yetkazib berish** o'rnida **Kim yetkazadi** turadi ([nima tanlash mumkin](hamkor-panel.md)).
- **Profil** → **Shikoyatlar**: mijoz shikoyatlariga javob yozish. Yangi shikoyat kelganda restoranning buyurtmalar
  chatiga va menejerlarga xabar boradi; javobingiz mijozga darhol yetib boradi.

## 10. Kuryer: yetkazish qadamlari

Pastki menyuda **Yetkazishlar**. Ekran tepasida ismingiz, **Kuryer sahifasi**, **Bugungi daromad** va **Yetkazilganlar** soni.
Ikkita yorliq: **Faol (N)** va **Topshirilganlar (N)**.

Sizga menejer buyurtma biriktirsa, u **Faol** yorlig'ida chiqadi. Hozircha buyurtma bo'lmasa: "Sizga hali buyurtma biriktirilmagan".

Har bir yetkazish kartochkasida: raqam, holat, mijoz ismi va telefoni (yashil telefon tugmasi — **Qo'ng'iroq qilish**),
manzil (**Xaritada ochish** — xaritada yo'nalish ochiladi), **Mahsulotlar**, to'lov: **To'langan** yoki **Naqd olinadi** (naqd pulni mijozdan olasiz).

Qadamlar:

1. Buyurtmani restorandan oling. Keyin **Yo'lga chiqdim** tugmasini bosing. Holat "Yo'lda" bo'ladi.
2. Manzilga boring. Kerak bo'lsa mijozga qo'ng'iroq qiling.
3. Buyurtmani topshiring, naqd bo'lsa pulni oling.
4. **Yetkazib berdim** tugmasini bosing. Buyurtma **Topshirilganlar** yorlig'iga o'tadi, **Yetkazilganlar** soni oshadi.

Bir nechta buyurtma bo'lsa, ilova joriy buyurtmani **Hozirgi** belgisi bilan ajratadi. Asosiy tugma ham Telegramning pastki katta tugmasi
sifatida chiqadi — shuni bosish ham mumkin. Yo'ldagi buyurtma birinchi o'rinda turadi.

Xato chiqsa ("Holatni yangilashda xatolik yuz berdi!" yoki "Buyurtmani topshirishda xatolik yuz berdi!"), internetni tekshirib qayta bosing.
