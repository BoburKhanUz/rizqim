# RIZQIM boshqaruv markazi: jamoa uchun qo'llanma

**Boshqaruv markazi** — RIZQIM xodimlari uchun veb-sahifa (`admin.<domen>`). Kompyuterda ham, telefonda ham ishlaydi.
Platformani boshqarishning hammasi shu yerda: buyurtmalar, restoranlar, obunalar, moliya, mijozlar va shikoyatlar, marketing,
monitoring, tizim sozlamalari va jamoaning o'zi. Restoran egalari uchun alohida hamkor paneli bor ([hamkor-panel.md](hamkor-panel.md)); bu qo'llanma faqat RIZQIM jamoasi uchun.

Qo'llanma oddiy tilda yozilgan. Nimadan boshlash kerak:

- **Yangi xodim**: [Kirish](#kirish), [2FA va tiklash kodlari](#2fa-va-tiklash-kodlari), [Menyu va qidiruv](#menyu-va-qidiruv),
  so'ng o'z rolingizning bo'limi ([Rollar](#rollar) jadvali qaysi rol nimani qilishini aytadi).
- **Birinchi marta ishga tushirayotgan superadmin**: [Birinchi ishga tushirish](#birinchi-ishga-tushirish).
- **Aniq ish kerak** (pul yechishni tasdiqlash, restoranni to'xtatish, promo-kod...): [Kundalik ishlar](#kundalik-ishlar-qadamma-qadam).

## Mundarija

**Boshlash**

1. [Birinchi ishga tushirish](#birinchi-ishga-tushirish)
2. [Kirish](#kirish)
3. [2FA va tiklash kodlari](#2fa-va-tiklash-kodlari)
4. [Menyu va qidiruv](#menyu-va-qidiruv)

**Kundalik ish**

5. [Bugun (bosh sahifa)](#bugun-bosh-sahifa)
6. [Ko'rsatkichlar](#korsatkichlar)
7. [Buyurtmalar](#buyurtmalar)
8. [Yetkazish](#yetkazish)
9. [Restoranlar](#restoranlar)
10. [Agentlar](#agentlar)
11. [POS va obunalar](#pos-va-obunalar)
12. [Moliya](#moliya)
13. [Mijozlar va yordam](#mijozlar-va-yordam)
14. [Marketing](#marketing)
15. [Monitoring](#monitoring)
16. [Integratsiyalar](#integratsiyalar)

**Tizim**

17. [Tizim sozlamalari](#tizim-sozlamalari)
18. [Jamoa](#jamoa)
19. [Rollar](#rollar)
20. [Harakatlar jurnali](#harakatlar-jurnali)
21. [Sessiyalarim](#sessiyalarim)
22. [Excel eksport](#excel-eksport)

**Qo'llanma va ma'lumotnoma**

23. [Kundalik ishlar: qadamma-qadam](#kundalik-ishlar-qadamma-qadam)
24. [Qayta tasdiq (kod) va sabab qachon so'raladi](#qayta-tasdiq-kod-va-sabab-qachon-soraladi)
25. [Telefon raqamlarini kim ko'radi](#telefon-raqamlarini-kim-koradi)
26. [Xatolar va yechimlar](#xatolar-va-yechimlar)

## Birinchi ishga tushirish

Bu bo'lim **serverni yangi ko'targan texnik xodim va birinchi superadmin** uchun. Hozircha jonli restoranlar yo'q, shuning uchun
eski ma'lumotlarni ko'chirish kerak emas: toza boshlaysiz. Server o'zi ([DEPLOY.md](../DEPLOY.md)) tayyor bo'lgach:

1. **Markaz ochiladimi tekshiring.** `docker compose ps` da `platform-admin` "healthy", `https://admin.<domen>/login` ochiladi.
   `backend/.env` da `ADMIN_APP_URL=https://admin.<domen>` yozilgan bo'lishi shart: taklif havolalari shu manzildan yasaladi.
2. **Birinchi superadminni yarating** (serverda, backend konteynerida):

   ```bash
   docker compose exec -u www-data backend php artisan rizqim:admin:create boss@rizqim.uz "Bosh admin"
   ```

   Buyruq `https://admin.<domen>/invite/...` ko'rinishidagi **bir martalik taklif havolasini** chiqaradi (72 soat amal qiladi).
   Uni nusxalab oling: yo'qotsangiz, `rizqim:admin:invite boss@rizqim.uz` yangisini beradi ([OPERATIONS.md](../OPERATIONS.md), 10-bo'lim).
3. **Havolani oching**, parol o'ylab toping (kamida 12 belgi), telefondagi ilovani ulang va **10 ta tiklash kodini** xavfsiz
   joyga saqlang ([2FA va tiklash kodlari](#2fa-va-tiklash-kodlari)). 2FA'ni 24 soat ichida yoqish kerak; o'tib ketsa, 2-bandning
   `invite` buyrug'i yangi havola beradi.
4. **Jamoani taklif qiling.** **Tizim → Jamoa → Xodim taklif qilish**: har bir odam uchun ism, email va bir yoki bir nechta rol. Markaz bir martalik
   havola ko'rsatadi — uni xodimga xavfsiz yo'l bilan yuboring ([Jamoa](#jamoa)). Kamida **ikkita** moliya vakolatli odam bo'lsin
   (masalan Moliya roli va superadmin): 1 000 000 so'mdan katta pul yechish va tuzatishni ikki kishi tasdiqlaydi
   ([Moliya](#moliya)). Ikkinchi superadmin ham tavsiya etiladi: yagona superadmin telefonini yo'qotsa, uni faqat serverdagi
   `rizqim:admin:reset-2fa` buyrug'i tiklaydi.
5. **Rollarni ko'zdan kechiring.** **Tizim → Rollar**: standart ruxsatlar ko'pincha yetadi; o'zgartirsangiz, har katak jurnalga yoziladi.
6. **Hududlarni yoqing.** **Tizim → Tizim sozlamalari → Viloyatlar va tumanlar**: ishlaydigan viloyat va tumanlarni "Faol" qiling
   (usiz Mini App manzil formasi va restoran arizasi bo'sh qoladi).
7. **Sozlamalar.** Xuddi shu sahifada: **Sozlamalar** (SMS usuli: haqiqiy SMS uchun "Eskiz" va uning email/paroli) va **To'lov
   tizimlari** (Payme/Click kalitlari, rejim). Kalitlar yozilgach hech qachon to'liq ko'rinmaydi ([Tizim sozlamalari](#tizim-sozlamalari)).
8. **Birinchi restoran.** **Restoranlar → Ulash jarayoni → Ariza qo'shish**, so'ng arizani "Restoranni yaratish" bilan restoranga
   aylantiring ([Restoranlar](#restoranlar)). Kamida bitta faol restoran bo'lmaguncha Mini App'ga hech kim kira olmaydi.
9. **Monitoring.** **Monitoring → Holat** "Hammasi joyida" ekanini tekshiring. Ogohlantirishlar Telegramda navbatchi guruhiga
   (`TELEGRAM_OPS_CHAT_ID`), u yo'q bo'lsa superadmin chatiga (`TELEGRAM_SUPERADMIN_CHAT_ID`) boradi; **Monitoring → Qoidalar**
   tepasida "Telegram guruhi sozlanmagan" yozuvi chiqmasligi kerak ([Monitoring](#monitoring)).
10. **Sinab ko'ring.** Chiqing va qayta kiring (parol + kod); "Sessiyalarim" sahifasida faqat o'zingizning qurilmangiz borligini tekshiring.

Bundan keyingi kundalik ishlar: [Kundalik ishlar](#kundalik-ishlar-qadamma-qadam).

## Kirish

1. Superadministrator sizni jamoaga qo'shadi va **taklif havolasini** yuboradi (u 72 soat amal qiladi va faqat bir marta ishlaydi).
2. Havolani oching, **parol** o'ylab toping: kamida 12 ta belgi, emailingizni parol qilmang. Parol menejerida saqlang.
3. Telefoningizdagi ilovani ulang ([2FA va tiklash kodlari](#2fa-va-tiklash-kodlari)). Tayyor: markazga kirasiz.

Keyingi safar: **email** va **parol** yozing, so'ng telefon ilovasidagi **6 xonali kod**ni kiriting.

- Parolni yoki kodni 5 marta xato yozsangiz, kirish 15 daqiqaga to'xtatiladi. Shoshilmang, 15 daqiqadan keyin qayta urining.
- Hisobingiz o'chirilgan bo'lsa, shu haqida yozuv chiqadi: superadministratorga murojaat qiling.
- Markaz sizni **60 daqiqa** hech narsa qilmasangiz chiqarib yuboradi. 55-daqiqada "Kirish vaqti tugayapti" oynasi chiqadi:
  davom etish uchun **Men shu yerdaman** tugmasini bosing. Har holda bir kirish 12 soatdan ortiq davom etmaydi.

## 2FA va tiklash kodlari

2 bosqichli tasdiqlash (2FA) — parolingiz o'g'irlansa ham hisobingizni himoya qiladi. Kod telefondagi ilovada har 30 soniyada yangilanadi.

**Birinchi marta o'rnatish** (taklifdan keyin yoki 2FA tiklanganda):

1. Telefonga **Google Authenticator** (yoki Microsoft Authenticator, 2FAS) o'rnating.
2. Ilovada "QR kod skanerlash"ni tanlang va ekrandagi rasmni skanerlang. Skaner ishlamasa, rasm tagidagi **kalit**ni
   "Nusxa olish" bilan ko'chirib, ilovaga qo'lda kiriting.
3. Ilovada chiqqan 6 xonali kodni yozing va **Yoqish**ni bosing.
4. Ekranda **10 ta tiklash kodi** chiqadi. **Ular faqat shu yerda, bir marta ko'rsatiladi.** "Nusxa olish" yoki
   "Yuklab olish (.txt)" tugmasi bilan xavfsiz joyga saqlang, so'ng **"Saqlab qo'ydim"** belgisini qo'ying: usiz davom etib bo'lmaydi.

**Telefoningiz yo'q bo'lsa:** kod so'ralganda "Tiklash kodidan foydalanish"ni bosing va saqlab qo'ygan kodlardan birini yozing.
Har bir tiklash kodi **bir marta** ishlaydi. Kodlar kam qolsa, "Sessiyalarim" sahifasida yangilarini yarating (eskilari ishlamay qoladi).

**Telefon yo'qolgan va tiklash kodlari ham yo'q bo'lsa:** superadministrator "Jamoa" sahifasida sizning 2FA'ngizni tiklaydi
([Jamoa](#jamoa)); keyingi kirishda 2FA'ni qaytadan o'rnatasiz. Superadministratorning o'zi uchun: [OPERATIONS.md](../OPERATIONS.md).

**Muhim amallar oldidan qayta tasdiqlash.** Pulga, jamoaga, rollarga, sozlamalarga yoki mijoz hisobiga tegadigan amal oldidan markaz yana
**6 xonali kod** so'raydi ("Amalni tasdiqlang" oynasi). Kodni kiriting: tasdiq 10 daqiqa amal qiladi, shu vaqt ichida qayta so'ralmaydi.
"Bekor qilish"ni bossangiz, amal bajarilmaydi. Qaysi amal kod so'rashi: [jadval](#qayta-tasdiq-kod-va-sabab-qachon-soraladi). Kod bir marta ishlaydi: hozirgina ishlatilgan kodni qayta yozsangiz, markaz keyingisini kutishni so'raydi.

## Menyu va qidiruv

Chapdagi menyuda bo'limlar shu tartibda: **Bugun, Ko'rsatkichlar, Buyurtmalar, Yetkazish, Restoranlar, POS va obunalar, Moliya, Mijozlar va yordam,
Marketing, Monitoring, Integratsiyalar**, so'ng **Tizim** guruhi (**Tizim sozlamalari**, Jamoa, Rollar, Harakatlar jurnali, Sessiyalarim).
Sizga ruxsat berilmagan bo'limlar menyuda ko'rinmaydi: bu normal, ruxsatni rolingiz belgilaydi ([Rollar](#rollar)). "Sessiyalarim"
hammada bor. Kirgandan keyin sizni rolingiz ruxsat bergan birinchi bo'lim kutib oladi (odatda **Bugun**).

Telefonda menyu yuqoridagi tugma ("Menyuni ochish") ortida turadi. Hamma sahifa 360 px kenglikdagi telefonda ham ishlaydi; jadvallar
o'z ichida yon tomonga suriladi.

**Qidirish.** Klaviaturada **Ctrl+K** (Mac'da **Cmd+K**) yoki yuqoridagi "Qidirish" tugmasi. Kamida 2 ta belgi yozing:
restoran (nomi, STIR, telefon), buyurtma (kodi), mijoz yoki xodim, jamoa a'zosi topiladi. Natijalar turi bo'yicha guruhlangan; yuqoriga/pastga
strelkalar bilan yuring, **Enter** bilan oching, **Esc** bilan yoping. Telefon raqamlari qisman yashiriladi
(`+998 90 *** ** 67`); to'liq ko'rish huquqi alohida beriladi va har bir ochilish jurnalga yoziladi ([Telefon raqamlarini kim ko'radi](#telefon-raqamlarini-kim-koradi)).

**Har sahifada umumiy narsalar:** yuqorida sahifa nomi, "Yangilash" tugmasi (ko'p sahifa o'zi ham yangilanadi), ro'yxatlarda filtrlar va
"Tozalash", yuklanmasa — "Qayta urinish". Holatlar rang bilan birga **so'z bilan** yoziladi.

## Bugun (bosh sahifa)

**Bugun** — markazga kirganda birinchi ochiladigan sahifa (Operator, Superadmin va "Faqat ko'rish" uchun). Sahifa har
**30 soniyada** o'zi yangilanadi; tepadagi "Yangilandi: 14:30" yozuvi oxirgi yangilanish vaqti, yonidagi tugma — darhol
yangilash. Hamma vaqtlar **Toshkent vaqti** bo'yicha, kun 00:00 da boshlanadi.

**To'rtta raqam:**

- **GMV (marketpleys)** — bugun RIZQIM boti, Mini App va ilova orqali kelgan buyurtmalar summasi (mijoz to'laydigan summa:
  taom, yetkazish va xizmat haqi, chegirmadan keyin). Bekor qilingan, rad etilgan va puli qaytarilgan buyurtmalar
  kirmaydi. Kassada (zalda, olib ketishda) sotilgani GMV ga kirmaydi — u "Qayerdan kelgani bo'yicha"da alohida ko'rinadi.
- **Buyurtmalar** — shu buyurtmalar soni; ostida bugun nechtasi bekor qilingani.
- **Komissiya** — shu buyurtmalardan RIZQIM oladigan komissiya (buyurtma yetkazilganda restoran hisobidan yechiladi).
  Faqat taomdan olinadi, yetkazish haqidan emas: shuning uchun GMV ning 10% idan kamroq chiqishi mumkin.
- **Obuna daromadi** — bugun to'langan POS obuna hisob-fakturalari.

Har bir raqam ostida ikki solishtirma bor: **kechagi shu vaqtga** va **o'tgan haftaning shu kuniga** (xuddi shu soat va
daqiqagacha). Masalan "25% ko'p (9 960 000 so'm)" — kecha shu vaqtgacha 9 960 000 so'm edi, bugun 25% ko'p. Strelka va rang
faqat yordam beradi, asosiysi — so'z. "Kecha jami" — kechagi butun kun.

**Diqqat talab qiladi** — hozir kimdir qarashi kerak bo'lgan narsalar, eng shoshilinchi tepada ("Shoshilinch", "Diqqat",
"Ma'lumot"). Har bir qatorni bossangiz, o'sha narsaning kartasi ochiladi. Siz faqat rolingiz ko'radigan narsalarni
ko'rasiz (masalan Operator pul yechish so'rovlarini ko'rmaydi). Bu yerda nimalar chiqadi:

| Qator | Nima qilish kerak |
|---|---|
| Yiqilgan fiskal cheklar | Sotuv bo'lgan, lekin soliq cheki chiqmagan. Restoran bilan bog'laning, xatoni (MXIK, soliq sozlamalari) tuzating |
| Davr akti chiqmadi (`statement_unbalanced`, Kritik) | Restoranning hamyon yoki qarz yozuvlari o'zini isbotlamadi — akt (restoran egasiga ham) ko'rsatilmaydi. Har restoranga bitta ogohlantirish; restoran kartasi → **Davr akti**da buzilgan tekshiruvlar jadvali. Texnik jamoaga `finance:statement-check --store=<ID>` (`docs/OPERATIONS.md`, 35-bo'lim); yozuvlar o'zini isbotlamaguncha ogohlantirish ochiq turadi |
| Hisob-kitob xatolari | Yetkazilgan buyurtmaning puli yoki komissiyasi hisobga yozilmadi. Tizim o'zi qayta urinadi; "Avtomatik urinishlar tugadi" bo'lsa — texnik jamoaga xabar bering |
| Ish vaqtida aloqasi yo'q kassalar | Filial ochiq, lekin kassa yoki oshxona ekrani 10 daqiqadan beri aloqada emas. Restoranga qo'ng'iroq qiling: internet, quvvat |
| Muddati o'tgan hisob-fakturalar | POS obunasi to'lanmagan. Moliya eslatma yuboradi |
| Mijozga qaytarilmagan pul | To'langan buyurtma bekor qilingan yoki rad etilgan, puli hali mijozga qaytmagan. Qatorda kim qaytarishi yozilgan. RIZQIM qaytaradigan bo'lsa: kabinetda qaytaring va kartada **RIZQIM pulni qaytardi** ni bosing. Restoran qaytaradigan bo'lsa: eslating, qaytargach belgilang. Puli kassada olingan bo'lsa: eslating, belgilanmaydi — kassa qaytargach qator o'zi yo'qoladi |
| Pul yechish so'rovlari | Restoran pul yechishni so'radi, Moliya tasdig'ini kutmoqda |
| Ovqat bloklangan kuryerda | Siz bloklagan RIZQIM kuryerining qo'lida ovqat bor (buni bloklangandan keyin aytgan bo'lishi ham mumkin). Unga qo'ng'iroq qiling: ovqatni yetkazsin yoki restoranga qaytarsin. Topshirilgach qator o'zi yo'qoladi |
| Kuryerlar to'lovi | Haftalik ro'yxat tuzilgan, boshqa xodim tasdiqlashi kerak ([Yetkazish](#yetkazish)) |
| To'lanmay qolgan to'ldirishlar | Restoran Click/Payme orqali balansni to'ldirishni boshlagan, lekin to'lov kelmagan. Kabinetni tekshiring |
| Qabul qilinmagan, kechikkan, kuryersiz buyurtmalar; tizim ogohlantirishlari | Buyurtmalar va Monitoring bo'limlari (ularning qo'llanmasiga qarang) |

Hech narsa bo'lmasa — **"Hammasi joyida"**.

**Qayerdan kelgani bo'yicha** — bugungi buyurtmalar bo'lib ko'rsatiladi: Telegram, mobil ilova, kassa (GMV ga kirmaydi).
**Viloyatlar bo'yicha** — bugungi buyurtmalar va har viloyatdagi faol restoranlar soni (filiali shu viloyatda bo'lgan
ishlayotgan restoranlar). Viloyati ko'rsatilmagan filiallar "Viloyat ko'rsatilmagan" qatorida.

| Ko'ringan | Sabab va nima qilish kerak |
|---|---|
| "Bugungi raqamlar yuklanmadi" | Internet yoki server. "Qayta urinish"ni bosing; "Diqqat talab qiladi" ro'yxati baribir ko'rinadi |
| "Yig'ma jadvallar ... da yangilangan" | Raqamlarni tez beradigan fon vazifasi kechikmoqda. Raqamlar to'g'ri, faqat sahifa sekinroq. Davom etsa — Monitoring |
| Kassa yopiq bo'lsa ham "Aloqa yo'q" deb chiqdi | Filialning ish vaqti kiritilmagan (unda kechayu kunduz ochiq hisoblanadi). Restoran filial ish vaqtini to'g'rilasin |

## Ko'rsatkichlar

Menyuda **Ko'rsatkichlar** ("Bugun"dan keyin). Moliya yoki restoranlarni ko'rish ruxsati bor har bir xodim ochadi. Faqat o'qish:
bu yerda hech narsa o'zgartirilmaydi. Tepada **Davr** (6, 12 yoki 24 oy) va **Yangilash** tugmasi: raqamlar 5 daqiqaga saqlanadi,
tugma yangisini so'raydi (daqiqasiga bir marta; undan tez bosilsa, saqlangan raqamlar ko'rsatiladi). Oylar Toshkent vaqti bilan.

### Kartalar

- **MRR** — hozir pul to'layotgan restoranlarning oylik obuna daromadi yig'indisi (yillik obuna 12 ga bo'linadi, tarifdan ortiq
  kassa va oshxona ekranlari qo'shiladi). **Sinov davridagi restoranlar kirmaydi.** Pastida: oy boshiga nisbatan o'zgarish.
- **ARR** — MRR × 12. **Pullik restoranlar** (sinovdagilar soni pastida). **ARPA** — bitta pullik restorandan o'rtacha.
- **Faol restoranlar** — holati "Faol" bo'lganlar (o'tgan oylar uchun restoran holatlari tarixidan; har bir holat o'zgarishi — qo'lda ham, qarz sababli avtomatik ham — kartaning «Holat tarixi»ga yoziladi, avtomatiklari «system» izohi bilan). **Ketish** — oxirgi **tugagan** oy uchun (qaysi oy ekani yozilgan).
- **GMV** va **Komissiya** — shu oyning, Telegram va mobil buyurtmalardan. Agar oyning ayrim kunlari hisoblanmagan bo'lsa,
  kartada "raqamlar to'liq emas" deyiladi.

### Grafiklar

Har bir grafikda **Grafik / Jadval** tugmasi bor: jadval aynan o'sha raqamlarni to'liq beradi. Ustunning ustiga olib boring
yoki unga Tab bilan o'ting — pastda o'qib beriladi. Och rangli ustun — tugamagan oy.

- **MRR oylar bo'yicha** — har oy oxiridagi MRR.
- **MRR harakati** — chiziqdan yuqorida **yangi** (to'lay boshlagan) va **o'sish** (tarif yoki qurilma ko'paygan), pastda
  **kamayish** va **ketgan**. Jadvalda: boshida + yangi + o'sish − kamayish − ketgan = oxirida.
- **Ketish (churn)** — oy boshida faol restoranlardan nechtasi ketdi: faolligini yo'qotgan (to'xtatilgan, yopilgan) yoki obunasi
  tugagan. Jadvalda har ikki sabab alohida va daromaddan foiz ham bor.
- **Faol restoranlar** — oy oxiridagi soni. **GMV** va **Komissiya** — oylar bo'yicha; hisoblanmagan kunlari bor oylar och rangda
  va grafik tagida yozib qo'yiladi. Eski oylar uchun texnik xodim `php artisan admin:stats-backfill` ishga tushiradi.

### Arizadan faol restorangacha

Oxirgi N oyda tushgan arizalar: har bosqichga (ariza, tekshiruv, menyu, qurilmalar, o'qitish, sinov, faol) nechtasi yetgani, ulushi va
arizalar o'sha bosqichda **o'rtacha (median) necha kun** turgani. Tepada **konversiya** (faol bo'lganlar ulushi) va "ariza → faol"
medianasi. "Ariza va restoranlar" havolasi ulash jarayoniga olib boradi. Median bosqichdan chiqqan arizalar bo'yicha hisoblanadi:
"hali chiqqan yo'q" — hozircha hech kim o'tmagan.

### Mijozlar, Kogorta va Voronka

**Ko'rsatkichlar** sahifasida tepada bo'limlar bor: **Umumiy** (yuqorida tasvirlangan), **Mijozlar**, **Kogorta** va **Voronka**. Uchalasi
ham faqat o'qish uchun; moliya yoki restoranlarni ko'rish ruxsati kerak. Bu yerda **hech bir mijozning ismi yoki telefoni yo'q**:
faqat sonlar va yig'indilar.

**Muhim:** bu statistika maxfiylik siyosatining yangi tahriri kuchga kirguncha o'chiq. O'chiq paytda uch bo'limda ham
«Statistika hali yig'ilmayapti» yozuvi chiqadi. Bu xato emas, raqamlar shunchaki hali yig'ilmayapti. «—» belgisi — «hali
hisoblanmagan yoki hisoblash uchun asos yo'q» degani; u nol emas. Statistika yoqilgan, lekin tungi hisob hali o'tmagan bo'lsa,
«Mijozlar» va «Kogorta» bo'limlarida nollar o'rniga «Hali hisoblanmagan» yozuvi turadi: ertasi kuni qarang.

- **Mijozlar.** RIZQIM mijozlari oylar bo'yicha. **Yangi** — birinchi yetkazilgan buyurtmasi shu oyda; **qaytgan** — shu oyda buyurtma
  berdi, birinchisi oldin bo'lgan. Tepada davr tanlovi (6, 12 yoki 24 oy) va kartalar: jami mijoz, takroriy mijoz (ikki va undan ko'p buyurtma), GMV, komissiya va
  **LTV** (bitta o'rtacha mijoz bugungacha keltirgan summa). Pastda: faol mijozlar grafigi, qaytganlar ulushi (**30 kunda
  qaytdi** — oyning yangi mijozlaridan birinchi buyurtmadan keyin 30 kun ichida yana buyurtma berganlar; oy tugab 30 kun
  o'tmaguncha «—»), buyurtmalar soni bo'yicha mijozlar, bitta mijoz nechta restorandan buyurgani, mijoz qayerdan kelgani
  (tabiiy, do'st taklifi, kampaniya, restoran havolasi) va birinchi buyurtma qayerdan kelgani. Har grafikda **Grafik / Jadval** tugmasi bor.
  Raqamlar har tunda hisoblanadi.
- **Kogorta.** Davr tanlovi (6, 12 yoki 24 oy) ham shu yerda. Mijozlar birinchi yetkazilgan buyurtmasi oyi bo'yicha guruhlanadi. Qator — kogorta (oy), ustun — necha oydan keyin
  (0-oy — birinchi buyurtma oyi). **Ko'rsatkich** tanlovi: *Qaytish* (kogortaning shu oyda yana buyurtma bergan ulushi) yoki
  *LTV* (bitta mijozga GMV yoki komissiya, o'sib boradi). Katak qanchalik to'q rangda bo'lsa, qiymat shunchalik katta. Hali
  boshlanmagan oy — «—». **Segment**: hamma mijoz, tabiiy, do'st taklifi, restoran havolasi yoki **kampaniya**: kampaniyani
  ro'yxatdan tanlaysiz (ro'yxatni ko'rish ruxsatingiz bo'lmasa, kampaniya raqamini yozasiz). **Excel yuklab olish** tugmasi
  jadvalni shu filtrlar bilan fayl qiladi; u faqat eksport ruxsati borlarga ko'rinadi va jurnalga yoziladi.
- **Voronka.** Mini App sessiyalari: ilovani ochdi → restoranni ochdi → savatga qo'shdi → buyurtmani boshladi → buyurtma berdi →
  tasdiqlandi → yetkazildi. Har bosqichda sessiyalar soni va ikki foiz: **oldingi bosqichdan** va **birinchisidan**. Davrni
  (ko'pi bilan 93 kun), platformani va kampaniyani tanlash mumkin («Kampaniyasiz» — hech qaysi kampaniyadan kelmaganlar). Sessiya
  hodisalari qabul qilingan kunda sanaladi, yarim tundan o'tgan sessiya ikki kunda ham bo'ladi. Pastda kunlik grafik va
  platformalar jadvali. «N ta buyurtma sessiyasiz» qatori — Mini App va mobil ilova buyurtmalari, hodisasi kelmagan
  (masalan, hodisa yuborilmagan yoki bloklangan): ular voronkadagi bosqichlarga kirmaydi. «Kunlik mijozlar yig'indisi»da bir
  mijoz bir necha kunda qayta sanaladi, shuning uchun u davrning alohida mijozlari soni emas.

| Ko'ringan holat | Sabab va nima qilish |
|---|---|
| «Statistika hali yig'ilmayapti» | Statistika hali yoqilmagan. Kutish kerak, tuzatadigan narsa yo'q |
| «Hali hisoblanmagan» / «—» | Tungi hisob hali o'tmagan yoki hisoblash uchun asos yo'q. Ertasi kuni qarang |
| «Davr ko'pi bilan 93 kun» | Voronkada sanalarni yaqinlashtiring |
| Excel tugmasi yo'q | Sizda eksport ruxsati yo'q: jamoa rahbariga ayting |

## Buyurtmalar

**Buyurtmalar** — hamma restoranlarning RIZQIM boti, Mini App va ilova orqali kelgan buyurtmalari (kassada sotilgani
bu yerda yo'q). Ro'yxat **jonli**: "Jonli: yangi buyurtmalar darhol chiqadi" yozuvi bo'lsa, yangi buyurtma va har bir
o'zgarish darhol ko'rinadi; "Har 15 soniyada yangilanadi" bo'lsa, jonli ulanish yo'q, sahifa o'zi tez-tez yangilanadi.
Ikkalasida ham ishlayverasiz.

**Kechikish (SLA)** har bir buyurtmada so'z bilan yoziladi:

- "Qabul qilish: 2 daqiqa qoldi" — vaqtida;
- "Tayyorlash: 4 daqiqa qoldi, kechikish xavfi" — chegaraning 80% o'tdi (sariq);
- "Qabul qilish: 12 daqiqa kechikdi" — chegaradan o'tdi (qizil).

Restoran yopiq payt to'langan buyurtmada qabul qilish vaqti restoran ochilgandan sanaladi.
Keyinroq olib ketiladigan buyurtmada tayyorlash vaqti qabul qilingandan emas, oshxona boshlashi kerak bo'lgan vaqtdan sanaladi.

Uch chegara bor: **qabul qilish** (buyurtma kelgandan restoran qabul qilguncha, standart 5 daqiqa; onlayn to'lovda —
to'langandan keyin), **tayyorlash** (qabul qilingandan tayyor bo'lguncha, 30 daqiqa), **yetkazish** (kuryer yo'lga
chiqqandan topshirguncha, 45 daqiqa). Chegaralar sahifa tepasida yozilgan. Ularni faqat "Tizim sozlamalari" ruxsati bor
xodim (superadmin) **SLA chegaralari** tugmasi bilan o'zgartiradi — sabab yoziladi va 6 xonali kod so'raladi.

**Filtrlar:** yuqoridagi tugmalar — holat guruhi (Faol, Yangi, Oshxonada, Yo'lda, Yakunlangan, Bekor qilingan, qavs
ichida soni) va kechikish (Hammasi, Kechikkan, Kechikish xavfi). Qidiruv — buyurtma kodi (`#AB12CD`), uuid boshi yoki
mijoz telefonining oxirgi raqamlari. "Qo'shimcha filtrlar"da restoran va viloyat (ID), sanalar. Sana tanlanmasa,
"Yakunlangan" va "Bekor qilingan" soni faqat bugungi.

**Buyurtma kartasi** (qatorni bosing): holatlar tarixi (kim qilgani: restoran xodimi, "RIZQIM jamoasi" yoki "Tizim"),
SLA vaqt chizig'i (har bosqich necha daqiqa davom etgani va kechikdimi), taomlar va summalar, to'lov va qaytarishlar,
mijoz, kuryer, restoran (telefonlar yarim yashirin — to'liq raqamni faqat ruxsati bor xodim ko'radi va bu jurnalga
yoziladi), fiskal chek, jurnal.

**Aralashish** (Operator, Superadmin). Har bir amalda **sabab** yoziladi va 6 xonali kod so'raladi (10 daqiqada bir marta):

- **Bekor qilish** — sababni tanlang (masalan "Restoran yopiq"), mijoz uchun izoh yozish mumkin. Keshbek bilan to'langan
  bo'lsa, pul mijoz balansiga o'zi qaytadi. Click, Payme yoki naqd bo'lsa, kartada "Pul qo'lda qaytarilishi kerak"
  chiqadi — keyin **Pulni qaytarishni so'rash**. Restoran chatiga "RIZQIM jamoasi bekor qildi" xabari boradi.
- **Holatni tuzatish** — faqat keyingi ruxsat etilgan holat (masalan oshxona "Tayyor"ni bosishni unutgan bo'lsa).
  Holatni orqaga qaytarib yoki bosqichdan sakrab bo'lmaydi.
- **Restoranga yozish** — xabar restoranning buyurtmalar chatiga va menejerlarga Telegram'da boradi.
  **Mijozga yozish** — RIZQIM boti orqali.

**Pulni qaytarish — ikki kishi bilan.** Operator yoki Yordam xodimi yakunlangan buyurtmada **Pulni qaytarishni
so'rash**ni bosadi: nima uchun (yetkazish haqi bo'lgan buyurtmada: hammasi, faqat taom yoki faqat yetkazish haqi), summa
(qaytarish mumkin bo'lgandan ko'p emas) va sabab. Faqat yetkazish haqi qaytsa, RIZQIM komissiyasi o'zgarmaydi. So'rov "Tasdiq kutilmoqda" bo'lib turadi —
uni **boshqa** xodim (Moliya yoki Superadmin) tasdiqlaydi yoki rad etadi; o'zingiz yaratgan so'rovni tasdiqlay olmaysiz.
Tasdiq kutayotgan so'rovlar Moliya xodimiga Buyurtmalar sahifasining tepasida ko'rinadi.

Tasdiqlanganda: yetkazilgan buyurtma to'liq qaytarilsa, holati "Qaytarildi" bo'ladi, restoran komissiyasi va unga
o'tkazilgan pul qaytariladi, keshbek mijozga o'zi qaytadi. Qolgan pulni kim qaytarishini karta va tasdiq xabari aytadi:

- **RIZQIM hisobiga tushgan Click yoki Payme** — tasdiqlagan xodim to'lov tizimi kabinetida qaytaradi (Markaz to'lov tizimiga
  o'zi murojaat qilmaydi) va buyurtma kartasida **RIZQIM pulni qaytardi** ni bosadi. Belgilanmaguncha pul qarz bo'lib turadi va
  mijozning hisobi o'chirilmaydi.
- **Restoranning o'z hisobiga tushgan pul** — restoran o'z kabinetidan qaytaradi.
- **Naqd to'langan buyurtma** — pul restoran kassasida, uni restoran naqd qaytaradi. Siz naqd bermaysiz.

Restoran va mijozga summasi bilan xabar o'zi boradi, mijozga u "Buyurtmalarim"da ham ko'rinadi; muddat aytilmaydi. Restoran naqdni kassadan bersa yoki panelda belgilasa, kartada "Kassadan berildi" yoki
"Restoran belgiladi" ko'rinadi. Belgilamagan bo'lsa, qaytarganini tekshirib, **Restoran pulni qaytardi** ni o'zingiz bosing.

**Pul ancha avval qaytarilgan, lekin belgilanmagan.** Buyurtmalar sahifasining tepasidagi **Qaytarilgani belgilanmagan pul**
ro'yxatini oching, puli haqiqatan qaytganini tekshirgan buyurtmalarni tanlang (bir martada 100 tagacha) va **Avval qaytarilgan
deb belgilash** ni bosing, sababini yozing. Bu yo'l bilan belgilanganda mijozga xabar **bormaydi**. Bugun qaytargan pulingizni esa
doim buyurtma kartasida belgilang: mijoz xabar oladi.

**Restoran sifati (30 kun)** — sahifa pastidagi tugma: har bir restoran uchun buyurtmalar soni, qabul qilish ulushi,
o'rtacha qabul qilish va tayyorlash vaqti, bekor qilish ulushi va reyting. Eng zaifi birinchi.

| Ko'ringan | Sabab va nima qilish kerak |
|---|---|
| "Pulni qaytarishni faqat yakunlangan buyurtma uchun so'rash mumkin" | Avval buyurtmani bekor qiling yoki yetkazilishini kuting |
| "Bu buyurtma bo'yicha qaytarish so'rovi allaqachon tasdiq kutmoqda" | Birinchisi ko'rib chiqilguncha yangisini yaratib bo'lmaydi |
| "Bu buyurtmaning puli kassada olingan: uni restoran kassadan qaytaradi" | So'rov ham, belgi ham kerak emas. Xabardagi summa va buyurtma raqamini restoranga ayting: kassada buyurtmani topib, **Pulni qaytarish** ni bosadi |
| "O'zingiz yaratgan so'rovni tasdiqlay ... olmaysiz" | Boshqa xodimdan (Moliya) tasdiqlashni so'rang |
| "Mijozning Telegram akkaunti yo'q" | Mijozga bot orqali yozib bo'lmaydi; restoranga yozing |
| "Buyurtmani «...» holatidan «...» holatiga o'tkazib bo'lmaydi" | Buyurtma shu orada o'zgargan: sahifani yangilang |

## Yetkazish

**Yetkazish** — RIZQIM'ning o'z kuryerlari. Bo'lim faqat RIZQIM kuryerlari yoqilgan paytda ko'rinadi. Ko'rish — "Yetkazishni ko'rish" ruxsati
(Operator, Moliya, "Faqat ko'rish"); kuryer, hudud va narxni o'zgartirish — faqat Superadmin. Kuryerlar qancha topgani va **To'lovlar** —
"Moliyani ko'rish" yoki "Pul yechishni tasdiqlash" ruxsati (Operatorga ko'rinmaydi); ro'yxat tuzish va tasdiqlash — faqat "Pul yechishni tasdiqlash".

**Bugun.** Kim smenada, kim yo'lda, bugun nechta buyurtma RIZQIM kuryeriga, nechtasi restoranning o'ziga tushgan va nega.

**Kuryerlar.** Shartnoma qog'ozda. Keyin:

1. **Kuryer qo'shish**: ism va telefon. Kuryer shu raqam bilan kuryer ilovasiga kiradi.
2. Kartasida hududini tanlang va **Ishga ruxsat berish** ni bosing. Shu paytgacha u buyurtma olmaydi.
3. **Bloklash** (sabab bilan): kuryer hamma telefonlardan chiqariladi. Qo'lida ovqat bo'lsa, avval shuni yetkazadi, keyin chiqariladi.

Ism yoki telefon xato yozilgan bo'lsa, kartadagi qalam tugmasi bilan to'g'rilang. Telefon o'zgarsa, kuryer hamma telefonlardan chiqariladi va
yangi raqam bilan kiradi; eski raqam bo'shaydi. Ketgan kuryerning raqamini boshqa odamga berish uchun avval eski kartadagi telefonni o'zgartiring.

Kartada tanlangan kunlar uchun haqi, yetkazishlari va to'lanmagan puli ham bor.

**Hudud va tarif.** **Hudud qo'shish** → nomi → xaritada chegarasini nuqtama-nuqta bosing → **Chizib bo'ldim** → **Saqlash**. So'ng narxlarni
yozing: asosiy narx va unga kiradigan km, keyingi har km, eng ko'p narx, tig'iz soat ustamasi, kuryer ulushi (85%). Pastdagi misol 3,5 km uchun
mijoz qancha to'lashini va kuryer qancha olishini ko'rsatadi. Narxi yo'q hududni ochib bo'lmaydi. Hudud boshqasi bilan
ustma-ust tushsa, saqlagandan keyin shu aytiladi: ikkalasiga tushgan joyda avval qo'shilgan hududning narxi ishlaydi. Yangi narx keyingi buyurtmadan amal qiladi.

**To'lovlar.** Haftada bir, dushanba kuni, o'tgan hafta uchun:

1. **Ro'yxat tuzish**: har kuryerga hali to'lanmagan haqi yoziladi. Kech yozilgan haq keyingi ro'yxatga tushadi.
2. **Boshqa xodim** tekshirib **Tasdiqlash** ni bosadi. Tuzgan odam tasdiqlay olmaydi, superadmin ham. Xato bo'lsa **Rad etish**: haqlar
   bo'shaydi, ro'yxat qayta tuziladi.
3. Pulni bankda **o'zingiz o'tkazing**, keyin har kuryerga **To'landi**: kartaga yoki hisob raqamiga, o'tkazma raqami. Bu belgi o'zgarmaydi.

| Ko'ringan | Sabab va nima qilish kerak |
|---|---|
| Bo'limda faqat "To'lovlar" bor | RIZQIM kuryerlari o'chirilgan, lekin to'lanmagan haq qolishi mumkin: uni to'lang |
| "Bu hafta uchun ro'yxat tuzilgan" | Ro'yxatni pastdan oching. Xato bo'lsa rad eting va qayta tuzing |
| "Bu odam Mijozlar bo'limida bloklangan" | Kuryerning hisobi [Mijozlar](#mijozlar-va-yordam) bo'limida bloklangan: blokdan ham o'sha yerda chiqariladi |
| Kuryer ro'yxatda yo'q | O'tgan haftada haqi yo'q yoki summasi 0 dan kam: keyingi ro'yxatga o'tadi |

## Restoranlar

**Restoranlar** — RIZQIM'ning B2B mijozlari: ularning holati, tarifi, qarzi, arizadan faol restorangacha yo'li va aloqa tarixi.
Ko'rish uchun "Restoranlarni ko'rish" ruxsati yetadi (Operator, Yordam, Moliya, Savdo); o'zgartirish "Restoranlarni boshqarish"
ruxsatini talab qiladi (Savdo va Superadmin). **Restoran egasi nomidan kirib bo'lmaydi**: restoran sozlamalarini (menyu, filial, xodim)
restoran egasi o'zi hamkor panelida qiladi. To'rt yorliq: **Ro'yxat**, **Ulash jarayoni**, **Vazifalar**, **E'lonlar**.

### Ro'yxat va restoran kartasi

Ro'yxatda har restoranning nomi, **sog'liq bahosi**, tarifi, qarzi va filiallari soni. Filtrlar: holat, viloyat, qarz (qarzi bor /
limitdan oshgan), tarif, sog'liq (Yaxshi, E'tibor kerak, Ketish xavfi) va tartib ("Xavfdagilar birinchi" ketish xavfi bor
restoranlarni tepaga chiqaradi). Qidiruvda nom, STIR yoki **to'liq** telefon yoziladi (yarim yashirin raqam bilan topilmaydi).
Qatorni bosing — **restoran kartasi** ochiladi (umumiy qidiruv — `Ctrl+K` — ham shu yerga olib keladi).

Kartada yorliqlar:

- **Umumiy** — profil (telefon, STIR, yuridik nom, manzil, reyting), aloqa shaxslari, Telegram holati (buyurtma chati va restoran egasi botga ulanganmi),
  tarif va obuna holati, komissiya stavkalari (buyurtma qayerdan kelganiga qarab), **sog'liq bahosi** va uning sabablari (nega "E'tibor kerak").
  Shu yorliqda **Kunlik hisobot** bloki (faqat ko'rish): yoqilganmi, keyingi yuborish vaqti va oxirgi hisobot qanday tugagani (yuborildi, navbatda, yuborilmadi, yuborilgani noma'lum). Xato matni yoki qabul qiluvchilar ko'rsatilmaydi; sozlamani restoran egasi o'zgartiradi.
- **Filiallar** — filiallar, ish vaqti, yoqilgan/o'chirilgani.
- **Qurilmalar va fiskal** — kassalar va oshxona ekranlari (aloqa bor/yo'q, versiya) hamda fiskal holat: yoqilganmi, 7 kunda yiqilgan cheklar,
  MXIK'siz taomlar soni.
- **Moliya** — hamyon, qarz (obuna va komissiya qarzi alohida), kredit limiti, hisob-fakturalar, pul yechish so'rovlari, oxirgi yozuvlar.
- **Buyurtmalar** — oxirgi 30 kunlik sifat (qabul qilish ulushi, o'rtacha vaqtlar, bekor qilish) va oxirgi buyurtmalar.
- **Shikoyatlar**, **Tarix** (holat o'zgarishlari va jurnal), **CRM** (izohlar, vazifalar, keyingi aloqa sanasi).
- **Davr akti** (faqat "Moliyani ko'rish" ruxsati borga) — restoranning ikki qoldig'i: hamyon (RIZQIM restoranga beradigan pul) va qarz
  (restoran RIZQIM'ga beradigan pul) davr boshida qancha edi, qaysi sabab bilan qancha o'zgardi, oxirida qancha.

#### Davr akti

Yorliqni ochgach davrni tanlang: oylik tugmalar (joriy oy bugungacha, oldingi besh oy to'liq) yoki ikki sana (ko'pi bilan 366 kun;
boshlanish sanasi bugundan keyin bo'lmasin). Ekranda restoran egasi ko'radigan bloklar: restoran holati va davr (oxirgi kun tugamagan
bo'lsa **"Yopilmagan"** belgisi), hamyon va qarz jadvallari (boshlang'ich qoldiq, har qator, yakuniy qoldiq), xulosa, sof qoldiq (hamyon −
qarz) va **"Ma'lumot uchun"** bloki (yetkazilgan buyurtmalar; qoldiqqa kirmaydi). Faqat sizga ko'rinadigan blok — **RIZQIM xarajati**: davrda
platforma shu restoran buyurtmalari uchun to'lagan do'st taklifi bonusi (summa va soni); u restoran puli emas va qoldiqlarga qo'shilmaydi.
Summalar Rizqim hisoblagandek ko'rsatiladi (ekranda hech narsa qayta hisoblanmaydi).

- **CSV / Excel yuklab olish** tugmalari faqat "Eksport" ruxsati borga ko'rinadi; fayl tanlangan davr uchun (yozuvlar varaqlarida
  "Kim bajardi" ustuni ham bor) va audit jurnaliga yoziladi. Davrda yozuv juda ko'p bo'lsa (CSV — 200 000, Excel — 100 000 dan ortiq) davrni qisqartiring.
- Akt ma'lumot uchun; rasmiy solishtirma dalolatnoma emas.
- **"Akt vaqtincha tayyor emas"** — restoranning yozuvlari o'zini isbotlamadi, shuning uchun summalar ko'rsatilmaydi (restoran egasi ham akt
  ko'rmaydi). Ekranda **Buzilgan tekshiruvlar** jadvali: qaysi tekshiruv (masalan, "Zanjir uzilgan", "Yakuniy qoldiq jonli qoldiqqa teng
  emas", "Hisobning birinchi yozuvi noldan boshlanmagan"), qaysi hisob (Hamyon yoki Qarz) va qaysi yozuv ID'sida. Bu texnik jamoa uchun:
  ID'ni va davrni ularga bering; chora — [OPERATIONS.md](../OPERATIONS.md), 35-bo'lim. Buzilgan yozuvni o'z ichiga olgan davr
  rad etilaveradi, undan keyingi davrlar ko'rsatiladi.

**Amallar** (kartaning tepasida; hammasi **sabab** va **6 xonali kod** so'raydi, "Restoranlarni boshqarish" ruxsati bilan, "Kirish raqami"dan tashqari):

| Amal | Nima qiladi |
|---|---|
| **To'xtatish** | Restoran marketpleysdan yashirinadi va Mini App buyurtmalari to'xtaydi. **Kassa ishlashda davom etadi**: to'lov olish va chek chiqarish to'xtamaydi |
| **Faollashtirish** | Restoran yana marketpleysda ko'rinadi va buyurtma qabul qiladi |
| **Kredit limiti** | Restoran RIZQIM'ga ko'pi bilan qancha komissiya qarzi bo'la oladi. Qarz limitdan oshsa, yangi Mini App buyurtmalari to'xtaydi (kassa ishlayveradi) |
| **Ko'rsatish sozlamalari** | "Premium" va "Tavsiya etilgan" belgilari (marketpleysda ko'rinishi) |
| **Telegram havola** | Restoran egasi uchun bir martalik yangi havola; eskisi ishlamay qoladi. Havola restoran egasining tasdiqlangan telefoniga **SMS bilan** boradi va ekranda ko'rinmaydi |
| **Restoran egasiga yozish** | Oddiy matn RIZQIM boti orqali restoran egasining Telegramiga boradi |
| **To'lov hisobi** | Onlayn to'lov pullari qayerga tushadi: RIZQIM hisobi (`platform_account` — pul hamyonga yig'iladi, restoran pul yechishni so'raydi) yoki restoranning o'z hisobi (`own_account` — o'z Click/Payme kalitlari bilan). Shu yerda **pul yechish zaxirasi** ham: hamyonda doim qoladigan, pul yechish qilib bo'lmaydigan summa. Pul yo'nalishini o'zgartirgani uchun restoranlarni boshqarish bilan birga **moliyani boshqarish** ruxsati ham kerak (standartda faqat Superadmin; ruxsat bo'lmasa tugma ko'rinmaydi). To'lanmagan onlayn buyurtmasi bor restoranda (bekor qilingan, rad etilgan yoki qaytarilganidan boshqa — qaysi bosqichda bo'lmasin) hisob turini almashtirib bo'lmaydi — to'lovlar yakunlanguncha kuting. Allaqachon to'langan buyurtmaning qaytarilishi u to'langan hisob orqali o'tadi, hisob turi keyin o'zgargan bo'lsa ham |
| **Kirish raqami** | Restoran egasining hamkor paneliga SMS bilan kirish raqami (masalan, eski raqamini yo'qotgan bo'lsa). Faqat "Restoran egasi sifatida kirish" (`stores.impersonate`, standartda Superadmin) ruxsati bor xodimda (u restoran egasi nomidan kirishga ruxsat bermaydi — bunday imkoniyat yo'q); eski raqam bilan ochilgan sessiyalar yopiladi |

Komissiya stavkasini o'zgartirish bu yerda emas — [POS va obunalar](#pos-va-obunalar) bo'limida. Karta tagidagi havolalar restoranning
buyurtmalariga, to'liq jurnaliga va obunasiga olib boradi.

### Ulash jarayoni (arizadan faol restorangacha)

Yangi restoran shu yerda yo'l o'tadi. Ariza saytdan, botdan keladi yoki **Ariza qo'shish** bilan qo'lda kiritiladi (telefon bo'yicha;
qo'ng'iroq bilan kelgan mijoz uchun). Bosqichlar: **Ariza → Tekshiruv → Menyu → Qurilmalar → O'qitish → Sinov → Faol**
(yoki **Rad etildi**). Har bosqichda mas'ul xodim, muddat va ro'yxat (checklist) bor. Yuqoridagi filtrlar: Ochiq, Muddati o'tgan,
Meniki, Rad etilgan.

Arizani bosing — kartasi ochiladi:

1. **O'zimga olish** yoki boshqa mas'ulni tanlang; bosqich muddatini belgilang.
2. **Ro'yxat**ni to'ldiring: ba'zi bandlar majburiy, ba'zilari restorandan o'zi aniqlanadi ("restorandan aniqlandi", masalan menyu
   kiritilgani). Majburiy bandlar bajarilmaguncha keyingi bosqichga o'tib bo'lmaydi; bosqichdan faqat oldinga yuriladi (orqaga —
   "Orqaga" tugmasi bilan).
3. Tekshiruv tugagach **Restoranni yaratish** (kod va sabab so'raydi; "Menyu" va undan keyingi bosqichlar uchun restoran yaratilgan bo'lishi shart): restoran, restoran egasi (SMS bilan kirish telefoni) va asosiy filial
   yaratiladi; viloyat, tuman, manzil, koordinata, yetkazish radiusi va **ish vaqti**ni yozing (mijozlar shu vaqt ichida buyurtma beradi; kechayu
   kunduz ishlasa, ikkala vaqtni bir xil qiling). Restoran "Faol" bosqichigacha marketpleysda ko'rinmaydi.
   Restoran egasining raqami boshqa restoran xodimida bo'lsa, oyna so'raydi: aynan shu odam bo'lsa belgilang. U SMS kod bilan kirganda qaysi
   restoranga kirishni tanlaydi. Telegram havola esa u eski restoranda xodim ekan ochilmaydi
   (oyna ham shuni aytadi): hozircha telefon raqami va SMS kod bilan kirsin, eski restoran uni xodimlardan chiqargach o'sha havolani ochadi,
   shuning uchun havolani saqlab qo'ying. Boshqa restoran **egasining** raqami qabul qilinmaydi.
   Chiqqan **Telegram havolani darhol restoran egasiga yuboring** — u faqat shu oynada ko'rinadi.
4. Menyu, qurilmalar va o'qitish tugagach bosqichlarni ketma-ket ko'chiring (har ko'chirishda izoh yozish mumkin); **Sinov** — restoran tarifning sinov davrida ishlaydi.
   **Ish vaqti** va **Tarif** bandlari restorandan aniqlanadi (hamma ishlayotgan filialda ish vaqti yozilgan, obuna ochilgan).
   Kassasiz, faqat marketpleysdan buyurtma oladigan restoranda **Kassa ulandi**, **Tarif** va **Birinchi buyurtma** shart emas; kassa ulangan bo'lsa,
   tarif va birinchi buyurtma majburiy.
5. **Faol** bosqichi ("Restoranni ishga tushirish", kod so'raydi): restoran faollashadi va marketpleysda ko'rinadi.

**Rad etish** (sabab va kod bilan) arizani yopadi; restoran yaratilgan bo'lsa, u ham "Rad etilgan" bo'ladi. **Qayta ochish** — rad etilgan
arizani qaytaradi.

### Vazifalar va CRM

Har restoran va arizada **izohlar** (qo'ng'iroq natijasi, kelishuv), **vazifalar** (muddat bilan: "5-kuni qo'ng'iroq qilish") va
**keyingi aloqa sanasi** bor. **Vazifalar** yorlig'i hammasini bir joyga yig'adi: Meniki / Hammasi; "Muddati o'tgan", "Bugun",
"Kelgusi". Vazifani bajargach "Bajarildi" bosing.

### E'lonlar

Restoran egalariga ommaviy Telegram xabar: texnik ishlar, yangiliklar. **Kimga**: barcha, faqat faol yoki tanlangan restoranlar.
**Ko'rib chiqish** nechta restoran egasiga borishini va nechtasida Telegram yo'qligini aytadi. Yuborish **sabab** va **kod** so'raydi; yuborish tugmasi faqat ko'rib chiqishdan keyin ishlaydi; kuniga
cheklangan sondagina e'lon yuboriladi (sahifada "Bugun yuborilgan: N / limit" turadi). Qabul qiluvchilar soni ko'rib chiqishdan keyin
o'zgarsa, markaz qayta tekshirishni so'raydi.

| Ko'ringan | Sabab va nima qilish kerak |
|---|---|
| "«…» bosqichining ro'yxati tugallanmagan: …" | Xabarda nomi yozilgan majburiy bandlarni belgilang (yoki restorandan aniqlanishini kuting), so'ng qayta ko'chiring |
| "«Menyu» bosqichi uchun avval restoranni yarating" | Arizada **Restoranni yaratish**ni bosing |
| "Qabul qiluvchilar soni o'zgardi" | Yangi sonni tekshirib, qayta yuboring |
| Restoran egasi botga ulanmagan | "Telegram havola" bilan yangi havola yuboring |

## Agentlar

**Agentlar** bo'limi — yangi joylarni ulaydigan RIZQIM agentlari va ular olib kelgan joylar. Bo'lim faqat funksiya serverda
yoqilganda ko'rinadi. Ko'rish uchun «Agentlarni ko'rish», o'zgartirish uchun «Agentlar va ular olib kelgan joylarni boshqarish»
ruxsati kerak (standartda ko'rish: Superadmin, Sotuv, Operator va faqat ko'ruvchi; o'zgartirish: Superadmin va Sotuv). Faqat to'lov bilan
ishlaydigan xodim (Moliya) bo'limda **To'lov** yorlig'ini ko'radi. Yoqish: texnik jamoa ([OPERATIONS.md](../OPERATIONS.md), 59).

Agent o'z telefonida, Telegramdagi alohida ilovada ishlaydi: joyni yozadi, restoran egasidan kod bilan rozilik oladi va
tekshirishga yuboradi. **Restoran siz tasdiqlamaguningizcha yaratilmaydi**, tasdiqlaganingizdan keyin ham agent ochmaguncha
mijozlarga ko'rinmaydi.

### Agent taklif qilish

1. **Agentlar → Umumiy → Agent taklif qilish**.
2. **Ism familiya**, **Telefon**, **Viloyat**, kerak bo'lsa **Tuman** (yoki «Butun hudud») ni yozing va **Taklif yuborish** ni bosing (kod so'raydi).
3. Agentga SMS bilan bir martalik havola boradi. Havola ekranda **faqat shu paytda** ko'rinadi. SMS ketmagan bo'lsa ekranda
   yoziladi: havoladan nusxa olib, agentga o'zingiz yuboring.
4. Agent havolani o'z telefonidagi Telegramda ochadi. Kirgach holati **Ishlayapti** bo'ladi. Havolani birov boshqa odamga bermasin:
   kim birinchi ochsa, shu agent bo'ladi. Kirgani haqida ofisga Telegram xabari keladi.

Havola ishlamay qolsa yoki muddati tugasa: agentni bosing → **Yangi havola yuborish** (faqat hali kirmagan agentda).

### Yangi joyni tekshirish

**Agentlar → Yangi joylar → Tekshirish** ro'yxatidan joyni bosing. Qadamma-qadam:

1. **Rasm va xaritani** qarang: joy rostdan bormi.
2. **Restoran egasi rozi** — qachon va qaysi yo'l bilan tasdiqlagani, «Restoran egasiga yuborilgan matn» ni ochib o'qish mumkin.
   «Bu telefon raqam boshqa joy uchun ham rozilik bergan» chiqsa, albatta so'rang.
3. **Agent joyda bo'lgan** — belgilangan nuqta va agent turgan joy orasidagi masofa.
4. **Menyu to'liq** — taomlar soni va narxlari; «Taomlar va narxlar» ni ochib ko'zdan kechiring.
5. **Takror emas** — «O'xshash joy bor» chiqsa, ro'yxatdagi restoran yoki ariza bilan solishtiring.
6. **Buyurtmalarni kim qabul qiladi** — restoran egasining o'zimi yoki xodimmi, uning raqami.
7. **Restoran egasiga qo'ng'iroq qiling**: shartlarni biladimi, agentga pul bermaganmi, STIR va yuridik nomi nima. To'liq raqamni
   ko'rmasangiz, ko'rish ruxsati bor xodimdan so'rang.
8. **STIR** (9 ta raqam) va **Yuridik nomi** ni yozing, **Qo'ng'iroq qildim, tasdiqlash** ni bosing (kod so'raydi, «Restoranlar»ni
   o'zgartirish ruxsati ham kerak). Restoran egasining raqami boshqa restoran xodimida bo'lsa, ekran so'raydi: aynan shu odam bo'lsa belgilang.

Tasdiqlagach restoran **yashirin** holda yaratiladi: menyu kiritiladi, to'lov faqat **naqd** (Click va Payme'ni restoran
egasi keyin Hamkor panelining Sozlamalar bo'limida o'zi yoqadi), restoran egasiga Telegram havolasi SMS bilan boradi. SMS ketmasa ekranda aytiladi: restoran sahifasidagi
**Telegram havola** bilan qayta yuboring. Keyin agent restoranga borib ishga tushiradi.

Ofis ishlayotgan paytda agent joyni o'zgartira olmaydi. Boshqa qurilmada o'zgartirilgan bo'lsa, tasdiqlash o'tmaydi: sahifani
qayta oching va qaytadan qarang.

### Qaytarish va rad etish

- Nimadir noto'g'ri bo'lsa: **Agentga qaytarish** va sababni aniq yozing. Agent o'qiydi, to'g'rilab qayta yuboradi. Joy ofisda
  turgan kunlar agentning band qilish muddatidan hisoblanmaydi.
- Bu joyni umuman ulamaslik kerak bo'lsa: **Arizasini ochish → Rad etish**. Joy agentdan olinadi.

### Agentni bloklash

Agentni bosing → **Bloklash** (sabab va kod). U ilovadan darhol chiqariladi. Qaytarish: **Blokdan chiqarish** — yangi havola
boradi, agent shu havola bilan qayta kiradi. Telefoni yo'qolsa ham shunday qiling.

Bloklangan kuni agentning shartnomasi tugaydi. Blokdan chiqargach haq yozilishi uchun yangi shartnoma kiriting.

### Joylarni ko'chirish

- Agentning hamma joylari, ochilganlari ham: agent kartasida **Joylarini ko'chirish → Qaysi agentga → O'tkazish**.
- Bloklangan agentning bitta joyi: **Yangi joylar → Agentsiz qolgan** → joy → **Boshqa agentga berish**.

Faqat ilovaga kirgan, bloklanmagan agentga berish mumkin. Ochilgan joy ko'chirilsa, shu paytdan keyin yetkazilgan buyurtmalardan foiz
yangi agentga yoziladi; ochilgan joy haqi uni ochgan agentda qoladi.

### Agentlar haqi qanday yoziladi

Haqni tizim o'zi hisoblaydi: ochilgan joy uchun bir martalik summa, buyurtmalar komissiyasidan foiz va shartlar bajarilgan oyda kafolat
farqi ([batafsil](../AGENTS.md)). **Shartnomasi yo'q kunlar uchun hech narsa yozilmaydi.** Miqdorlar **Tizim sozlamalari → Agentlar** da
kiritiladi (Superadmin). Joy haqi, foiz va kafolatning qiymati bunday haq hali hech kimga yozilmagan bo'lsa boshidan beri, yozilgan bo'lsa
keyingi oyning birinchi kunidan hisoblanadi; kutayotgan maydon ostida «…dan» deb yoziladi.

Agentning bir oyi: **Agentlar → Umumiy** → agent → **Haqi**. U yerda agent ilovada ko'rgan summalar turadi.

### Shartnoma kiritish

1. **Agentlar → Umumiy** → agent → **Shartnoma** → **Yangi shartnoma**.
2. **Turi** (fuqarolik-huquqiy yoki YaTT), **Raqami**, **Boshlanadi** va bo'lsa **Tugaydi** ni qog'ozdagidek yozing, **Saqlash** ni bosing
   (kod so'raydi). Muddatsiz bo'lsa **Tugaydi** ni bo'sh qoldiring.
3. Boshlanish kuni o'tgan bo'lsa ham haqiqiy sanani yozing: shu kundan beri yozilmagan haq tunda yoki ro'yxat tuzilganda qo'shiladi.

Xato kiritilgan bo'lsa **O'zgartirish**. Shartnoma bo'yicha to'lov bo'lgan bo'lsa, turi va raqami o'zgarmaydi; haq yozilgan kunlar
va ro'yxatga kirgan kafolat farqining kunlari shartnomadan tashqarida qolmaydi. Hali haq yozilmagan shartnomani **Shartnomani bekor qilish** mumkin. Ikki shartnomaning kunlari
ustma-ust tushmaydi.

### To'lov yorlig'i

**Agentlar → To'lov.** Yuqorida keyingi to'lov davri, to'lov kuni, jami summalar va agentlar jadvali turadi. Sariq ogohlantirishlarni avval
hal qiling:

- to'lov kunlari yoki soliq foizlari kiritilmagan;
- shartnomasi yo'q yoki yaqinda tugaydigan agentlar (yangi shartnomasi kiritilgan bo'lsa, qaysi kundan boshlanishi yoziladi);
- **Eski shartnoma bo'yicha qarzi:** agentga ortiqcha yozilgan haq o'zi ayirilmaydi. Ustiga bosing va tuzatish yozing;
- **Haqi noldan kam:** agent shu to'lovga kirmaydi, qarzi keyingi haqidan o'zi ayiriladi;
- **Haqi to'langan joylarda buyurtmalar keyin qaytarilgan:** nechta mijozdan nechtasi qolgani yoziladi. Haqni ushlab qolish kerak bo'lsa,
  ustiga bosing va tuzatish yozing.

1. Davr tugagach **Ro'yxat tuzish** ni bosing (kod so'raydi). Oldingi davrlardan qolgan summalar ham kiradi. Jami summasi noldan katta
   bo'lmagan agent ro'yxatga tushmaydi, uning yozuvlari keyingisiga o'tadi.
2. **Ro'yxatni tekshiring:** har bir agent qatorini bosing. Ochilgan joy ostida ko'rib chiqishga arziydigan belgilar yoziladi: nechta
   mijoz sanalgan, takrorlari, boshqa agent joyida ham sanalgan mijozlar, joy ochilgandan keyin hisob ochganlar, naqd to'lab o'zi olib
   ketganlar, bir uyda yoki yonma-yon yashaydigan mijozlar, RIZQIM yoki restoran odamlarining sanalmagan buyurtmalari, restoranning
   qarzi. Buyurtmalar ostida nechta turli mijoz borligi va restoranning RIZQIMga qarzi, kafolat farqida buyurtmasiz joylar soni
   ko'rinadi. Sanalgan mijozlarning buyurtmasi keyin qaytarilgan bo'lsa, nechtasi qolgani ajratib yoziladi. Shu davrda boshqa agentdan o'tgan joylar (kim ko'chirgani bilan) va boshlangan kunidan keyin kiritilgan shartnoma ham
   yoziladi. Aytadigan narsa bo'lmasa, yozilmaydi. Belgi ayblov emas: shubha bo'lsa so'rab bilib oling.
3. **Tasdiqlash** (superadmin). Ro'yxatni tuzgan odam, unga tuzatish yozgan odam va o'z haqi ro'yxatda bo'lgan odam tasdiqlay olmaydi:
   tugma o'rnida sababi yoziladi. Xato bo'lsa **Rad etish** va sababni yozing, keyin to'g'rilab yangi ro'yxat tuzing.
4. **To'lash:** pulni bankda o'zingiz o'tkazing. So'ng ro'yxatda agent qatorini oching, **To'landi** ni bosing, **Qanday o'tkazildi**
   (kartaga yoki bank hisobiga) va **O'tkazma raqami** ni yozing. Karta raqamini yozmang. Belgini keyin o'zgartirib bo'lmaydi. Agentga
   xabar boradi (summasiz).
5. **Excel yuklab olish** ro'yxat sahifasida («Eksport» ruxsati bilan): akt uchun barcha raqamlar shunda.

### Tuzatish

Hisob xato bo'lsa yoki shubhali haqni ushlab qolish kerak bo'lsa: **To'lov** yorlig'ida yoki ro'yxatda agent qatorini oching va
**Tuzatish** ni bosing. Bu tugma agentning **Haqi** oynasida va e'tirozda ham bor.
«Haqiga qo'shiladi» yoki «Haqidan ayiriladi», summa, kerak bo'lsa joy va sababni yozing (kod so'raydi). Sababni agent o'qiydi. Tuzatish
yozilgan kun kiradigan davrning ro'yxatiga tushadi. U o'chirilmaydi: faqat teskari tuzatish bilan qaytariladi.

Bu tugma uchun «Pul yechishni tasdiqlash» ruxsati kerak (standartda Superadmin va Moliya); **Haqi** oynasi va e'tirozda «Agentlarni
ko'rish» ham. Tizimda bitta superadmin bo'lsa, u tuzatish yoza olmaydi (yozsa, ro'yxatni tasdiqlaydigan odam qolmaydi): tuzatishni
boshqa xodim, masalan Moliya yozadi.

### E'tirozlar

Agent ilovadan haqidagi xatoni yozadi. Ro'yxat **To'lov** yorlig'ining pastida (to'lovni ko'rmaydigan xodimda yorliqning o'zi
**E'tirozlar** deb ataladi), ochiqlari va muddati o'tganlari ko'rinib turadi.

1. E'tirozni bosing va yozilganini o'qing. Agentning **Haqi** oynasi bilan solishtiring.
2. Summa noto'g'ri bo'lsa **Tuzatish** yozing (ruxsatingiz bo'lsa; bo'lmasa shu ruxsati bor xodimdan so'rang).
3. Javobni yozib yuboring. Javob bir marta yoziladi, agentga xabar boradi.

E'tiroz to'lovni to'xtatmaydi.

### Saytdan kelgan arizani agentga berish

**Restoranlar → Ulash jarayoni** → ariza kartasi → «Agent» qatorida **Agentga berish** → agentni tanlang. Ariza agentning «Bugun»
sahifasida ko'rinadi, u restoran egasi bilan bog'lanib ulaydi. Restoran yaratilgan yoki yopilgan arizani berib bo'lmaydi.

Agent «kassa kerak» deb belgilasa yoki restoran egasi kod ostidagi «Bu men emasman» tugmasini bossa, **Vazifalar** da vazifa paydo bo'ladi.

## POS va obunalar

**POS va obunalar** — restoranlarning tarifi va obunasi, hisob-fakturalar, kassalar va oshxona ekranlari, smenalar, fiskal cheklar va
tekshiriladigan yozuvlar. Yetti yorliq: **Obunalar**, **Tariflar**, **Hisob-fakturalar**, **Qurilmalar**, **Smenalar**, **Fiskal cheklar**,
**Tekshiriladigan yozuvlar**. Ochish uchun "Obunalar", "Moliyani ko'rish" yoki "Qurilmalarni ko'rish" ruxsatlaridan biri yetadi; yorliq
qaysi ruxsat bor bo'lsa, o'shalar uchun ko'rinadi.

### Obunalar va tariflar

Obuna holatlari: **Sinov davri** (to'lov yo'q), **Faol**, **To'lov muddati o'tgan**, **Cheklangan (qarz)**, **Tugagan**. Ro'yxat sinovi tez
tugayotganlarni ko'rsatadi ("Sinovi 3 kunda tugaydi"). Qatorni bossangiz, restoranning **obunasi** ochiladi (restoran kartasidan ham
shu yerga o'tiladi): tarif, davr, sinov va joriy davr tugashi, kutilayotgan o'zgarish, **tarif imkoniyatlari** (qaysi biri yoqilgan),
qurilmalar (tarifga kiritilgan va ortiqcha soni) hamda qarz va komissiya.

Amallar ("Obunalar, tariflar va hisob-fakturalar" ruxsati — Savdo, Moliya, Superadmin; hammasi **sabab** va **kod** so'raydi):

- **Tarif biriktirish.** Restoranda obuna yo'q bo'lsa, shu bilan obuna boshlanadi (birinchisi tarifning sinov davri bilan). Yuqori tarifga
  hoziroq (oyning qolgan qismiga proporsional) yoki oy oxirida o'tiladi; **past tarifga doim oy oxirida**.
- **Davrni o'zgartirish** — oylik ↔ yillik. Sinovda darhol; oylikdan yillikka keyingi oydan, yillikdan oylikka yillik muddat tugaganda.
- **Sinovni uzaytirish** — 1 dan 90 kungacha; shu oylar uchun hisob-faktura yozilmaydi.
- **Obunani bekor qilish** — odatda davr oxirida tugaydi; "Hoziroq tugatish" tanlansa, davom etayotgan oy hisoblanmaydi. **Kassa to'lov olish va
  chek chiqarishda davom etadi.**
- **Komissiyani o'zgartirish** — buyurtma qayerdan kelganiga qarab restoranning o'z stavkasi (RIZQIM kuryeri, o'z yetkazishi, olib ketish, zal, agregator).
  Bo'sh qoldirsangiz, odatdagi stavka ishlaydi. **Faqat yangi buyurtmalarga ta'sir qiladi**: buyurtma yaratilgandagi stavkani saqlaydi.
  Foiz taom summasidan (chegirmadan keyin) olinadi, yetkazish haqidan olinmaydi.

**Tariflar** yorlig'i — tariflar katalogi: oylik va yillik narx, tarifga kiritilgan kassa va oshxona ekrani soni, ortiqcha qurilma narxi,
sinov kunlari, imkoniyatlar. Tarifni tahrirlash faqat "Tizim sozlamalari" ruxsati bilan (Superadmin): yangi narx shu o'zgarishdan keyin
tugaydigan oylarning hisob-fakturalariga o'tadi, **yozilgan hisob-fakturalar o'zgarmaydi**. Eski tariflar faqat ko'rish uchun.

### Hisob-fakturalar

Har oy obunasi bor restoranga hisob-faktura yoziladi (sinov davrida yozilmaydi). Holat: **To'lanmagan**, **To'langan**, **Bekor qilingan**;
"Muddati o'tgan" filtri kechikkanlarni ko'rsatadi. Tepada to'lanmagan hisob-fakturalar jami turadi. Hisob-faktura kartasida qatorlar
(tarif, ortiqcha qurilmalar), to'langan va qolgan qism hamda **eslatmalar tarixi** (1, 3 va 7-kun eslatmasi, "Cheklandi") bor.
Eslatmalarni tizim o'zi yuboradi.

- **To'langan deb belgilash** ("Moliya: qo'lda tuzatish" ruxsati, kod va sabab): restoran hisob raqamiga yoki naqd to'laganda. Pulning o'zi
  balansni to'ldirish sifatida yoziladi va eng eski hisob-fakturalarni yopadi; eslatmalar to'xtaydi.
- **Bekor qilish** (shu ruxsat, kod va sabab): hisob-faktura daromadga kirmaydi, to'lanmagan qismi qarzdan ayriladi. **Summa katta bo'lsa,
  bekor qilishni boshqa xodim tasdiqlaydi** ("Bekor qilish so'ralgan" holati) — [Moliya](#moliya)dagi ikki kishilik qoidaga qarang.

### Qurilmalar, smenalar, fiskal cheklar, tekshiriladigan yozuvlar

Bular restoran kassalari bilan ishlovchi **Operator va Savdo** uchun ("Qurilmalarni ko'rish" ruxsati). O'zgartirish — "Restoranlarni boshqarish"
ruxsati bilan (Savdo, Superadmin), hammasi sabab va kod so'raydi.

- **Qurilmalar.** Kassa va oshxona ekranlari: aloqa bor/yo'q, hech ulanmagan, o'chirilgan, eski versiya. Qurilma kartasida platforma, ilova
  versiyasi (eng yangisi bilan solishtirib), oxirgi aloqa, **yuborilmagan yozuvlar** (soni, eng eskisi) va soat farqi
  (soat noto'g'ri bo'lsa ogohlantiradi). **Qurilmani o'chirish** — u va undagi barcha sessiyalar darhol to'xtaydi; restoran egasi qurilmani yangi kod
  bilan qayta ulaydi. Yo'qolgan yoki o'g'irlangan planshet uchun shuni qiling.
- **Smenalar.** Kassa smenalari: ochiq, majburan yopilgan, **kassa farqi** bor (kam yoki ortiq). Karta: kim ochdi/yopdi, boshlang'ich,
  hisobdagi va sanalgan naqd, farq, sanalgan pullar, Z-hisobot, kassaga kirim-chiqim. Faqat ko'rish.
- **Fiskal cheklar.** Soliq xizmatiga yuborilmagan ("Yiqilgan", "Kutilmoqda") cheklar va provayderlar bo'yicha xatolar soni. Chek kartasida
  sabab ("MXIK topilmadi", "STIR noto'g'ri"). Sababni (ko'pincha restoranning soliq sozlamalari) tuzatgach **Qayta yuborish**. Payme/Click
  o'zi ro'yxatdan o'tkazadigan cheklarni bu yerdan qayta yuborib bo'lmaydi.
  Chekdan chiqish yo'llari yoqilgan bo'lsa: kartada rad etilgan / javob kelmagani va avvalgi yuborishlar ko'rinadi; **Qayta
  yuborish** bugungi menyudagi ma'lumot bilan ketadi. Chek boshqa kassada chiqqan bo'lsa — restoran tasdig'i bilan **Chek
  boshqa kassada chiqarilgan** → kassa va chek raqami, vaqt, summa, sabab → **Belgilash**.
- **Tekshiriladigan yozuvlar.** Internetsiz ishlagan kassa Rizqimga yuborgan, lekin qabul qilinmagan yoki farq bilan yozilganlar. Ochsangiz kassa yuborgan ma'lumot ko'rinadi
  (telefon, karta, PIN `***` bilan almashtirilgan). Kerakli ishni qo'lda bajargach **Hal qilindi** deb belgilang (qabul qilinmagan yozuv hal
  qilinsa, kassa smenasi yopilishi mumkin bo'ladi); hech narsa kerak bo'lmasa **Yopish**.

| Ko'ringan | Sabab va nima qilish kerak |
|---|---|
| "Komissiya qarzi kredit limitidan oshgan: Mini App buyurtmalari yopiq" | Restoran qarzini to'lashi kerak ([Moliya](#moliya) → Balans va qarzlar) yoki Restoranlar kartasida limitni oshiring. **Obuna qarzi buyurtmalarni to'xtatmaydi** |
| "Sozlamalar yopiq" (obunada) | Obuna to'lanmagan: yangi sozlamalar yopilgan, kassa ishlayveradi. Hisob-fakturani to'lashi kerak |
| "Past tarifga faqat oy oxirida o'tiladi" | Bu qoida; hoziroq o'tkazib bo'lmaydi |

## Moliya

**Moliya** — restoranlarga pul o'tkazish, ularning balans va qarzlari, balans to'ldirishlar, hisob-kitob xatolari, qo'lda
tuzatishlar va RIZQIM daromadi. Ochish uchun "Moliyani ko'rish" ruxsati kerak (Moliya, Superadmin, "Faqat ko'rish"). Pul yechishni
tasdiqlash — "Pul yechishni tasdiqlash" ruxsati, tuzatish va hisob-kitobni qayta yozish — "Moliya: qo'lda tuzatish va hisobotlar"
ruxsati (Moliya va Superadmin). **Har bir pul amali sabab va 6 xonali kod so'raydi** va jurnalga yoziladi.

Tepada qisqa raqamlar: tasdiq kutayotgan pul yechish so'rovlari, ikkinchi tasdiq kutayotganlar, tuzatishlar, hisob-kitob xatolari, kredit limitidan
oshganlar, to'lanmay qolgan to'ldirishlar. Pastda **"Ikkinchi tasdiq kutilmoqda"** navbati — boshqa xodim tasdiqlashi kerak bo'lgan
so'rovlar. Oltita yorliq: **Pul yechish so'rovlari**, **To'ldirishlar**, **Hisob-kitob xatolari**, **Balans va qarzlar**, **Qo'lda tuzatish**, **Oylik hisobot**.

### Ikki kishilik qoida (four-eyes)

Katta pulni bir kishi yolg'iz o'tkaza olmaydi. **1 000 000 so'm va undan katta** pul yechish yoki qo'lda tuzatishni **ikki xodim** tasdiqlaydi
(chegara serverda sozlanadi, sahifada yozilgan turadi). Qoida:

- Birinchi tasdiqni bergan (yoki tuzatishni yaratgan) xodim ikkinchisini bera olmaydi. **Superadmin ham istisno emas.**
- Kichik bo'lib yuborib aylanib o'tib bo'lmaydi: oxirgi 24 soatda shu xodim yoki shu restoran bo'yicha bir odamning so'zi bilan qo'llangan
  tuzatishlar yangisi bilan qo'shib hisoblanadi.
- Katta hisob-fakturani bekor qilish ([POS va obunalar](#pos-va-obunalar)) ham xuddi shunday ikkinchi tasdiq kutadi.
- Pul qaytarish ([Buyurtmalar](#buyurtmalar)) ham ikki kishilik: biri so'raydi, boshqasi tasdiqlaydi.

### Pul yechish so'rovlari

Restoran egasi hamkor panelida pul yechishni so'raydi. Ro'yxatda holat: **Tasdiq kutilmoqda**, **Ikkinchi tasdiq**, **O'tkazilgan**,
**Rad etilgan**. So'rov kartasida:

- **Hisob**: hisoblangan summa, **ushlangan qarz** va **o'tkaziladigan summa**. Restoranning komissiya qarzi pul yechishdan avval ushlab
  qolinadi, shuning uchun o'tkaziladigan summa so'ralganidan kam bo'lishi mumkin. "Hozir tasdiqlansa shunday bo'ladi" ko'rinishi qarz
  o'zgarsa, o'zgaradi.
- Restoranning hozirgi hamyoni, qarzi (obuna va komissiya alohida) va kredit limiti.
- Restoran egasining izohi, karta (raqam yarim yashirin) va avvalgi tasdiqlar.

Qadamlar: [Kundalik ishlar](#pul-yechishni-tasdiqlash-va-ikki-kishilik-qoida).

### To'ldirishlar

Restoranlar Click/Payme orqali balansni to'ldirishi. Filtr: holat (Kutilmoqda, To'langan, Bekor qilingan), to'lov tizimi, "faqat
to'lanmay qolganlar". **To'lanmay qoldi** — 30 daqiqadan beri kutilmoqda: restoran egasi to'lov sahifasini yopgan yoki to'lov tizimi javobi kelmagan.
To'lov tizimi kabinetini tekshiring: pul tushgan bo'lsa, tizim javobi keladi va o'zi yopiladi; tushmagan bo'lsa, restoran egasiga qayta urinishni ayting.
Bu ro'yxat faqat ko'rish uchun.

### Hisob-kitob xatolari

Yetkazilgan har buyurtmada komissiya va restoranga o'tkazma hisobga yoziladi. Yozilmasa, shu yerda qoladi: tizim **har 10 daqiqada o'zi
qayta urinadi** (cheklangan marta). "Avtomatik urinishlar to'xtadi" bo'lsa, sababini (qatordagi xato) bartaraf etib, **Qayta urinish**ni
bosing (sabab va kod bilan). Buyurtma shu orada yetkazilgan holatdan chiqqan bo'lsa, hisob-kitob kerak emas deb yopiladi.
Takrorlansa — texnik jamoaga xabar bering.

### Balans va qarzlar

Har restoranning hamyoni, qarzi (**obuna qarzi** va **komissiya qarzi** alohida), kredit limiti va kutilayotgan pul yechish so'rovi; tepada jami
raqamlar. Filtr: Limitdan oshgan, Qarzdor, Obuna qarzi bor, Hamyonda puli bor; qidiruv — restoran nomi. **Muhim:** kredit limitiga
**faqat komissiya qarzi** kiradi. Limitdan oshsa, yangi Mini App buyurtmalari yopiladi ("Buyurtmalar yopiq"), kassa ishlayveradi;
obuna qarzi buyurtmalarni to'xtatmaydi. **Daftar** tugmasi restoranning qarz va hamyon yozuvlarini ko'rsatadi: komissiya, to'lov,
o'tkazma, pul yechish, qaytarish, tuzatish, obuna; yozuvdagi buyurtma yoki hisob-fakturaga o'tish mumkin.

### Qo'lda tuzatish

Hisobda xato bo'lsa yoki pul boshqa yo'l bilan kelganda (hisob raqamiga to'lov, naqd) restoran qarzi yoki hamyoni qo'lda o'zgartiriladi.
Turlari: **Qarzga qo'shish**, **Komissiya qarzini kamaytirish**, **To'lov qabul qilindi**, **Hamyonga qo'shish**, **Hamyondan ayirish**.
Summa, sabab va ixtiyoriy **hujjat** (PDF yoki rasm, 10 MB gacha; yopiq saqlanadi) kerak. Chegaradan kichik tuzatish darhol qo'llanadi;
katta tuzatish "Tasdiq kutilmoqda" bo'ladi va balans **tasdiqlanguncha o'zgarmaydi**. Qadamlar: [Kundalik ishlar](#qolda-tuzatish-yaratish-va-tasdiqlash).

### Oylik hisobot

Tanlangan oy (Toshkent vaqti) uchun **RIZQIM daromadi**: komissiya (shu oyda yetkazilgan va qaytarilmagan buyurtmalardan; qisman
qaytarilganlari ayirilgan), qayerdan kelgani bo'yicha komissiya, obuna hisob-fakturalari (hisoblangan, to'langan, qolgan) va restoranlar kesimi.
RIZQIM kuryerlari ishlagan oyda **RIZQIM kuryerlari** bo'limi ham bor: yetkazish haqlari, kuryerlar haqi va RIZQIMda qolgani (manfiy bo'lishi mumkin).
**Excel yuklab olish** ("Eksport" ruxsati bilan) hisobotni faylga yozadi.

| Ko'ringan | Sabab va nima qilish kerak |
|---|---|
| "Siz birinchi tasdiqni bergansiz: ikkinchi tasdiqni boshqa xodim beradi" | Ikki kishilik qoida: boshqa xodimdan (Moliya yoki Superadmin) so'rang |
| "Siz yaratgansiz: tasdiqni boshqa xodim beradi" (tuzatishda) | Xuddi shunday |
| "Summani so'mda yozing: 0 dan katta, ko'pi bilan 2 xonali kasr" | Masalan `150000` yoki `150000,50` |
| "Fayl 10 MB dan katta" | Hujjatni kichraytiring yoki rasm sifatida saqlang |
| Yechilgan summa so'ralganidan kam | Qarz ushlangan: kartada "Ushlangan qarz" yozilgan |
| "Yana yozilmadi: …" (hisob-kitobda) | Qatordagi xatoni bartaraf eting yoki texnik jamoaga ayting |

### Keshbek: kunlik balanslar va restoranlarga to'langan

Oylik hisobotdagi **Keshbek** bo'limida (Moliya → Oylik hisobot, "Moliyani ko'rish" ruxsati bilan) uchta narsa bor:

- **Restoranlarga to'langan (keshbek buyurtmalari)** va **Shundan qaytarib olingan** — ikki qator, faqat ma'lumot uchun.
  **To'langan summa yalpi**: undan komissiya ham, keyingi qaytarishlar ham ayirilmagan; bu restoran kartasiga o'tkazilgan pul
  emas (hamyonga yozilgan va qarzni yopgan qism birga). Bu qatorlar balanslarni solishtirishga kirmaydi. Oktyabrda to'langan,
  noyabrda qaytarilgan buyurtma oktyabrning "to'langan"ida va noyabrning "qaytarib olingan"ida turadi.
- **Kunlik balanslar** — tanlangan oyning har kuni uchun "**Balanslar jami**": kun oxirida hamma mijozlar balanslarining
  yig'indisi, qarz (manfiy) balanslar ayirilgan. Bu "sof majburiyat" emas: sof majburiyat faqat musbat balanslar va u
  yuqoridagi kartada turadi. Grafik chiziq ko'rinishida, yonida shu raqamlar jadvalda: sana, balanslar jami, harakatlar,
  yozuvsiz farq va balansi musbat mijozlar soni.
- **Taxminiy (orqaga hisoblangan) kunlar** grafikda bo'sh nuqta va uzuq chiziq bilan, jadvalda sana yonidagi yozuv bilan
  belgilanadi. Bunday kun o'lchanmagan, keyingi kundan orqaga hisoblangan: unda yozuvsiz o'zgarish ko'rinmaydi, mijozlar soni
  noma'lum.
- **"—"** degani "noma'lum yoki hisoblanmagan", nol emas. Mijozlar soni noma'lum bo'lishi mumkin (taxminiy kun yoki kech
  o'lchangan kun); "yozuvsiz farq" oldingi kun bo'lmasa noma'lum.
- **Yozuvsiz farq** nol bo'lishi kerak. Nol bo'lmasa u qizil: balans hech qanday yozuvsiz o'zgargan. O'zgarish sanasi aniq
  emas — farq chiqqan kunni "shu kun yoki uning atrofi" deb o'qing va oylik hisobotdagi "Solishtirish farqi" bilan
  taqqoslang.

## Mijozlar va yordam

**Mijozlar va yordam** — mijozlar, kuryerlar va restoran xodimlari, ularning shikoyatlari va shubhali holatlar. Uch yorliq:
**Foydalanuvchilar** ("Foydalanuvchilarni ko'rish" ruxsati), **Shikoyatlar** va **Shubhali holatlar** ("Murojaatlarni
ko'rish"). O'zgartirish — "Murojaatlarni hal qilish" ruxsati bilan (standart: Yordam va Superadmin). "Faqat ko'rish" roli
hammasini ko'radi, hech narsani o'zgartira olmaydi. RIZQIM jamoasi a'zolari bu yerda yo'q — ular Tizim → Jamoa'da.

### Foydalanuvchilar va karta

Tepadagi tugmalar — rol (Hammasi, Mijozlar, Kuryerlar, Restoran xodimlari), yonida holat (Faol, Bloklangan). Qidiruv —
ism yoki telefon. **Telefon bo'yicha faqat to'liq raqam topiladi** (`+998 90 123 45 67`, `90 123 45 67`): yarim yashirin
raqamni raqamma-raqam topib bo'lmasin. To'liq raqamlarni ko'rish ruxsati bor xodim istalgan 4 ta raqam bilan topadi va u
ko'rgan har bir raqam jurnalga yoziladi.

Qatorni bosing — **foydalanuvchi kartasi** ochiladi (umumiy qidiruvdagi foydalanuvchi ham shu yerga olib keladi):

- **Umumiy** — telefon, Telegram, kim taklif qilgan; buyurtmalar soni, yetkazilganlar summasi, o'rtacha chek, toifa
  (Doimiy mijoz (VIP), Qaytgan, Yangi); xodim bo'lsa — restorani, filiali, roli, SMS bilan kirishi, kassa PIN; shu
  telefon yoki Telegramdagi boshqa hisoblar (bir odam mijoz ham, xodim ham bo'lishi mumkin).
- **Buyurtmalar** — oxirgi 20 ta (bosilsa buyurtma kartasi) va pul qaytarish so'rovlari.
- **Keshbek** — balans va harakatlar: buyurtma uchun to'lov, qaytarilgani, do'st taklifi bonusi.
- **Shikoyatlar**, **Sessiyalar** (faol tokenlar, oxirgi foydalanish, qurilmalar), **Jurnal** (shu hisob bo'yicha amallar).

**Bloklash** — firibgarlik yoki suiiste'molda. Sabab yoziladi va 6 xonali kod so'raladi. Bloklangan odam hech qayerga
kira olmaydi (Mini App, ilova, hamkor paneli, kassa PIN), buyurtma bera olmaydi, hozirgi barcha sessiyalari darhol
yopiladi; kartada kim, qachon, nima uchun bloklagani yoziladi. Bloklangan xodimning PIN'i kassada hech narsani
tasdiqlamaydi, u kassadagi xodimlar ro'yxatidan chiqadi, Telegram'da restoran chatini bog'lay olmaydi va taklif
havolasidan foydalana olmaydi, unga hech qanday xabar (buyurtma kartasi, mijoz telefoni va manzili) bormaydi.
**Restoran egasi bloklansa, restoran ishlashda davom etadi** — buyurtma kartalari restoranning Telegram chatiga
boraveradi (chat restoranniki); restoranni to'xtatish Restoranlar bo'limida. Restoran egasi o'z harakatlar jurnalida bu amalni
"RIZQIM jamoasi" nomidan ko'radi: sizning ismingiz, IP manzilingiz va yozgan sababingiz unga ko'rinmaydi. **Blokdan chiqarish** — sabab va kod bilan, odam qaytadan
kira oladi.

**Sessiyalarni yopish** — telefon yo'qolganda yoki o'g'irlanganda: Mini App, ilova va kassadagi PIN sessiyalari yopiladi
(sabab va kod bilan), odam qaytadan kirishi kerak bo'ladi. Kassaning o'zi ulanganicha qoladi.

### Shikoyatlar qutisi

Har shikoyatda ikki holat bor. **Yordam holati**: Yangi → Ko'rib chiqilmoqda → Javob berildi → Hal qilindi. Yonida
restoran bilan yozishma holati ("Restoran javobini kutmoqda", "Restoran javob berdi", "Mijoz RIZQIMga yubordi").
**Ochiq** (Yangi va Ko'rib chiqilmoqda) birinchi chiqadi, eng uzoq kutgani tepada. Qizil **"Kutmoqda"** — 4 soatdan ko'p
javobsiz turgan (restoran javob bergan va mijoz qayta yubormagan bo'lsa — yo'q); ular "Bugun → Diqqat talab qiladi"da
ham chiqadi. Filtrlar: holat tugmalari (qavsda soni), "Menga biriktirilgan" / "Hech kimga biriktirilmagan", "Faqat
kutayotganlar", buyurtma kodi yoki matndagi so'z.

Shikoyatni bosing:

- **Olish** — shikoyat sizga biriktiriladi va "Ko'rib chiqilmoqda" bo'ladi. **Mas'ul xodim** ro'yxatidan boshqa
  hamkasbga berish mumkin.
- **Javob yozish** — mijozga RIZQIM boti orqali Telegramda boradi. **Tayyor javob**ni tanlasangiz, matn o'zi yoziladi,
  uni o'zgartirib yuborish mumkin. Yuborilgach shikoyat "Javob berildi" bo'ladi va javob "RIZQIM javoblari"da qoladi.
  Mijozning Telegrami bo'lmasa ham javob yozing: u javobni ilovadagi **Shikoyatlar**da o'qiydi, telefoniga xabar ham boradi.
- **Hal qilish** — qanday hal qilinganini yozing. Izoh mijozga xabar bo'lib boradi va shikoyatlar ro'yxatida ko'rinadi.
- **Qayta ochish** — hal qilingan shikoyat bo'yicha ish davom etsa.

Mijoz restoran javobidan qoniqmay shikoyatni RIZQIMga yuborsa, u yana ochiq bo'ladi: mas'ul xodimi bo'lsa "Ko'rib
chiqilmoqda", bo'lmasa "Yangi" (oldin javob berilgan yoki hal qilingan bo'lsa ham). Yordam holati, mas'ul xodim va
javob/hal qilish vaqtlari mijozga ham, restoranga ham ko'rinmaydi. Bir xodim daqiqasiga ko'pi bilan 20 ta javob
yuboradi.

**Tayyor javoblar** tugmasi — tez-tez yoziladigan matnlar (masalan "Kechikish uchun uzr"). Qo'shish, tahrirlash va
o'chirish — "Murojaatlarni hal qilish" ruxsati bilan; o'zgartirish oldin yuborilgan javoblarga ta'sir qilmaydi.

### Shubhali holatlar

Faqat ko'rish uchun ro'yxat — hech narsa avtomatik qilinmaydi. Har qator nima uchun shu yerda ekanini oddiy so'z bilan
aytadi va foydalanuvchi kartasiga olib boradi:

- **Ko'p bekor qilish** — 7 kunda 3 va undan ko'p buyurtmasi mijoz tufayli bekor qilingan (o'zi bekor qilgan, olib
  ketmagan).
- **Promo-kodni ko'p hisobdan ishlatish** — bitta promo-kod bir xil telefon raqamli yoki bitta Telegramga bog'langan bir
  nechta hisobdan ishlatilgan (hamma hisoblar ko'rsatiladi).
- **O'rtachadan ko'p qaytarish** — 30 kunda qaytarish so'rovlari o'rtacha qaytarishdan 3 baravar ko'p (va 100 000
  so'mdan ortiq).

Kerak bo'lsa, kartada tekshirib, **Bloklash** (sabab bilan).

| Ko'ringan | Sabab va nima qilish kerak |
|---|---|
| "Mijozning akkaunti o'chirilgan: javobni yuborib bo'lmaydi" | Javob yozadigan odam yo'q. Shikoyatni izoh bilan hal qiling |
| "Telegram bot sozlanmagan" | Texnik jamoaga ayting (bot tokeni) |
| "Shikoyat hal qilingan. Javob yozish uchun avval uni qayta oching" | **Qayta ochish**ni bosing |
| "Hisob allaqachon bloklangan" | Boshqa xodim sizdan oldin bloklagan: sahifani yangilang |
| "RIZQIM jamoasi a'zosi bu yerda boshqarilmaydi" | Jamoa a'zosini Tizim → Jamoa'da o'chiring |
| "Bu xodimga shikoyat biriktirib bo'lmaydi" | U xodimda shikoyatlarni ko'rish ruxsati yo'q yoki u o'chirilgan |
| Mijoz: "Hisobingiz bloklangan..." | Mijoz bloklangan. Blokdan chiqarish faqat sabab bilan |

## Marketing

**Marketing** — Mini App bosh sahifasidagi bannerlar, promo-kodlar va kategoriyalar. Uch yorliq: **Bannerlar va aksiyalar**,
**Promo-kodlar**, **Kategoriyalar**. Ko'rish uchun "Marketingni ko'rish" ruxsati yetadi; qo'shish, o'zgartirish va tartiblash
"Marketingni boshqarish" ruxsatini talab qiladi (standart: faqat Superadmin; boshqa rolga Rollar sahifasidan beriladi).
**Har o'zgarish sabab so'raydi** (3–500 belgi) va jurnalga yoziladi; **o'chirish** bundan tashqari 2FA kodini ham so'raydi.
Telefonda ham ishlaydi.

### Bannerlar va aksiyalar

Banner — Mini App bosh sahifasida chiqadigan rasm. Ro'yxatda har bannerning rasmi, sarlavhasi, holati va bosilganda nima
ochilishi (restoran yoki taom) turadi. Holat so'z bilan yoziladi:

| Holat | Ma'nosi |
|---|---|
| **Ko'rinmoqda** | Yoqilgan va jadvali ichida: mijozlar hozir ko'radi |
| **Rejalashtirilgan** | Yoqilgan, lekin boshlanish vaqti hali kelmagan |
| **Tugagan** | Tugash vaqti o'tib ketgan |
| **O'chiq** | Qo'lda o'chirib qo'yilgan |

- **Yangi banner**: sarlavha, rasm (JPG, PNG yoki WebP, **4 MB gacha**), ixtiyoriy ravishda restoran va taom (taom shu
  restoranniki bo'lishi kerak), jadval (Toshkent vaqti; bo'sh qoldirsangiz yoqilgan paytda doim ko'rinadi) va sabab. Banner
  ro'yxat oxiriga tushadi.
- **Yoqish/o'chirish** — tugma (sabab so'raydi). **Tahrirlash** — kalamcha tugmasi; faqat o'zgargan maydonlar yuboriladi.
- **Tartib**: strelkalar bannerni yuqoriga/pastga suradi. O'zgarish **darhol saqlanmaydi** — "Tartibni saqlash" bosilgach sabab
  so'raladi va butun qator birdan saqlanadi. Holat bo'yicha filtr yoqilgan paytda strelkalar yashirin (qator to'liq ko'rinmasa
  tartiblab bo'lmaydi). Tartibni saqlayotganda sahifa eskirgan bo'lsa ("Ro'yxat eskirgan...") yangilab qayta urining —
  hamkasbingizning tartibi bosilib ketmaydi.
- **Mini App'da ko'rinishi** — hozir bosh sahifada chiqadigan bannerlar, o'sha tartibda (mijoz ko'radigan so'rovning o'zi).
  Bo'sh bo'lsa "Hozir bosh sahifada banner ko'rinmayapti".
- **O'chirib tashlash** (chiqindi savati belgisi) — banner va rasmi butunlay o'chadi; jurnalda maydonlari qoladi.

### Promo-kodlar

Ro'yxatda kod, nima berishi (masalan "10 % (eng ko'pi 8 000 so'm)" yoki "5 000 so'm"), minimal buyurtma, restoran, muddat va
**ishlatilish**: necha marta (limit bilan: "12 / 100"), nechta turli mijoz, jami berilgan chegirma va shu buyurtmalarning
jami summasi. Hisobga **bekor qilingan, rad etilgan va qaytarilgan buyurtmalar kirmaydi** (limit ham ularni sanamaydi).
Holat: **Faol**, **O'chirilgan**, **Muddati tugagan**, **Limit tugagan**. Yuqorida qidiruv va holat tugmalari bor.
**Batafsil** — kodning qoidalari va oxirgi 10 buyurtmasi (sana bosilsa buyurtma kartasi ochiladi).

- **Yangi promo-kod**: kod (lotin harf, raqam, `-` va `_`, 3–50 belgi; bosh harfda saqlanadi), turi (**Foiz** yoki **Belgilangan
  summa**), qiymat, foizda ixtiyoriy "Eng ko'p chegirma", minimal buyurtma, umumiy limit va bir mijoz uchun limit (bo'sh —
  cheklanmagan), restoran (bo'sh — hammasi), muddat. **Qoidalar buyurtma berishdagi bilan bir xil**: foiz 100 dan oshmaydi,
  belgilangan summa butun so'm bo'ladi.
- **Chegirmasi qulflanadi.** Kodni birorta buyurtma ishlatgan bo'lsa (bekor qilingani ham), uning **kodi, turi, qiymati,
  "eng ko'p chegirma"si va restorani o'zgarmaydi** — hisobotlar va buyurtmalar eski chegirmaga tayanadi. Oynada shu
  maydonlar o'chirib qo'yilgan va sababi yozilgan. Boshqa chegirma kerak bo'lsa: **yangi promo-kod yarating, eskisini
  o'chirib qo'ying**. Limitlar, minimal summa, muddat va yoqish/o'chirish esa har doim o'zgaradi.
- **Yoqish/o'chirib qo'yish** darhol ta'sir qiladi (har buyurtmada tekshiriladi); berilgan buyurtmalar o'z chegirmasini saqlaydi.
- **O'chirib tashlash** faqat hech bir buyurtmada ishlatilmagan kodda ko'rinadi (aks holda uni faqat o'chirib qo'yasiz).

### Kategoriyalar

Mini App'dagi kategoriyalar, ularning ketma-ketligi bilan. Har qatorda ikonka, nomi, qaysi kategoriya ichida turgani va
nechta taomi borligi turadi. Kategoriyalar **ikki darajali**: asosiy va uning ichki kategoriyalari (ichki kategoriyasi borini
boshqasining ichiga qo'yib bo'lmaydi).

- **Yashirish** — tugma (sabab so'raydi): kategoriya katalogdan yo'qoladi, **taomlari o'chmaydi**. Qaytarish ham shu tugma.
- **Tartib** — banner kabi: strelkalar, so'ng "Tartibni saqlash" (butun ro'yxat birdan saqlanadi, POS menyusi ham yangilanadi).
- **Yangi kategoriya / tahrirlash**: nomi, asosiy kategoriya, ikonka (JPG, PNG yoki WebP, 4 MB gacha; "Ikonkani olib
  tashlash" bilan olinadi).
- **O'chirish** faqat taomi ham, ichki kategoriyasi ham yo'q kategoriyada (2FA kodi bilan). Boshqa holda uni yashiring.

### Hisobotlar: kampaniya, do'st taklifi, sayt

Hammasi "Marketingni ko'rish" ruxsati bilan, faqat o'qish. Davrni **Boshlanishi** va **Tugashi** sanalari bilan tanlaysiz
(ko'pi bilan 366 kun, Toshkent kunlari). Statistika hali yig'ilmayotgan bo'lsa (ishlab chiqarishda maxfiylik siyosati
chiqquncha o'chiq) ekranda "**Statistika hali yig'ilmayapti**" yoziladi: bu xato emas, ko'rsatilgan nollar ham haqiqiy emas.
**Chiziqcha ("—") nol degani emas**, "hisoblanmagan" degani.

- **Kampaniya hisoboti** — "Kampaniyalar" yorlig'ida **Hisobot** tugmasi: hamma kampaniyalar bir jadvalda (ro'yxatdan
  o'tganlar ko'p bo'lgani birinchi). Kampaniya nomini bosing yoki kartadagi **Hisobot** — bitta kampaniya kun-ma-kun:
  Mini App ochilishlari, ro'yxatdan o'tganlar, birinchi buyurtmalar, buyurtmalar, grafik va jadval. **Pul** (30 kun va
  hammasi, komissiya) tungi mijoz jamlanmasidan olinadi: u yoqilmagan yoki hali ishlamagan bo'lsa **"Hali hisoblanmagan"**,
  bugungi buyurtmalar puli ertaga ko'rinadi. **Birinchi buyurtma narxi** = kampaniya xarajati ÷ birinchi buyurtmalar;
  xarajat yozilmagan yoki birinchi buyurtma yo'q bo'lsa chiziqcha. Xarajat — jamoa yozgan eslatma, ledger puli emas.
  "Eksport" ruxsati bo'lsa **Excel yuklab olish** shu davr hisobotini faylga yozadi (shaxsiy ma'lumotsiz).
- **Do'st taklifi** — taklif qilganlar soni, taklif bilan ro'yxatdan o'tganlar, birinchi buyurtma bergan do'stlar, ularning
  buyurtmalari puli; **bonuslar** va **qaytarib olingan bonuslar alohida** qatorlarda (bir-biridan ayirilmaydi); eng ko'p
  taklif qilgan 20 kishi. Telefon niqoblangan; to'liq raqam faqat "Shaxsiy ma'lumotlarni ko'rish" ruxsati bor xodimga
  ko'rinadi va har ko'rish jurnalga yoziladi. **Kampaniya va do'st taklifi hisobotlarini qo'shmang**: do'stini taklif
  qilgan mijoz kampaniya havolasini ham ochgan bo'lishi mumkin, u ikkala hisobotda ham bor.
- **Sayt** — saytning bosh sahifasi ochilishlari kun, sahifa, manba, kampaniya, qayerdan kelgani va til bo'yicha. Bu
  **sahifa ko'rishlar**, odamlar soni emas: hisoblagich cookie, identifikator va manzil saqlamaydi, shu sababli bir odam
  bir necha marta sanalishi mumkin.
- **Promo-kodlar** — har kodda ikki yangi son: **Yangi mijozlar** (birinchi buyurtmasi shu kod bilan) va **30 kunda
  qaytganlar**. **Chegirmani restoran ko'taradi**, RIZQIM emas. Buyurtmalar bekor qilinsa yoki qaytarilsa bu sonlar
  **keyin kamayishi mumkin**; eski javobda ular yo'q bo'lsa chiziqcha turadi.

### Marketing xatolari

| Ko'ringan | Sabab va nima qilish kerak |
|---|---|
| "Rasm 4 MB dan katta bo'lmasligi kerak" / "Rasm JPG, PNG yoki WebP bo'lishi kerak" | Rasmni kichraytiring yoki boshqa formatda saqlang |
| "Tugash vaqti boshlanish vaqtidan keyin bo'lishi kerak" | Jadvalni to'g'rilang |
| "Mahsulot tanlangan restoranga tegishli emas" | Taomni shu restoranning menyusidan tanlang yoki restoranni olib tashlang |
| "Bu promo-koddan buyurtma berilgan, shuning uchun uning chegirmasini o'zgartirib bo'lmaydi" | Yangi promo-kod yarating, eskisini o'chirib qo'ying |
| "Bunday promo-kod allaqachon bor" | Kodlar katta-kichik harfga qaramay takrorlanmaydi: boshqa kod tanlang |
| "Foiz 0 dan katta va 100 dan oshmasligi kerak" / "Belgilangan chegirma butun so'm bo'lishi kerak" | Qiymatni turiga mos yozing |
| "Ro'yxat eskirgan: sahifani yangilang va qayta urining" | Hamkasbingiz ro'yxatni o'zgartirgan. Sahifani yangilang, tartibni qaytadan qiling |
| "Kategoriyada mahsulotlar yoki ichki kategoriyalar bor" | O'chirib bo'lmaydi: kategoriyani yashiring |
| "Siz ko'rishingiz mumkin, o'zgartirishga ruxsat yo'q" | Rolingizda "Marketingni boshqarish" ruxsati yo'q. Superadmin Rollar sahifasidan beradi |

## Monitoring

**Monitoring** — tizim sog'lig'ini kuzatish joyi (Operator, Superadmin va "Faqat ko'rish" uchun; o'zgartirish faqat Operator va
Superadmin uchun). To'rtta bo'lim bor: **Holat**, **Ogohlantirishlar**, **Yiqilgan vazifalar**, **Qoidalar**; beshinchisi — **Ilova xatolari** (ko'rish huquqi borlarga ko'rinadi; holatni o'zgartirish tugmalari faqat o'zgartirish huquqi borlarga). Hammasi har
**30 soniyada** o'zi yangilanadi; yangi ogohlantirish bo'lsa darhol ko'rinadi. Telefonda ham ishlaydi.

### Holat

Tepada umumiy hukm: **"Hammasi joyida"**, **"E'tibor kerak"** yoki **"Tizim ishlamayapti"**. Pastda har qism alohida katakda,
holati so'z bilan yozilgan (rang faqat yordam beradi):

| Katak | Nimani anglatadi |
|---|---|
| Ma'lumotlar bazasi, Redis | Ishlayaptimi va qancha tez javob beradi. Biri "Ishlamayapti" bo'lsa — ilova ishlay olmaydi, darhol texnik jamoaga xabar bering |
| Navbatlar | Fon vazifalari navbati: nechta vazifa kutmoqda va eng eskisi qancha vaqtdan beri. "To'planib qolgan" — ishchi (queue worker) ishlamayapti yoki ortiqcha yuk |
| Scheduler | Rejalashtirilgan ishlarni yurgizadigan jarayon. "Eskirgan" yoki "Ma'lumot yo'q" bo'lsa — buyurtmalarni avtomatik bekor qilish, hisob-fakturalar va ogohlantirishlar ishlamayapti |
| Real-time (Reverb) | Jonli yangilanish. Ishlamasa ham sahifalar ishlaydi, faqat jonli o'rniga har 30 soniyada yangilanadi. "O'chirilgan" — real-time sozlanmagan |
| Zaxira nusxa | Bazaning oxirgi nusxasi qachon olingan. "Eskirgan" (26 soatdan ko'p) yoki "Ma'lumot yo'q" — zaxira xizmatini tekshiring (`docker compose logs backup`) |
| Yiqilgan vazifalar | Nechta fon vazifasi xato bilan to'xtagan. "Ko'rish" tugmasi ro'yxatga olib boradi |
| Ogohlantirishlar | Ochiq va qabul qilingan ogohlantirishlar soni, kritiklari alohida |
| Ilova | Versiya, commit va muhit (xato haqida yozganda shuni ayting) |
| Sentry | Xatolar yuborilyaptimi; "Sentry'da ochish" — loyiha sahifasi |

### Ogohlantirishlar

Qoidalar muammo topsa, shu yerda ogohlantirish ochiladi va Telegramga xabar ketadi (navbatchi guruhiga, u bo'lmasa superadmin chatiga). Har ogohlantirishda: darajasi
(**Kritik**, **Diqqat**), holati (**Ochiq**, **Qabul qilingan**, **Hal bo'lgan**), qachon boshlangani, necha marta tekshiruvda
ko'ringani va "Tafsilot" (sonlar va nomlar).

1. Ochiq ogohlantirishni ko'rdingiz va shug'ullanyapsiz: **"Qabul qilish"** (ixtiyoriy izoh yozing). Sizning ismingiz
   yoziladi, ogohlantirish "Bugun" ro'yxatidan tushadi, lekin hal bo'lguncha ochiq turadi.
2. Muammo tugagach: **"Hal qilish"**. Muammo hali bo'lsa, keyingi daqiqada yangi ogohlantirish ochiladi.
3. Muammo o'zi tugasa (masalan navbat bo'shasa), ogohlantirish **o'zi yopiladi** va guruhga "Hal qilindi" yoziladi.

Tepadagi tugmalar: **Faol** (ochiq va qabul qilingan), **Ochiq**, **Qabul qilingan**, **Hal bo'lgan** (tarix: kim yoki o'zi
yopgani) va **Hammasi**; "Qoida turi" bilan bitta turni ajratish mumkin.

| Ogohlantirish | Nima qilish kerak |
|---|---|
| Yiqilgan vazifalar ko'payishi | "Yiqilgan vazifalar" bo'limida bir xil xatoni toping (ko'pincha Telegram yoki fiskal xizmat javob bermayapti). Sabab tuzalgach "Qayta urinish" |
| Navbat to'planishi | Ishchi to'xtagan yoki sekin. Texnik jamoaga: `docker compose ps`, `docker compose logs queue` |
| Ish vaqtida aloqasi yo'q kassa | Restoranga qo'ng'iroq qiling: internet, quvvat, ilova ochiqmi. Restoranning ismi va kassa nomi ogohlantirishda yozilgan. Kechayu kunduz ochiq restoranda yarim tundan keyin ham ogohlantirish o'zi yopilmaydi. Juda ko'p kassa uzilsa (100 dan ortiq) har biriga alohida emas, "N ta kassa aloqada emas" degan bitta umumiy ogohlantirish chiqadi |
| Fiskal cheklar yiqilishi | Restoran soliq sozlamalari (MXIK, STIR) yoki soliq xizmati. Restoran kartasidan tekshiring |
| Hisob-kitob xatolari | Yetkazilgan buyurtma puli hisobga yozilmadi. Tizim o'zi qayta urinadi; to'xtab qolsa texnik jamoaga `php artisan orders:retry-settlements` kerak |
| Zaxira nusxa eskirgan | Zaxira xizmatini tekshiring (`docker compose logs backup`); tashqi nusxa (S3) xato bersa ham shu ogohlantirish chiqadi. Kerak bo'lsa darhol qo'lda oling (`docs/OPERATIONS.md`, 4-bo'lim) |
| Scheduler to'xtagan | Texnik jamoaga darhol: `docker compose up -d scheduler` |

### Yiqilgan vazifalar

Fon vazifalari (Telegram xabari, hisobot, fiskal yuborish...) xato bilan to'xtagan bo'lsa, shu yerda ko'rinadi: vazifa nomi,
navbat, qachon yiqilgani va xatoning birinchi qatori. Qatorni bossangiz **to'liq xato matni** va **vazifa ma'lumotlari** ochiladi.
Parollar, tokenlar, kodlar va telefon raqamlari yashirilgan (`[redacted]`, `[Filtered]`): ularni bu yerda hech kim ko'rmaydi.
Vazifa ma'lumotlari (masalan Telegram xabarining matni, mijoz ismi va manzili) va xatoning to'liq matni faqat **Monitoring:
fon vazifalari va ogohlantirishlar** ruxsati yoki **to'liq telefon raqamlarini ko'rish** ruxsati borlarga ochiladi. "Faqat
ko'rish" roli vazifa nomini, navbatini, vaqtini va xatoning birinchi qatorini ko'radi, qolgani yashirin deb yoziladi.

- **Qayta urinish** — sababi tuzalgan bo'lsa. Vazifa navbatga qaytadi va ro'yxatdan chiqadi; yana yiqilsa qaytib keladi.
- **O'chirish** — vazifa kerak emas (masalan, o'chirilgan chatga xabar). Bu amal 2FA kodini va **sababni** so'raydi,
  qaytarib bo'lmaydi va jurnalga yoziladi.
- Boshqa xodim shu vazifani allaqachon qayta urinsa yoki o'chirsa: "Bu vazifa topilmadi..." deb chiqadi.

### Qoidalar

Yetti qoida: har biri yoqiladi/o'chiriladi, Telegram'ga yuborish yoqiladi/o'chiriladi va chegarasi o'zgartiriladi (masalan navbat
500 emas 800 ta bo'lganda ogohlantirsin). Har maydon ostida standart qiymat yozilgan. O'zgartirgach **"Saqlash"** — 2FA
kodi va **sabab** so'raladi, o'zgarish jurnalga yoziladi. Qoida o'chirilsa, uning ochiq ogohlantirishlari yopiladi.
Tepada "Telegram guruhi sozlanmagan" deb yozilgan bo'lsa — texnik jamoa `TELEGRAM_OPS_CHAT_ID` (yoki `TELEGRAM_SUPERADMIN_CHAT_ID`) ni kiritsin.

### Ilova xatolari

Hamkor paneli, boshqaruv markazi, Mini App va kassa ilovalari o'z xatolarini shu yerga yuboradi (shaxsiy ma'lumotsiz: ism, telefon,
token, so'rov matni yuborilmaydi). Bu bo'lim **"Monitoring: ko'rish"** huquqi borlarga ko'rinadi; **Hal qilindi**, **Jim qilish** va **Qayta ochish** tugmalari faqat **"Monitoring: o'zgartirish"** huquqi borlarga chiqadi ("Faqat ko'rish" rolidagilar ro'yxat va namunalarni ko'radi, o'zgartira olmaydi). Bir xil xatolar
**guruh** bo'lib turadi: har guruhda xato turi, matni, jami soni, oxirgi 24 soatdagi soni, birinchi va oxirgi marta, oxirgi versiya.

- Tepada holat tugmalari (**Ochiq**, **Hal qilingan**, **Jim**, **Hammasi**) sonlari bilan, **Ilova** tanlovi va **Qidirish** (xato turi yoki matni bo'yicha). **"Yana yuklash"** keyingi sahifani ochadi.
- **Namunalar** — guruhning oxirgi 20 tagacha namunasi: vaqt, versiya, sahifa yo'li (raqamlar `:id` bilan almashtirilgan), foydalanuvchi va qurilma **faqat raqami** bilan, restoran nomi va stack. Ism yoki telefon ko'rsatilmaydi.
- **Hal qilindi** — xato tuzatildi; guruh ochiq ro'yxatdan chiqadi (shu xato yana kelsa, qayta ochiladi). **Jim qilish** — sanaladi, lekin ogohlantirmaydi. **Qayta ochish** — hal qilingan yoki jim guruhni qaytaradi.
- Boshqa xodim sizdan oldin bosgan bo'lsa: "Bu xato allaqachon hal qilingan / jim qilingan / ochiq" deb chiqadi.
- Xatolar ko'payib ketsa, **Ogohlantirishlar**da "Ilova xatolari ko'paydi" paydo bo'ladi.

| Ko'ringan | Sabab va nima qilish kerak |
|---|---|
| "Holat yuklanmadi" | Internet yoki server. "Qayta urinish"ni bosing; boshqa bo'limlar baribir ishlaydi |
| "Bu ogohlantirish allaqachon qabul qilingan yoki hal bo'lgan" | Boshqa xodim sizdan oldin bosdi. Ro'yxat yangilandi |
| "Sabab kamida 3 belgi bo'lsin" | O'chirish va qoidani o'zgartirish uchun sabab yozing |
| "Siz ko'rishingiz mumkin, o'zgartirishga ruxsat yo'q" | Rolingizda "Monitoring: fon vazifalari va ogohlantirishlar" ruxsati yo'q. Superadmin Rollar sahifasidan beradi |

## Integratsiyalar

**Integratsiyalar** — restoranlarning tashqi tizimlarga ulanishi (iiko, Alipos, Yandex Eats, Uzum Tezkor, RIZQIM Partner
API). Ulagichlar keyinroq qo'shiladi; hozir sahifa tayyor, lekin ro'yxatlar bo'sh va buni aytib turadi. Operator va
«Faqat ko'rish» ko'radi; to'xtatish va qayta yoqish — «Integratsiyalarni boshqarish» ruxsati (standartda Superadmin).

- **Ulanishlar.** Har restoran (yoki filial) ulanishi: tizim, yo'nalish (RIZQIM → joyning POS'i yoki Agregator → Rizqim
  POS), rejim (Sinov / Ishchi), holat va **sog'liq bahosi** (80 va yuqori — «Yaxshi», 50–79 — «E'tibor kerak», 50 dan past —
  «Uzilgan»), oxirgi muvaffaqiyatli so'rov, bugungi xatolar. Kartada kalitlar (nomi; 16 belgidan uzun kalitning oxirgi 4 belgisi esa faqat «Integratsiyalarni boshqarish» ruxsati borga), sozlamalar,
  oxirgi hodisalar va menyu xaritasi soni. **To'xtatish** (sabab va kod bilan) — ulanish orqali hech narsa yuborilmaydi;
  buyurtma baribir RIZQIM xodim ekranida va Telegramda chiqadi. **Qayta yoqish** oldingi holatga qaytaradi.
- **Hodisalar jurnali.** Tashqi tizimga har so'rov va undan kelgan har webhook: turi, holati (Kutmoqda, Yuborildi,
  Tasdiqlandi, Xato, O'lik), HTTP kodi, urinishlar. Hodisani ochsangiz so'rov va javob tanasi ko'rinadi — maxfiy maydonlar
  `[redacted]`, telefon raqamlari qisman yashirilgan.
- **Menyu xaritasi.** Tashqi taom ↔ RIZQIM taomi bog'lanishlari keyinroq shu yerda bo'ladi.
- **Qotib qolganlar.** Tashqi POS'ga yuborilgan, lekin 2 daqiqada tasdiqlanmagan ochiq buyurtmalar. Ular «Bugun → Diqqat
  talab qiladi»da ham chiqadi. Buyurtma kodini bossangiz buyurtma kartasi ochiladi: restoranga qo'ng'iroq qiling yoki
  buyurtmani u yerdan bekor qiling.

## Tizim sozlamalari

**Tizim → Tizim sozlamalari** (sahifa sarlavhasi «Tizim») — platformaning umumiy sozlamalari. Faqat «Tizim sozlamalari»
ruxsati bor xodim ochadi (standartda Superadmin). **Har o'zgarish sabab so'raydi va ilovadagi 6 xonali kodni** (oxirgi 10
daqiqada kiritilmagan bo'lsa); hammasi harakatlar jurnaliga yoziladi. To'rtta bo'lim bor:

- **Sozlamalar.** SMS: yuborish usuli («Log» — SMS ketmaydi, kod faqat server jurnaliga yoziladi; «Eskiz» — haqiqiy SMS),
  Eskiz email, jo'natuvchi nomi va Eskiz paroli. Faqat o'zgargan maydonlar saqlanadi; bo'sh qoldirilgan maydon serverdagi
  qiymatga yoki standartga qaytadi. Eskizga o'tish uchun email va parol kiritilgan bo'lishi kerak. Telegram va Umumiy
  qatorlari serverdagi `.env` faylidan — ular faqat ko'rsatiladi, o'zgartirish uchun texnik jamoaga murojaat qiling.
- **To'lov tizimlari.** Payme, Click, Uzum Bank, Paynet: «Faol» belgisi va rejim (Sinov / Ishchi), kalitlar. Har kalitning
  yonida qayerdan olingani yoziladi: «Shu yerda saqlangan» yoki «Server sozlamasidan (.env)». **«Faol» o'chirilsa**, to'lov
  tizimi **hamma restoran uchun** o'chadi — o'z hisobiga (o'z merchant kalitlari bilan) pul yig'adigan restoranlar uchun ham:
  Mini App'da mijozga taklif qilinmaydi, u orqali yangi to'lov (buyurtma yoki restoranning balans to'ldirishi) boshlab
  bo'lmaydi. Restoranlar o'zi yoqib qo'ygan sozlama saqlanib qoladi: qayta yoqilganda hammasi avvalgidek ishlaydi.
  **Allaqachon boshlangan to'lovlar esa odatdagidek yakunlanadi** (to'lov tizimining javobi, bekor qilish va qaytarish
  qabul qilinaveradi). **Rejim** RIZQIM'ning o'z merchant hisobi orqali o'tadigan to'lovlar uchun: «Sinov»da Payme
  to'lov sahifasi Payme'ning sinov manzilida (sandbox, `checkout.test.paycom.uz`) ochiladi va **kalitlar o'zgarmaydi** —
  sinov paytida jamoa shu yerga Payme bergan **sinov kalitlarini** o'zi kiritadi, ishchi rejimga qaytishdan oldin ishchi
  kalitlarni qaytaradi. Click'da alohida sinov manzili yo'q (sinov — Click'dagi sinov xizmati va uning kalitlari). O'z
  hisobiga yig'adigan restoranlarning to'lovlari har doim ishchi manzilda. Haqiqiy to'lovlar uchun «Ishchi». **Production
  serverda «Sinov»ni saqlab bo'lmaydi** — ekranda sababi chiqadi; ataylab sinash kerak bo'lsa texnik jamoa serverda
  `PAYMENTS_ALLOW_TEST_MODE=true` qiladi. Yangilanishdan keyin hamma tizim «Faol» va «Ishchi» bo'lib boshlanadi: bu
  bo'limni bir ko'rib chiqing.
- **Viloyatlar va tumanlar.** Mini App manzil formasi, filiallar va arizalar shu ro'yxatdan tanlaydi. Qo'shish, nomini
  o'zgartirish, yoqish/o'chirish va tartib («Tartibni o'zgartirish» → yuqoriga/pastga → «Tartibni saqlash»). Filial, mijoz
  manzili yoki ariza ishlatayotgan viloyat/tuman **o'chirilmaydi** — uni «Faol emas» qiling. Tumanlari bor viloyat ham
  o'chirilmaydi: avval tumanlarini o'chiring.
- **Funksiyalar.** Kodda e'lon qilingan funksiyalar (feature flag): tavsifi, standart qiymati va nechta restoranda
  yoqilgani. Pastda restoranlar ro'yxati: har funksiyani bitta restoran uchun yoqish yoki o'chirish, «Standartga
  qaytarish» — restoranning o'z qiymatlarini o'chirish.

Pastda boshqa tizim sahifalariga havolalar: SLA chegaralari (Buyurtmalar sahifasidagi «SLA sozlamalari»), tariflar
katalogi (POS va obunalar → Tariflar), Jamoa, Rollar, Harakatlar jurnali.

**Maxfiy kalitlar** (parol, merchant kaliti, bot tokeni) hech qachon to'liq ko'rinmaydi: faqat «Kiritilgan, oxiri ••••1234».
Kalitni almashtirish — alohida «Almashtirish» tugmasi: yangi qiymat bir marta yuboriladi, jurnalga qiymatning o'zi
yozilmaydi. «O'chirish» shu yerda saqlangan qiymatni o'chiradi va serverdagi qiymat ishlay boshlaydi.

| Xabar | Nima qilish kerak |
|---|---|
| "Eskiz uchun avval email va parolni kiriting" | Avval Eskiz paroli va emailini kiriting, keyin usulni «Eskiz»ga o'tkazing |
| "SMS Eskiz orqali yuborilmoqda: parolni o'chirishdan oldin…" | Avval SMS usulini «Log»ga o'tkazing |
| "Viloyat ishlatilmoqda…" / "Tuman ishlatilmoqda…" | O'chirib bo'lmaydi: «Faol emas» qiling |
| "Tartib to'liq ro'yxat bo'lishi kerak" | Hamkasbingiz ro'yxatni o'zgartirgan: sahifani yangilang va tartibni qaytadan qiling |

## Jamoa

**Tizim → Jamoa** (faqat jamoani boshqarish huquqi borlarga). Har bir xodim kartasida: barcha rollari, 2FA yoqilganmi, holati (Faol,
O'chirilgan, Taklif kutilmoqda), oxirgi kirishi va faol seanslari soni.

- **Xodim taklif qilish.** Ism va emailni yozing, rollarni belgilang (bir nechtasini ham: masalan Operator va Savdo / ulash —
  xodim ikkalasining ruxsatlariga ega bo'ladi). Markaz **taklif havolasini** ko'rsatadi: "Havoladan nusxa olish"ni bosing va
  xodimga yuboring. **Havola faqat shu oynada, bir marta ko'rsatiladi**; oynani yopsangiz, u yo'qoladi. Yo'qotsangiz,
  "Taklifni qayta yuborish" yangisini yaratadi (eskisi ishlamaydi).
- **Rollarni o'zgartirish.** Kerakli rollarni belgilang (kamida bittasi), keraksizini olib tashlang va "Saqlash"ni bosing.
  Ruxsatlar darhol o'zgaradi.
- **Hisobni o'chirish / yoqish.** O'chirilgan xodim kira olmaydi va uning barcha seanslari tugaydi. Hech narsa yo'qolmaydi: keyin
  qayta yoqish mumkin.
- **2FA ni tiklash.** Xodim telefonini yo'qotganda. Eski telefon va tiklash kodlari ishlamay qoladi, xodim keyingi kirishda 2FA'ni
  qaytadan o'rnatadi. Avval shaxsini tekshiring (qo'ng'iroq qiling).
- **Cheklovlar.** O'zingizni o'zgartira olmaysiz (o'zingizning kartangizda tugma yo'q). Oxirgi superadministratorni
  o'chirib yoki undan Superadmin rolini olib bo'lmaydi: avval boshqa superadministrator tayinlang. Superadmin rolini, pul
  tasdiqlash, jamoa, tizim yoki shaxsiy ma'lumot ruxsati bor rolni faqat superadmin beradi yoki oladi — boshqa rollar
  yonida bo'lsa ham; bunday roli bor xodimni ham faqat superadmin o'zgartiradi. To'rt ko'z qoidasi odamlarga qaraydi:
  ham so'rovchi, ham tasdiqlovchi roli bor bitta xodim o'z so'rovini tasdiqlay olmaydi.

Har bir amal oldidan markaz oddiy savol beradi ("... hisobini o'chirasizmi?") va 6 xonali kod so'raydi ([2FA](#2fa-va-tiklash-kodlari)).

## Rollar

Oltita rol bor: **Superadmin, Operator, Yordam, Moliya, Savdo / ulash, Faqat ko'rish**. **Tizim → Rollar** jadvalida qatorlar —
ruxsatlar (bo'limlar bo'yicha guruhlangan), ustunlar — rollar. Katakni (uyaning kaliti) bosing: ruxsat berilgan yoki olingan bo'ladi, o'zgarish
**darhol saqlanadi va jurnalga yoziladi**. Telefonda jadval o'z ichida yon tomonga suriladi.

- **Superadmin** ustuni qulflangan: u hamma narsani qila oladi va buni o'zgartirib bo'lmaydi.
- Pul yoki keng huquq beradigan ruxsatni (masalan, pul yechishni tasdiqlash) berayotganda markaz yana bir marta so'raydi.
- Bir rolning ruxsatlarini o'zgartirsangiz, shu rol bor barcha xodimlarga ta'sir qiladi (ular sahifani yangilaganda yangi menyuni ko'radi).
- Bir nechta roli bor xodim har bir rolining barcha ruxsatlariga ega: biror ruxsatni bir roldan olsangiz, u boshqa rolida
  bo'lsa, xodimda qoladi.

**Standart ruxsatlar** (boshlang'ich holat; Rollar sahifasida o'zgartiriladi):

| Rol | Nimalarni qila oladi |
|---|---|
| **Superadmin** | Hammasi, shu jumladan tizim sozlamalari, jamoa, marketing, integratsiyalarni boshqarish, to'liq telefon va karta raqamlari |
| **Operator** | Bugun; buyurtmalar (bekor qilish, holatni tuzatish, xabar yozish, pul qaytarishni so'rash); restoranlar, qurilmalar va integratsiyalarni ko'rish; Monitoring (ogohlantirish va yiqilgan vazifalar bilan ishlash) |
| **Yordam** | Foydalanuvchilar va shikoyatlar (javob, bloklash, sessiyalarni yopish); buyurtmalar va restoranlarni ko'rish; pul qaytarishni so'rash |
| **Moliya** | Moliya (pul yechish va qo'lda tuzatish, hisob-kitob); obunalar, tariflarni biriktirish va hisob-fakturalar; pul qaytarishni tasdiqlash; buyurtmalar va restoranlarni ko'rish; Excel eksport |
| **Savdo / ulash** | Restoranlar (ariza, kartaga amallar, CRM, e'lon); obunalar va tarif biriktirish; qurilmalarni ko'rish va boshqarish |
| **Faqat ko'rish** | Hamma bo'limni o'qiydi; hech narsani o'zgartirmaydi, to'liq telefonni ko'rmaydi, eksport qilmaydi |

Ba'zi bo'limlar faqat Superadminda: Marketing (o'zgartirish), Tizim sozlamalari, Jamoa va Rollar, Integratsiyalarni to'xtatish.

## Harakatlar jurnali

**Tizim → Harakatlar jurnali**: kim, qachon, nima qilgani. Yozuvlarni **o'zgartirib ham, o'chirib ham bo'lmaydi**. Yangisi tepada.

- **Filtrlar**: qidiruv (matn, ID, sabab), amal nomining boshi (masalan `admin.team`), sanalar; "Qo'shimcha filtrlar"da —
  xodim, restoran (ID), obyekt turi va ID. Filtrlarni tanlab **Qo'llash**ni bosing; **Tozalash** hammasini olib tashlaydi.
- Ro'yxat 30 tadan yuklanadi: pastdagi **Yana yuklash** tugmasi eskilarini qo'shadi.
- Yozuvni bossangiz, **tafsilot** ochiladi: kim, qaysi qurilma va IP'dan, sababi va **nima o'zgargani** (maydon, oldin, keyin).
  Maxfiy qiymatlar (parol, kalit) serverda yashiriladi va hech qachon ko'rinmaydi.

## Sessiyalarim

**Tizim → Sessiyalarim**: hisobingiz qaysi qurilmalarda ochiq (brauzer, IP, kirgan va oxirgi faollik vaqti). Tanimagan qurilma
ko'rsangiz, "Sessiyani tugatish"ni bosing (6 xonali kod so'raladi), so'ng parolingizni almashtirishni superadministratordan so'rang.
Shu sahifada 2FA holati, qolgan tiklash kodlari soni va **"Yangi tiklash kodlarini yaratish"** tugmasi ham bor.

## Excel eksport

Buyurtmalar, Restoranlar, Ulash jarayoni (arizalar), Moliya (pul yechish so'rovlari, to'ldirishlar, balans va qarzlar), POS (hisob-fakturalar,
qurilmalar), kuryerlar to'lov ro'yxati, Harakatlar jurnali ro'yxatlarida va Ko'rsatkichlar → Kogorta jadvalida **Excel yuklab olish** tugmasi bor. Tugma faqat **Eksport** ruxsati borlarga
ko'rinadi (standart: Moliya va Superadmin; rollar sahifasida o'zgartiriladi).

- Fayl ekrandagi **filtrlar bo'yicha** tayyorlanadi: avval filtrni qo'ying, keyin yuklang. Fayl: birinchi varaq — ma'lumotlar,
  ikkinchi "Ma'lumot" varag'i — qaysi ro'yxat, qachon, kim yuklagani va qaysi filtrlar.
- **Eng ko'pi 50 000 qator.** Ro'yxat uzun bo'lsa, tugma tagida va faylda "kesildi" deyiladi: filtrni toraytiring (sana, restoran,
  holat) va qayta yuklang.
- **Telefon raqamlari** ro'yxatdagidek yashirin; to'liq raqam faqat "to'liq telefon va karta" ruxsati borga (bu ham jurnalga yoziladi).
  **Karta raqamlari faylda hamisha yashirin.**
- Katta eksport 5 daqiqagacha kutiladi (oddiy so'rovlar 20 soniyagacha).
- Har bir eksport **harakatlar jurnaliga** yoziladi (kim, qaysi ro'yxat, filtrlar, nechta qator). Daqiqasiga 10 tadan ko'p eksport
  qilib bo'lmaydi.
- Matnlar katakda matn bo'lib qoladi (formula ishlamaydi); summalar son — Excel'da yig'ish mumkin.

## Kundalik ishlar: qadamma-qadam

Har bir amal oldidan markaz kerak bo'lsa **6 xonali kod** ("Amalni tasdiqlang" oynasi) va **sabab** so'raydi. Qaysi amal nima so'rashi:
[jadval](#qayta-tasdiq-kod-va-sabab-qachon-soraladi). Tugmani ko'rmasangiz, rolingizda ruxsat yo'q ([Rollar](#rollar)).

### Pul yechishni tasdiqlash va ikki kishilik qoida

*Kim: Moliya, Superadmin ("Pul yechishni tasdiqlash").*

1. **Moliya → Pul yechish so'rovlari**; "Tasdiq kutilmoqda" yoki "Ikkinchi tasdiq" holatidagi so'rovni oching.
2. Kartani tekshiring: restoran, karta (oxirgi raqamlar), **o'tkaziladigan summa** va **ushlangan qarz**. Hisob sizga mos kelmasa, avval
   restoran kartasidagi [Moliya](#moliya) yozuvlariga qarang.
3. **Chegaradan kichik pul yechish** (1 000 000 so'mdan kam): pulni restoran kartasiga **o'zingiz o'tkazing**, keyin **Tasdiqlash** → sabab
   (masalan o'tkazma raqami) → kod. So'rov "O'tkazilgan" bo'ladi, qarz ushlanadi.
4. **Katta pul yechish** (1 000 000 va undan ko'p): kartada "Bu summani ikki xodim tasdiqlaydi" turadi. Birinchi xodim **Birinchi tasdiq**ni
   beradi — so'rov "Ikkinchi tasdiq" holatiga o'tadi, pul hali o'tkazilmaydi. **Boshqa** xodim ("Ikkinchi tasdiq kutilmoqda" navbatida
   ko'radi) tekshirib, pulni o'tkazadi va **Tasdiqlash**ni bosadi. O'zingiz berganingizdan keyin ikkinchisini bera olmaysiz — hatto superadmin ham.
5. **Rad etish**: sababni yozing — uni restoran egasi ko'radi (masalan "Karta raqami noto'g'ri, yangisini kiriting").

### Pul qaytarishni tasdiqlash

*So'raydi: Operator, Yordam. Tasdiqlaydi: Moliya, Superadmin ("Pulni qaytarishni tasdiqlash"). O'zi so'ragan so'rovni tasdiqlab bo'lmaydi.*

1. So'rovchi: **Buyurtmalar** → yakunlangan buyurtma kartasi → **Pulni qaytarishni so'rash**: nima uchun (taom yoki yetkazish haqi), summa (qaytarish mumkin bo'lgandan ko'p emas) va sabab.
2. Tasdiqlovchi: **Buyurtmalar** sahifasi tepasidagi "Tasdiq kutilmoqda" ro'yxatidan so'rovni oching, summa va sababni tekshiring →
   **Tasdiqlash** (yoki rad etish; sabab bilan).
3. Click, Payme yoki naqd bo'lsa, pulni **tasdiqlagan xodim o'zi** to'lov tizimi kabinetida (yoki naqd) qaytaradi. Keshbek mijozga o'zi qaytadi.
   Batafsil: [Buyurtmalar](#buyurtmalar).

### Qo'lda tuzatish yaratish va tasdiqlash

*Kim: Moliya, Superadmin ("Moliya: qo'lda tuzatish va hisobotlar").*

1. **Moliya → Qo'lda tuzatish → Yangi tuzatish**: restoran, nima o'zgarishi (turi), summa, sabab, ixtiyoriy hujjat (bank ko'chirmasi, dalolatnoma).
2. Kod kiriting. Summa 1 000 000 so'mdan kam bo'lsa, tuzatish darhol qo'llanadi. Katta bo'lsa, "Tasdiq kutilmoqda" bo'ladi: sahifada
   "Endi boshqa xodim tasdiqlashi kerak" yoziladi.
3. Boshqa xodim **Moliya → Qo'lda tuzatish**ni ochib so'rovni tekshiradi (hujjatni yuklab olish mumkin) va **Tasdiqlash** yoki **Rad etish** (sabab bilan).
   Tasdiqlansa, ledgerga darhol yoziladi.

### Restoranni to'xtatish yoki faollashtirish

*Kim: Savdo, Superadmin ("Restoranlarni boshqarish").*

1. **Restoranlar** → restoranni toping (qidiruv yoki `Ctrl+K`) → kartani oching.
2. **Amallar → To'xtatish** → sabab (masalan "Soliq qarzi, restoran egasi bilan kelishildi") → kod. Restoran marketpleysdan yashiriladi, Mini App
   buyurtmalari to'xtaydi; **kassa ishlayveradi**.
3. Qaytarish: shu yerdan **Faollashtirish**. Sabab jurnalga yoziladi (**Tarix** yorlig'ida ko'rinadi).

### Foydalanuvchini bloklash

*Kim: Yordam, Superadmin ("Murojaatlarni hal qilish").*

1. **Mijozlar va yordam → Foydalanuvchilar**; ism yoki to'liq telefon bilan toping → kartani oching. Gumon bo'lsa, avval **Buyurtmalar**,
   **Shikoyatlar**, **Sessiyalar** yorliqlarini ko'ring (yoki **Shubhali holatlar** ro'yxatidan keling).
2. **Bloklash** → sabab → kod. Odam hech qayerga kira olmaydi, hozirgi sessiyalari yopiladi.
3. Xato bo'lsa: **Blokdan chiqarish** (sabab va kod bilan). Restoran egasi bloklansa, restoran ishlashda davom etadi — uni to'xtatish alohida
   (oldingi retsept).

### Shikoyatga javob berish

*Kim: Yordam, Superadmin.*

1. **Mijozlar va yordam → Shikoyatlar**. "Kutmoqda" (qizil) va "Ochiq" birinchi turadi.
2. Shikoyatni oching → **Olish** (sizga biriktiriladi, "Ko'rib chiqilmoqda").
3. **Javob yozish** (kerak bo'lsa **Tayyor javob**ni tanlab tahrirlang) → **Yuborish**: javob mijozning Telegramiga (Telegrami bo'lmasa — ilovasiga) boradi, shikoyat "Javob berildi" bo'ladi.
4. Masala hal bo'lgach **Hal qilish** va qanday hal qilingani izohini yozing — mijoz uni Mini App'da ko'radi. Ish davom etsa: **Qayta ochish**.

### Promo-kod yaratish va o'chirib qo'yish

*Kim: Superadmin ("Marketing: aksiyalar, promo-kodlar, bannerlar"); ko'rish — "Marketingni ko'rish".*

1. **Marketing → Promo-kodlar → Yangi promo-kod**: kod (lotin harf, raqam, `-`, `_`; 3–50 belgi), turi (foiz yoki belgilangan summa), qiymat,
   minimal buyurtma, limitlar, restoran (bo'sh — hammasi), muddat.
2. **Sabab** yozing → saqlang. Kod darhol ishlay boshlaydi.
3. O'chirib qo'yish: qatordagi yoqish/o'chirish tugmasi (sabab bilan) — darhol ta'sir qiladi, berilgan buyurtmalar o'z chegirmasini saqlaydi.
4. Kodni birorta buyurtma ishlatgan bo'lsa, chegirmasini o'zgartirib bo'lmaydi: yangi kod yarating, eskisini o'chirib qo'ying.
   Ro'yxatda foydalanish statistikasi (necha marta, nechta mijoz, jami chegirma) turadi.

### Maxfiy kalitni almashtirish (sozlama)

*Kim: Superadmin ("Tizim sozlamalari").*

1. **Tizim → Tizim sozlamalari** → kerakli yorliq (**Sozlamalar** yoki **To'lov tizimlari**).
2. Kalit yonida faqat "Kiritilgan, oxiri ••••1234" turadi. **Almashtirish** → yangi qiymatni kiriting → sabab → kod.
3. Qiymat bir marta yuboriladi va qayta ko'rinmaydi; jurnalga qiymatning o'zi emas, faqat "almashtirildi" yoziladi.
4. Yangi kalit ishlayotganini tekshiring (masalan sinov to'lovi yoki SMS yuborish). Eski qiymatni olib tashlash kerak bo'lsa, **O'chirish** —
   shu yerda saqlangan qiymat o'chadi va server sozlamasi (`.env`) ishlay boshlaydi.

### Ogohlantirishni o'qish va yopish

*Kim: Operator, Superadmin (ko'rish — "Monitoring"ga ruxsat bor hamma).*

1. Telegramdagi xabar yoki **Bugun → Diqqat talab qiladi** qatori sizni **Monitoring → Ogohlantirishlar**ga olib keladi.
2. Darajasiga (**Kritik** / **Diqqat**) va "Tafsilot"iga qarang: sonlar va nomlar nima buzilganini aytadi.
3. Shug'ullanayotgan bo'lsangiz: **Qabul qilish** (ixtiyoriy izoh) — ismingiz yoziladi, boshqalar takror shug'ullanmaydi.
4. Sababni bartaraf etgach **Hal qilish**; muammo o'zi tugasa, ogohlantirish **o'zi yopiladi**. Har ogohlantirish turi uchun nima qilish:
   [Monitoring](#monitoring) jadvali.

### Ro'yxatni Excel'ga yuklash

*Kim: Moliya, Superadmin ("Eksport" ruxsati).*

1. Kerakli ro'yxatni oching (Buyurtmalar, Restoranlar, Ulash jarayoni, Moliya, POS yoki Harakatlar jurnali).
2. **Filtrlarni qo'ying** (sana, restoran, holat) — fayl ekrandagi filtrlar bo'yicha tayyorlanadi.
3. **Excel yuklab olish**. Fayl eng ko'pi 50 000 qator; kesilsa, filtrni toraytiring. Yuklash jurnalga yoziladi.
   Batafsil: [Excel eksport](#excel-eksport).

## Qayta tasdiq (kod) va sabab qachon so'raladi

**Qayta tasdiq** — shu seansda ilovadagi 6 xonali kodni yana kiritish. Tasdiq 10 daqiqa amal qiladi (shu vaqt ichida qayta so'ralmaydi).
Kod bir marta ishlaydi: hozirgina ishlatilgan kodni qayta kiritsangiz, "keyingi kodni kiriting" deydi — 30 soniya kuting.
**Sabab** — 3–500 belgi, harakatlar jurnaliga yoziladi. Faqat o'qish (ko'rish, qidirish, filtr) hech narsa so'ramaydi.

| Bo'lim | Amal | Kod | Sabab | Qo'shimcha |
|---|---|---|---|---|
| Buyurtmalar | bekor qilish, holatni tuzatish, restoran/mijozga yozish | ha | ha | |
| Buyurtmalar | pulni qaytarishni so'rash / tasdiqlash / rad etish | ha | ha | tasdiqlovchi boshqa xodim |
| Buyurtmalar | SLA chegaralarini o'zgartirish | ha | ha | |
| Yetkazish | kuryer qo'shish, ismi va telefoni, ruxsat berish, hududi; hudud va narx | ha | yo'q | faqat Superadmin |
| Yetkazish | kuryerni bloklash | ha | ha | faqat Superadmin |
| Yetkazish | to'lov ro'yxati: tuzish, tasdiqlash, to'landi | ha | yo'q | tasdiqlovchi boshqa xodim |
| Yetkazish | to'lov ro'yxatini rad etish | ha | ha | |
| Agentlar | taklif, yangi havola, joylarni ko'chirish | ha | yo'q | |
| Agentlar | bloklash, blokdan chiqarish | ha | ha | |
| Agentlar | yangi joyni tasdiqlash | ha | yo'q | STIR va yuridik nomi |
| Agentlar | qaytarish / arizani agentga berish | yo'q | qaytarishda | |
| Agentlar | shartnoma kiritish, o'zgartirish | ha | yo'q | |
| Agentlar | to'lov ro'yxati: tuzish, to'landi; tuzatish | ha | yo'q | «Pul yechishni tasdiqlash» |
| Agentlar | to'lov ro'yxatini tasdiqlash | ha | yo'q | faqat superadmin, tuzgan odam emas |
| Agentlar | to'lov ro'yxatini rad etish | ha | ha | |
| Agentlar | e'tirozga javob | yo'q | yo'q | |
| Restoranlar | to'xtatish, faollashtirish, kredit limiti, ko'rsatish, Telegram havola, restoran egasiga yozish | ha | ha | |
| Restoranlar | restoran yaratish, arizani rad etish, "Faol" bosqichi, ommaviy e'lon | ha | ha | |
| Restoranlar | izoh, vazifa, bosqichni ko'chirish, ro'yxat, ariza qo'shish | yo'q | yo'q | |
| POS va obunalar | tarif biriktirish, davr, sinov, bekor qilish, komissiya | ha | ha | |
| POS va obunalar | tarifni tahrirlash | ha | ha | faqat Superadmin |
| POS va obunalar | hisob-fakturani to'langan deb belgilash / bekor qilish | ha | ha | katta summa — ikkinchi xodim |
| POS va obunalar | qurilmani o'chirish, fiskal chekni qayta yuborish, tekshiriladigan yozuvni hal qilish | ha | ha | |
| Moliya | pul yechishni tasdiqlash / rad etish | ha | ha | 1 000 000 so'mdan — ikki xodim |
| Moliya | qo'lda tuzatish, hisob-kitobni qayta yozish | ha | ha | 1 000 000 so'mdan — ikki xodim |
| Mijozlar va yordam | bloklash, blokdan chiqarish, sessiyalarni yopish | ha | ha | |
| Mijozlar va yordam | shikoyatga javob, hal qilish, biriktirish, tayyor javoblar | yo'q | hal qilishda izoh | |
| Marketing | banner, promo-kod, kategoriya: qo'shish, o'zgartirish, tartib, yoqish/o'chirish | yo'q | ha | |
| Marketing | o'chirib tashlash (banner, promo-kod, kategoriya) | ha | ha | |
| Monitoring | ogohlantirishni qabul qilish / hal qilish | yo'q | ixtiyoriy izoh | |
| Monitoring | yiqilgan vazifani qayta urinish | yo'q | yo'q | |
| Monitoring | vazifani o'chirish, qoidani o'zgartirish | ha | ha | |
| Integratsiyalar | ulanishni to'xtatish / qayta yoqish | ha | ha | |
| Tizim sozlamalari | sozlama, to'lov tizimi, kalit, viloyat/tuman, funksiya | ha | ha | |
| Jamoa va rollar | taklif, rol, hisobni o'chirish/yoqish, 2FA tiklash, ruxsat o'zgartirish | ha | — | |
| Sessiyalarim | boshqa sessiyani tugatish, yangi tiklash kodlari | ha | — | |

Jadvaldagi "yo'q" o'sha amal kod yoki sabab so'ramasligini bildiradi, lekin **hammasi baribir jurnalga yoziladi**. Ekran sizdan
nimadir so'rasa — shu qoida: markaz o'zi so'raydi, oldindan yodlash shart emas.

## Telefon raqamlarini kim ko'radi

Mijoz, kuryer, restoran egasi va xodimlarning telefonlari markazda **hamma joyda qisman yashiriladi** (`+998 90 *** ** 67`): ro'yxatlarda,
kartalarda, qidiruvda, jurnalda, Excel fayllarda. To'liq raqamni faqat **"To'liq telefon va karta raqamlarini ko'rish"** ruxsati
bor xodim ko'radi — standartda **faqat Superadmin**. Ruxsat Rollar sahifasida boshqa rolga ham berilishi mumkin, lekin ehtiyot bo'ling:

- har bir ochilgan raqam jurnalga yoziladi (kim, kimning, qachon);
- qidiruvda telefon bo'yicha faqat **to'liq raqam** topiladi (yarim yashirin raqamni raqamma-raqam topib bo'lmasin);
- ruxsat yo'q rolda ("Faqat ko'rish" ham) to'liq raqam Excel faylda ham chiqmaydi; **karta raqamlari faylda hamisha yashirin**;
- restoranga yoki mijozga bog'lanish kerak bo'lsa, markazdagi amallardan foydalaning: "Restoran egasiga yozish" (Telegram), shikoyatga javob —
  telefonni ko'rish shart emas. Qo'ng'iroq kerak bo'lsa, Superadminga murojaat qiling.

## Xatolar va yechimlar

| Ko'ringan | Sabab va nima qilish kerak |
|---|---|
| "Email yoki parol noto'g'ri" | Email yoki parolni tekshiring. Sabab aytilmaydi (xavfsizlik uchun). 5 xatodan keyin 15 daqiqa kuting |
| "Kod noto'g'ri yoki eskirgan" | Ilovadagi **yangi** kodni kiriting (30 soniyada almashadi); telefon vaqti avtomatik (tarmoqdan) o'rnatilganini tekshiring |
| "Kirish muddati tugadi (5 daqiqa)" | Parol kiritilgandan keyin kodni 5 daqiqa ichida yozish kerak. Boshidan boshlang |
| "Taklif havolasi eskirgan yoki ishlatilgan" | Havola 72 soat va bir marta ishlaydi. Superadministratordan yangisini so'rang |
| "Kirish vaqti tugadi. Qaytadan kiring" | 60 daqiqa faolsizlik, 12 soat o'tdi yoki sessiya tugatildi. Qaytadan kiring |
| Menyuda kerakli bo'lim yo'q | Rolingizda unga ruxsat yo'q. Superadministratorga murojaat qiling |
| "Serverga ulanib bo'lmadi" | Internetni tekshiring, "Qayta urinish"ni bosing. Davom etsa, texnik jamoaga xabar bering |
| "Reauth required" / "Amalni tasdiqlang" oynasi chiqdi | Normal: amal oldidan kod so'raladi. Ilovadagi **yangi** kodni kiriting |
| "Bu kod hozirgina ishlatilgan — keyingi kodni kiriting" | Har kod bir marta ishlaydi: 30 soniya kutib, ilovadagi yangi kodni yozing |
| "Siz ko'rishingiz mumkin, o'zgartirishga ruxsat yo'q" | Rolingizda bu amal uchun ruxsat yo'q. Superadmin Rollar sahifasidan beradi |
| Kod doim "noto'g'ri" | Telefon vaqti avtomatik (tarmoqdan) o'rnatilganini tekshiring; bo'lmasa — tiklash kodi yoki superadmin ([2FA](#2fa-va-tiklash-kodlari)) |
| Amal "qayta urinib ko'ring" deydi | Boshqa xodim sizdan oldin o'zgartirgan bo'lishi mumkin: sahifani yangilang |

Har bir bo'limning o'z xatolar jadvali o'sha bo'lim oxirida.
