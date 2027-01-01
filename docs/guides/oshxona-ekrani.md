# Oshxona ekrani: oshpaz va planshet sozlovchi uchun qo'llanma

Oshxona ekrani — planshet yoki kompyuter ekrani. Unda restoranga kelgan barcha buyurtmalar (Telegram, ilova, kassa, zal)
bitta ekranda ko'rinadi. Oshpaz taom tayyor bo'lganda uni bosib belgilaydi, belgi darhol menejerning panelida ko'rinadi.

Choyxona va katta oshxonada ekran **sexlar** bo'yicha ishlaydi: osh, mangal, salat va bar, choy. Har sexning oshpazi faqat o'z
taomlarini ko'radi. Mangal sexida taomlar six sanog'i bilan chiqadi. Oldindan buyurtmalar (nahor oshi, N kg osh) o'z vaqt
navbatida turadi. Osh qoldig'i uchun **Qozon** paneli bor. Restoran va kafede buyurtmada yana **kurs**, **og'irlik kutilmoqda**, **mangal vaqti** va **stol raqami** chiqadi
([14-bo'lim](#14-restoran-va-kafe-kurslar-ogirlik-mangal-vaqti-stol-raqami)).
Dark kitchen'da buyurtmada **brend kodi** (rangli belgi) chiqadi va ekran tepasida **"Masalliq tugadi"** tugmasi bor
([dark-kitchen.md](dark-kitchen.md#5-brend-oshxona-ekranida)). Banket tadbirining oshxona qog'ozi (ishlab chiqarish varag'i) —
[toyxona.md](toyxona.md#8-ishlab-chiqarish-varagi-osh-kalkulyatori-bozorlik-royxati).
Fast food va qahvaxonada: sex vaqti taymeri, kombo qismlari va yig'ish ekrani ([15-bo'lim](#15-fast-food-vaqt-maqsadi-kombo-va-yigish-ekrani)).

Bu qo'llanma ikki kishi uchun:

- **Planshetni sozlovchi** (biznes egasi yoki menejer) — [1. Planshetni ulash](#1-planshetni-ulash-bir-marta) bo'limi. Sexlarni
  [biznes egasi qo'llanmasida](ega-pos-sozlash.md#7-sexlar-va-printerlar) sozlaysiz.
- **Oshpaz** — qolgan bo'limlar. Choyxona oshpazi uchun: [8. Sexlar](#8-sexlar), [9. Mangal](#9-mangal-korinishi-six-sanogi),
  [10. Oldindan buyurtmalar](#10-oldindan-buyurtmalar), [11. O'chirilgan taom](#11-ochirilgan-taom-ochirildi-va-berildi),
  [12. Qozon](#12-qozon-paneli).

## 1. Planshetni ulash (bir marta)

Bu ishni faqat bir marta qilasiz. Keyin planshet o'zi ulangan holda qoladi.

**Panelda (kompyuterda):**

1. [Hamkor paneli](hamkor-panel.md)ga kiring.
2. **Sozlamalar** → **Qurilmalar** → **Ulash kodini yaratish**.
3. **Turi**: **Oshxona ekrani**. **Filial**: shu oshxona qaysi filialniki bo'lsa, shuni tanlang. **Nomi**: masalan, "Oshxona 1".
4. **Kod yaratish** ni bosing.
5. Ekranda `ABCD-EFGH` ko'rinishida kod chiqadi. Kod **10 daqiqa** amal qiladi va **bir marta** ishlaydi.

**Planshetda:**

1. Oshxona ilovasini oching. **Ekranni ulash** ekrani chiqadi.
2. **Ulash kodi** maydoniga kodni yozing. Chiziqcha shart emas, kichik harf ham bo'ladi: ilova o'zi `ABCD-EFGH` qiladi.
3. **Ulash** tugmasini bosing.
4. Ulandi. Endi PIN ekrani chiqadi (keyingi bo'lim).

Kod xato bo'lsa yoki muddati o'tgan bo'lsa, panelda yangi kod yarating (**Yangi kod**).

**Tarif va ulash.** Oshxona ekrani **Asosiy** tarifdan boshlab bor. Start tarifda panelda **Oshxona ekrani** tanlansa, "Oshxona
ekrani Asosiy tarifda bor" yoziladi va **Kod yaratish** o'chiq turadi. Tarifdagi oshxona ekranidan ortiqchasi har oy
qo'shimcha to'lanadi (29 000 so'm). Agar biznes egasi hisob-fakturani 7 kundan ortiq to'lamagan bo'lsa, tarifdagidan ortiq ekran ulanmaydi: panelda **Kod yaratish** o'chiq turadi va
"To'lanmagan hisob-faktura sababli tarifdagidan ortiq qurilma ulab bo'lmaydi. Eskisini o'chirib, o'rniga yangisini ulashingiz mumkin"
deb yoziladi (planshet ulash paytida rad etilsa, shu gap planshetda chiqadi). Boshqa qurilmalar ishlayveradi.

Muhim:

- Planshet ulangach, panelning **Qurilmalar** ro'yxatida "Oshxona 1" paydo bo'ladi.
- Panelda qurilma **O'chirish** bilan o'chirilsa, planshet o'zi ulash ekraniga qaytadi.
- Ilovani o'chirib-yoqsangiz, qayta ulash shart emas.

## 2. Oshpaz PIN bilan kiradi

Oshpaz uchun PIN kodni biznes egasi yoki menejer panelda o'rnatadi: **Xodimlar** → oshpaz qatori → kalit belgisi → **PIN o'rnatish**
([panel qo'llanmasi](hamkor-panel.md#pin-kod-oshxona-ekrani-va-kassa-uchun)). PIN — 4 dan 6 gacha raqam.

Kirish:

1. **Kim ishlaydi?** ekranida ismingizni bosing.
2. PIN kodingizni tering. 4 raqam bo'lsa, ✓ tugmasini bosing; 6 raqam bo'lsa, o'zi yuboriladi.
   Kompyuterda klaviatura ham ishlaydi (raqamlar, Backspace, Enter).
3. Ekran ochiladi.

Boshqa odam kirmoqchi bo'lsa, **Boshqa xodim** tugmasi bilan ismlar ro'yxatiga qayting.

Muammolar:

- **PIN noto'g'ri. Qayta urinib ko'ring.** — PIN xato terildi. Qaytadan tering.
- Ko'p marta xato qilsangiz, klaviatura vaqtincha o'chadi va "... dan keyin qayta urinib ko'ring" deb sanoq chiqadi.
  Kuting. Har keyingi xatoda kutish uzayadi. To'g'ri PIN terilgach, hisob nolga tushadi.
- **PIN o'rnatilgan xodim yo'q** — ro'yxat bo'sh. Menejerga ayting: panelda **Xodimlar** bo'limidan oshpazga PIN o'rnatsin.
  Keyin planshetda **Yangilash** ni bosing.
- Ismingiz ro'yxatda yo'q — sizga PIN qo'yilmagan yoki siz boshqa filial xodimisiz.

Filialda sexlar sozlangan bo'lsa, PIN'dan keyin **qaysi sexda ishlashingizni** tanlaysiz: [8. Sexlar](#8-sexlar).

Agar hech kim kirmagan bo'lsa ham, yangi buyurtma kelsa ovoz chalinadi va "1 ta yangi buyurtma oshxonaga keldi" yozuvi chiqadi.

## 3. Ekranni o'qish

Ekranda qabul qilingan va tayyorlanayotgan buyurtmalar turadi.

- **Eng eski buyurtma eng boshida**: chap yuqorida. Keyin o'ngga, keyin pastga.
- Ustunlar soni ekran kengligiga qarab o'zgaradi (planshetda 3, katta televizorda 5).
- Ekran tepasida: filial nomi, soat, ismingiz, ovoz tugmasi, sozlamalar va **Chiqish**.
- Buyurtma yo'q bo'lsa: "Hozircha buyurtma yo'q". Yangi buyurtma shu yerda o'zi chiqadi.
- Pastroqda bo'limlar yorlig'i: **Buyurtmalar**, **Oldindan buyurtmalar** va (ruxsati borlarga) **Qozon**.

### Buyurtmada nima yozilgan

| Qism | Ma'nosi |
|---|---|
| Raqam (`#E101`) | Buyurtma raqami. Mijoz va kassir ham shu raqamni biladi |
| **Yangi** belgisi | Buyurtma hozirgina keldi (bir daqiqa turadi) |
| Soat va vaqt (masalan, `4:32`) | Buyurtma qabul qilinganiga necha daqiqa bo'ldi |
| **Zal**, **Olib ketish**, **Yetkazish** | Buyurtma turi. Zalda stol raqami ham yoziladi (**Stol 5**) |
| Qayerdan kelgan | Buyurtma qayerdan tushgani: Telegram, ilova, kassa |
| `2/5 tayyor` | 5 ta taomdan 2 tasi tayyor |
| Izoh (sariq qutida) | Mijozning izohi, masalan "achchiq qilmang". Doim o'qing |
| **1-kurs**, **2-kurs** sarlavhalari | Restoranda taomlar kurslarga bo'lingan ([14-bo'lim](#14-restoran-va-kafe-kurslar-ogirlik-mangal-vaqti-stol-raqami)) |
| **Og'irlik kutilmoqda** belgisi | Taom hali tortilmagan: miqdori taxminiy (14-bo'lim) |
| `Mangal 12 daq · 7:42 qoldi` | Taomning mangal vaqti va qancha qolgani (14-bo'lim) |
| **Stol 12** belgisi raqam yonida | Kassada to'langan buyurtma shu stolga olib boriladi (14-bo'lim) |
| Taom qatori | Miqdor (`2×`) yoki vazn (`1.5 kg`), taom nomi, qo'shimchalar (`+ Achchiq`) |
| **Stol 5 dan ko'chirildi** | Ofitsiant yoki kassir taomni boshqa stolga o'tkazgan: **qayta pishirmang**, tayyor bo'lganda yangi stolga chiqadi |

Narx va mijoz ma'lumoti oshxona ekranida ko'rsatilmaydi.

### Ranglar va taymer

Buyurtma sarlavhasining rangi buyurtma qancha kutganini bildiradi. Rang bilan birga belgi va yozuv ham bor:

| Ko'rinish | Ma'nosi | Standart chegara |
|---|---|---|
| Kulrang, soat belgisi | Hammasi joyida | 10 daqiqagacha |
| Sariq, qum soati, **Shoshiling** | Kutish uzaydi | 10 daqiqadan |
| Qizil, ogohlantirish belgisi, **Kechikdi** | Buyurtma kechikdi | 20 daqiqadan |

Chegaralarni sozlamalarda o'zgartirsa bo'ladi ([5. Sozlamalar](#5-sozlamalar)).

## 4. Taomni tayyor deb belgilash

### Bitta taom

1. Tayyor bo'lgan taom qatorini bosing.
2. Qator darhol **✓** bilan belgilanadi va ustidan chiziladi. Buyurtmada `3/5 tayyor` ga o'zgaradi.

Belgi serverga yuboriladi va menejerning panelida ko'rinadi.

### Xato bosildi: qaytarish

1. Tayyor deb belgilangan qatorni yana bosing: belgi qaytadi.
2. Yoki pastdagi **Yaqinda tayyor** lentasida (oxirgi 10 daqiqada belgilangan taomlar) kerakli taomning **Qaytarish** tugmasini bosing.

Buyurtma allaqachon "tayyor" bo'lib ekrandan ketgan bo'lsa, qaytarib bo'lmaydi: ilova buni yozib chiqaradi.
Bunday holda menejerga ayting.

### Hammasi tayyor

Buyurtmadagi qolgan hamma taomni birdan belgilash uchun **Hammasi tayyor** tugmasini bosing.

- **Yetkazish** va **Olib ketish** buyurtmasi oxirgi taom tayyor bo'lganda o'zi tayyor bo'ladi va ekrandan ketadi.
- **Zal** buyurtmasi stol yopilguncha ekranda qoladi. Hamma taom tayyor bo'lsa, **Buyurtma tayyor** tugmasi chiqadi.

### Belgilash ishlamasa

Taom qatori ostida sabab yoziladi. Odatda server rad etgan yoki aloqa yo'q. Belgi o'zi qaytadi. Aloqa tiklangach, qayta bosing.
Ekran faqat ko'rish uchun bo'lsa (taom qatorlari bosilmasa va **Hammasi tayyor** tugmasi yo'q), sizning lavozimingizda oshxona ruxsati yo'q.
Menejerga ayting.

## 5. Sozlamalar

PIN bilan kirgandan keyin tepadagi tishli g'ildirak belgisi (**Sozlamalar**). PIN ekranida sozlamalar yo'q: PIN'siz
hech kim ovozni yoki avtomatik chiqishni o'chira olmaydi. Sozlamalar shu planshetning o'zida saqlanadi.

| Sozlama | Nima qiladi |
|---|---|
| **Yangi buyurtma ovozi** | Yangi buyurtma kelganda signal. Yoqish yoki o'chirish |
| **Qorong'i mavzu** | Qorong'i yoki yorug' ekran. Standart: qorong'i |
| **Shrift** | **100%**, **120%**, **140%**. Televizorda kattaroq tanlang |
| **Shoshiling (sariq)** | Necha daqiqadan keyin buyurtma sariq bo'lsin |
| **Kechikdi (qizil)** | Necha daqiqadan keyin buyurtma qizil bo'lsin |
| **Avtomatik chiqish** | Ekranga shuncha vaqt tegilmasa, PIN qayta so'raladi (5, 10, 15, 30, 60 daqiqa yoki o'chiq). Standart: 15 daqiqa |
| **Osh: oldindan chiqish** | Oldindan buyurtma muddatidan necha daqiqa oldin osh ekranga chiqadi (standart 120) |
| **Mangal: oldindan chiqish** | Xuddi shunday mangal uchun (standart 30) |
| **Boshqa sexlar: oldindan chiqish** | Qolgan sexlar uchun (standart 30) |

**Yopish** tugmasi oynani yopadi.

Ovozni ekran tepasidagi karnay belgisi bilan ham tezda o'chirib-yoqish mumkin (**Ovozni o'chirish** / **Ovozni yoqish**).

Ekran o'chib qolmasligi uchun Android planshetda bu o'zi ta'minlanadi. Windows kompyuterda ekran saqlovchi va uyqu rejimini
Windows sozlamalarida o'chirib qo'ying.

## 6. Aloqa belgisi

Tepada kichik belgi aloqa holatini ko'rsatadi:

- **Jonli** — yangi buyurtma darhol chiqadi.
- **Ulanmoqda** yoki **Qayta ulanmoqda** — ilova ulanishga harakat qilmoqda. Ko'p holda o'zi tiklanadi.
- **Har 15 soniyada** — jonli ulanish yo'q (yoki server tezkor aloqaga hali ruxsat bermadi), ro'yxat har 15 soniyada
  yangilanadi. Ish davom etaveradi. Uzoq tursa, menejerga ayting.

### "Aloqa yo'q" lentasi

Tepada qizil **Aloqa yo'q** lentasi chiqsa, planshet serverga ulana olmayapti. Lentada "Oxirgi yangilanish 14:05" yoziladi.

Nima qilish kerak:

1. Ekrandagi buyurtmalar eski bo'lishi mumkin: yangi buyurtmalar kelmayapti, tayyor belgisi ham yetib bormasligi mumkin.
2. Planshetda Wi-Fi yoqilganini va internet borligini tekshiring.
3. **Qayta urinish** tugmasini bosing.
4. Aloqa tiklansa, lenta o'zi yo'qoladi va ro'yxat yangilanadi.
5. Uzoq vaqt tiklanmasa, menejerga ayting va muhim buyurtmalarni og'zaki tekshiring.

### Tarif va to'lov lentasi

Ekranning eng tepasida rangli lenta chiqishi mumkin. U faqat xabar: **ekran, "tayyor" va qaytarish bu sababdan to'xtamaydi.**

- **To'lov muddati o'tdi — 4 kundan keyin sozlamalar yopiladi** (sariq) — biznes egasi hisob-fakturani to'lamagan, hali hammasi ishlaydi.
- **Sozlamalar yopiq — to'lov qiling** (qizil) — muddatdan 7 kun o'tgan: yangi sozlamalar yopilgan. Oshxona ekrani ishlashda davom etadi.
- **Oshxona ekrani Asosiy tarifda bor** (ko'k) — restoran tarifida oshxona ekrani yo'q. Ekran ishlayveradi; tarifni biznes egasi panelda
  **Tarif va to'lov** sahifasida ko'radi.

To'lovni biznes egasi qiladi; to'lov tushgach lenta o'zi yo'qoladi (taxminan 10 daqiqada). Siz hech narsa qilmaysiz, biznes egasiga ayting.

**Internet uzilsa-yu Wi-Fi ishlasa** (ichki Wi-Fi): buyurtmalar asosiy kassa orqali kelaveradi va **Tayyor** ofitsiantga yetadi; internet qaytgach hammasi serverga o'zi o'tadi. Sozlash va belgilar — [uskunalar.md](uskunalar.md#9-ichki-wi-fi-internet-uzilsa-ham-zal-ishlaydi). <!-- TEKSHIRILMAGAN: oshxona ekrani ichki Wi-Fi'ga hali ulanmagan (stage B) -->

## 7. Chiqish

- Ish tugasa yoki boshqa oshpaz almashsa: tepadagi **Chiqish** (qulf belgisi) tugmasini bosing.
- Ekranga 15 daqiqa (sozlanadi) tegilmasa, ilova o'zi chiqaradi: "Ekranga uzoq tegilmagani uchun chiqildi. Davom etish uchun PIN tering."
- Chiqqandan keyin ham planshet ulangan qoladi: yangi buyurtma kelsa ovoz chalinadi.
- Kirish vaqti tugasa: "Kirish vaqti tugadi. PIN bilan qayta kiring." — PIN'ni qayta tering. (PIN bilan kirish 12 soatga yetadi.)

**Planshetni butunlay uzish** (boshqa oshxonaga o'tkazish yoki sotish oldidan) — buni faqat biznes egasi yoki menejer qiladi:

- **Panelda (eng oson):** **Sozlamalar** → **Qurilmalar** → planshet qatoridagi **O'chirish**. Planshet o'zi ulash ekraniga qaytadi.
- **Planshetda:** menejer o'z PIN kodi bilan kiradi → **Sozlamalar** → **Ekranni uzish** → **Uzish**. Planshet serverda
  ham o'chiriladi. Faqat internet bo'lmasa, planshet buni aytadi — unda panelda ham **O'chirish** bilan o'chiring.

Oshpazda bu tugma yo'q, PIN ekranida ham yo'q. Qayta ulash uchun yangi kod kerak bo'ladi.

## 8. Sexlar

Sex — taom tayyorlanadigan joy: **Osh**, **Mangal**, **Salat bar**, **Choy**, **Oshxona**. Har taom o'z sexiga yo'naltiriladi (buni biznes egasi
panelda sozlaydi). Kassir yoki ofitsiant taomni yuborganda, onlayn buyurtma qabul qilinganda u o'sha sexning ekraniga va/yoki
printeriga tushadi: ekrani bor, printeri yo'q sexga oshxona cheki chiqmaydi, ikkalasi borida ikkalasiga ham boradi.

**Sexni tanlash.** PIN kiritgandan keyin (filialda ekranda ko'rsatiladigan sexlar bo'lsa) sizdan so'raladi:

1. Ishlayotgan sexingizni bosing. Bir nechtasini ham belgilash mumkin (masalan, **Osh** va **Choy**).
2. **Umumiy** — sexsiz qatorlar: onlayn buyurtmalar (Telegram, ilova) va qaysi sexga tegishli ekani belgilanmagan taomlar. Odatda bitta ekranda
   **Umumiy** ham belgilanadi, shunda hech narsa e'tibordan chetda qolmaydi.
3. **Hammasi** — hamma sexni belgilaydi (**Hammasini olib tashlash** — tanlovni bekor qiladi).
4. **Davom etish**.

Tanlov planshetda **saqlanadi**: ekran qayta yoqilganda qayta so'ralmaydi. O'zgartirish uchun tepadagi **Sex: Mangal, Osh**
tugmasini bosing (hech narsa tanlanmagan bo'lsa u **Sexlar** deb turadi).

Ekranda faqat tanlangan sexlarning qatorlari ko'rinadi. Buyurtmada boshqa sex qatorlari yo'q; **Hammasi tayyor** tugmasi ham faqat
sizga ko'rinadigan qatorlarni belgilaydi.

Filialda sex sozlanmagan bo'lsa, tanlash ekrani chiqmaydi va hamma buyurtma ko'rinadi.

**Zal buyurtmasining xususiyatlari** (kassa yoki ofitsiant ochgan):

- Choyxonada xona hisobi 4–6 soat ochiq turadi. Shuning uchun kutish vaqti xona ochilgan paytdan emas, **eng eski pishayotgan qatordan** sanaladi.
- **Har yuborish** alohida sarlavha bilan chiqadi ("1-yuborish", "2-yuborish"): mehmon avval choy, keyin salat, keyin osh buyursa, har biri alohida sarlavha ostida turadi.
- Zal buyurtmasida **Buyurtma tayyor** tugmasi yo'q: hammasi qator bo'yicha belgilanadi. Stolni ofitsiant va kassir yopadi.

## 9. Mangal ko'rinishi (six sanog'i)

Faqat **mangal** sexi tanlangan bo'lsa, ekran o'zi **Mangal** ko'rinishiga o'tadi. Yuqoridagi **Oddiy / Mangal** tugmasi bilan
qo'lda ham almashtirish mumkin (tanlov saqlanadi).

Mangal buyurtmasida:

- **Xona yoki stol** (katta harflar bilan: "Xona 3", "Stol 5") — six qayerga borishini darhol ko'rasiz.
- Yuborish raqami ("1-yuborish") va kutish vaqti. Ranglar oddiy ekrandagidek: kulrang, sariq (**Shoshiling**), qizil (**Kechikdi**).
- Taomlar **six soni bilan**: **Qo'y shashlik — 6 six**, **Tovuq shashlik — 4 six**. Bir yo'la yuborilgan bir xil taom bitta qatorga qo'shiladi.
  Sarlavhada **Jami: 10 six**.

Kg bilan sotiladigan mangal taomi (masalan, lyulya kabob 1.5 kg) six bilan sanalmaydi: u alohida qatorda o'z miqdori bilan turadi.

Qatorni bossangiz, shu taomning **hamma sixi** tayyor bo'ladi. Xato bosilgan bo'lsa, yana bosing — qaytadi. Pastda **Hammasi tayyor**
tugmasi bor. Yangi buyurtmada **Yangi** belgisi bir daqiqa turadi.

Mangal buyurtmasida ham **O'CHIRILDI** va **Berildi** belgilari oddiy buyurtmadagidek ishlaydi.

## 10. Oldindan buyurtmalar

Bron bilan oldindan buyurilgan taomlar (nahor oshi, N kg osh, qozon kabob, set) va ofitsiant "ushlab turish" bilan saqlagan qatorlar
darhol ekranga tushmaydi. Ular alohida **Oldindan buyurtmalar** yorlig'ida **muddat bo'yicha** turadi: eng yaqini birinchi.

Har qatorda: muddat soati (masalan, 14:30), qolgan vaqt (yoki "… o'tdi", kechiksa), xona yoki stol, yuborish raqami, sex, taom va miqdor.
Qolgan vaqt **server soati** bo'yicha hisoblanadi: planshet soati noto'g'ri bo'lsa ham to'g'ri chiqadi.

**Qachon oddiy ekranga o'tadi.** Muddatdan oldin, taom turiga qarab (standart bo'yicha **osh — 120 daqiqa**, **mangal — 30 daqiqa**,
**boshqa sexlar — 30 daqiqa**; bu **Sozlamalar** da o'zgaradi: **Osh: oldindan chiqish**, **Mangal: oldindan chiqish**, **Boshqa
sexlar: oldindan chiqish**). Masalan, osh 14:30 ga buyurilgan bo'lsa, u 12:30 da ekranga chiqadi: qozonni shu vaqtda qo'yish kerak.
Ofitsiant oldinroq yuborsa, qator ham oldinroq chiqadi.

Ekranda hali yuborilmagan qator "**Muddat 14:30 · hali yuborilmagan**" yoki "Oldindan buyurtma · hali yuborilmagan" belgisi bilan turadi.

**Oldindan tayyor qilish.** Qator yonida **Tayyor** tugmasi bor (agar oshxona taomni muddatdan oldin pishirib bo'lgan bo'lsa).
Bosilsa, qator tayyor bo'ladi. Mehmon kelganda ofitsiant uni "Berildi" qiladi. Yuborilmagan qatorni ekranda "tayyor" deb bo'lmaydi:
server rad etadi.

## 11. O'chirilgan taom (O'CHIRILDI) va "Berildi"

**O'CHIRILDI.** Kassir yoki menejer yuborilgan taomni o'chirsa (mehmon voz kechdi, xato kiritildi), buyurtmada:

- qator ustidan chiziladi va qizil **O'CHIRILDI** belgisi chiqadi;
- sababi yoziladi: **Sabab: Mehmon xohlamadi**;
- ish paytida **alohida ovoz** chalinadi (yangi buyurtmanikidan boshqacha);
- belgi **2 daqiqa** turadi, keyin yo'qoladi.

Bu — "**bu taomni pishirmang**" degani. Agar taom allaqachon pishgan bo'lsa, menejer bilan gaplashing: o'chirilgan taom hisobdan ketadi.
Belgi rangdan tashqari yozuv va belgi bilan ham ko'rsatiladi.

**Butun buyurtma bekor qilinsa**, u buyurtmalar ro'yxatidan ketadi, lekin ekranda qizil **O'CHIRILDI** belgisi bilan yana 2 daqiqa turadi: hamma
taomi chizilgan. Oshpazning o'z "tayyor" bosishi bekor qilish deb hisoblanmaydi.

Sexning printeri bo'lsa, unga ham **O'CHIRILDI** oshxona cheki chiqadi. Buyurtma boshqa stolga ko'chirilsa — **STOL O'ZGARDI**, bitta taom ko'chirilsa — **KO'CHIRILDI** oshxona cheki:
taom qaytadan pishirilmaydi, yangi stolga beriladi.

**Berildi.** Ofitsiant taomni mehmonga olib borib "Berildi" bossa, qator ekranda tugatilgan ko'rinishda turadi (**Berildi**, ✓✓).
Bu ofitsiantning ishi: oshxona ekrani uni faqat ko'rsatadi, bosib qaytarib bo'lmaydi. Hamma qatori berilgan buyurtma ekrandan ketadi.

## 12. Qozon paneli

**Qozon** yorlig'i (ruxsati borlarga: oshpaz, menejer, biznes egasi) — osh va boshqa qozonda pishadigan taomlar qoldig'i. Qozonda pishirilib,
porsiyalab sotiladigan taom shu yerda sanaladi. **Bitta qozon — bitta pishirish**: yana osh qo'ydingizmi, **Yangi qozon** oching.
Kassa va ofitsiant buyurtma olganda qoldiq o'zi kamayadi.

Qozon ochganda yozgan soningiz — **taxmin**. Osh qozondan qancha chiqsa, shuncha sotiladi; qozon bo'shaganini siz aytasiz: **Tugadi**.

Panelda filialning ochiq qozonlari: taom nomi, qoldiq (katta raqam) va ochilganda yozilgan son (`12 / 60`), qachon ochilgani va
rangli chiziq: **yashil** — yetarli, **sariq** — 20% dan kam qoldi. Bir taomning ikki qozoni ochiq bo'lsa, ular bitta kartochkada:
tepada jami, ostida har qozonning o'z soni va o'z tugmalari. Panel o'zi yangilanadi (va **Yangilash** tugmasi bor). Aloqa
bo'lmasa: "Server bilan aloqa yo'q. Qoldiq eskirgan bo'lishi mumkin."

**Amallar:**

| Amal | Qachon | Qanday |
|---|---|---|
| **Yangi qozon** | Yangi osh qo'ydingiz (oldingi qozon hali tugamagan bo'lsa ham) | **Yangi qozon** → **Taom**ni tanlang → **Taxminan nechta porsiya chiqadi** → (ixtiyoriy) **Qozon nomi** → **Ochish**. Shu taomning oldingi qozoni bo'lgan bo'lsa, son tayyor turadi va ostida "Oldingi qozondan 90 porsiya chiqqan" deb yoziladi; boshqacha bo'lsa, o'zgartiring |
| **Tugadi** | Qozon bo'shadi | **Tugadi** → «Qozon bo'shadimi? "Osh" sotuvdan olinadi.» → **Tugadi**. Shu taomning boshqa qozoni ochiq bo'lsa: «"Osh" keyingi qozondan sotiladi.» |
| **Sanash** | Qoldiq mos kelmayapti | **Sanash** → **Hozir qolgan miqdor**ni yozing → **Saqlash** |
| **Qayta ochish** | **Tugadi** ni adashib bosdingiz | **Yaqinda yopilgan** ro'yxatida **Qayta ochish**: qozon o'sha paytdagi soni bilan qaytadi. Avvalgi kunning qozoni qayta ochilmaydi, yangisini oching |

**Misollar:**

- **100 yozildi, 90 chiqdi.** Osh tugadi, ekranda esa hali 10 turibdi: **Tugadi** ni bosing. Bo'ldi. Hisobotda 90 porsiya yoziladi,
  keyingi qozon ochilganda son 90 dan boshlanadi.
- **100 yozildi, 104 chiqdi: hech narsa qilinmaydi.** Qoldiq 0 bo'lgach kartochkada "Taxmindagi son sotildi. Qozon bo'shasa, Tugadi ni
  bosing" deb turadi. Kassa va ofitsiant sotaveradi, qozon bo'shaganda **Tugadi** ni bosing. Hisobotda 104 porsiya bo'ladi.
- Qoldiq 0 bo'lganda Telegram menyusi va QR menyu mijozga taomni sotmaydi. Osh hali ko'p bo'lsa, **Sanash** bilan qolganini yozing:
  ular ham yana sotadi.
- Osh haqiqatan sotilmay qolgan yoki buzilgan bo'lsa, u panelda yoki kassada **hisobdan chiqariladi**.

Qozon bo'lmasa: "Qozon bo'yicha sotiladigan taomlar qozon ochilmaguncha menyuda 'tugadi' turadi. 'Yangi qozon' tugmasi bilan oching."
**Shuning uchun har kuni birinchi osh qo'yilganda qozonni ochishni unutmang**, aks holda osh sotilmaydi.

Qozon amallari uchun alohida ruxsat kerak (`batches.manage`: oshpaz, menejer va biznes egasida bor). Ruxsat bo'lmasa, **Qozon** yorlig'i ko'rinmaydi.
Qozonni panelda yoki Mini App'da ham boshqarish mumkin ([panel qo'llanmasi](hamkor-panel.md#6-stop-list-va-qozon)).

## 13. Raqamli buyurtmalar (tez kassa: avval to'lov)

Fast food, kafe, osh markazi va qahvaxonada mijoz avval kassada to'laydi va **raqam** oladi, taom keyin pishadi. Bunday buyurtma
kassada yopilgan bo'lsa ham oshxona ekranida **oddiy buyurtma** bo'lib turadi, raqami tayyor bo'lguncha:

- Buyurtmaning sarlavhasida yirik **№ 17** (raqam). Buyurtma kodi pastki qatorda, unda "To'langan" belgisi.
- Kutish soati to'lov paytida to'xtamaydi: mijoz to'lagan paytdan emas, buyurtma qabul qilinganidan hisoblanadi, raqam tayyor bo'lguncha.
- Taomlarni avvalgidek bosib belgilaysiz (**Hammasi tayyor** ham ishlaydi). **Oxirgi taom tayyor bo'lsa**, raqam o'zi tayyor bo'ladi:
  buyurtma ekrandan ketadi, mijoz ekranida (televizorda) "17 raqam tayyor!" chiqadi va ovoz chalinadi.
- **Raqam 17 tayyor** tugmasi (yig'ish): barcha taomlar tayyor bo'lsa-yu, hali bir sexda belgilanmagan qatorlar qolgan bo'lsa yoki yig'uvchi
  hammasini bir bosishda tayyor qilmoqchi bo'lsa. U qolgan pishayotgan qatorlarni ham tayyor qiladi va raqamni e'lon qiladi.
- Ko'rish ruxsati bor xodimda (masalan, faqat ko'ra oladigan kassir) tugma yo'q: u faqat ko'radi.
- Xato bosilgan bo'lsa, qatorni **Qaytarish** bilan qaytaring: raqam yana "Tayyorlanmoqda" bo'ladi.
- Hamma taomi tayyor, lekin raqami berilmay qolgan to'langan buyurtma oxirgi taom tayyor bo'lganidan **4 soat** o'tgach
  ekrandan o'zi ketadi (mijoz taomni allaqachon olgan bo'ladi). Shunda unutilgan eski buyurtmalar yangi buyurtmalarni ekrandan
  siqib chiqarmaydi. Hali pishirilishi kerak bo'lgan taomi bor buyurtma (tayyor bosilmagan, qaytarilgan yoki keyinroq vaqtga
  qo'yilgan taom) hech qachon o'zi ketmaydi: taomni tayyor qiling yoki kassada raqamni bering. Hali to'lanmagan
  buyurtma bu qoidaga kirmaydi: u avvalgidek tayyor bo'lguncha turadi. Muddatni server sozlamasi o'zgartiradi
  (`ORDERS_KDS_CLOSED_COUNTER_MINUTES`).

[Mijoz ekrani qo'llanmasi](mijoz-ekrani.md): tayyor raqamlar ekranini qanday ulash va sozlash.

## 14. Restoran va kafe: kurslar, og'irlik, mangal vaqti, stol raqami

Bu belgilar faqat biznes egasi tegishli imkoniyatni yoqqan filialda chiqadi (**Kurslar**, **Six tugmalari**, **Og'irlikni keyin kiritish**, **Stolga olib kelish**);
ularsiz oshxona ekrani yuqoridagidek ishlaydi. Ofitsiant va kassir tomoni — [restoran.md](restoran.md).

### Kurslar

Kurs — taomlarning ketma-ketligi: 1-kurs salat, 2-kurs asosiy taom, 3-kurs shirinlik. Ofitsiant keyingi kursni mehmonlar oldingisini yeb
bo'lgach **yuboradi**. Shuning uchun:

- Oshxona ekrani faqat **yuborilgan** taomlarni ko'radi. Hali yuborilmagan kurs (masalan, 2-kurs) buyurtmada **yo'q**: u ofitsiant
  yuborganda paydo bo'ladi. Oldindan pishirmang.
- Kursli buyurtmada qatorlar kurslar bo'yicha guruhlangan. Har kursning sarlavhasi: **1-kurs** belgisi va **0/2 tayyor** (shu kursning nechta
  taomi tayyor). Kurssiz taomlar (darhol yuborilgan) **Kurssiz** sarlavhasi ostida turadi.
- Bir necha marta yuborilgan bo'lsa (**1-yuborish**, **2-yuborish**), qatorlar avval yuborish bo'yicha, uning ichida kurs bo'yicha turadi.

**Kursni tayyor deb belgilash.** Taomlarni bittalab bosib ham belgilash mumkin (4-bo'lim). Buyurtmada **bir nechta kurs** bo'lsa, har kurs
sarlavhasi ostida **2-kurs tayyor** tugmasi chiqadi: u shu kursning qolgan hamma taomini birdan belgilaydi (**Hammasi tayyor** esa buyurtmadagi
hamma kursni). Bitta kurs bo'lsa, alohida tugma yo'q: **Hammasi tayyor** o'sha ish.

Kursning oxirgi taomi tayyor bo'lganda **ofitsiantning telefoniga "2-kurs tayyor — 5-stol" xabari boradi** (oshxona buning uchun boshqa
hech narsa qilmaydi). Kursning taomlari bir necha sexda bo'lsa, xabar **oxirgi sex** tugatganda ketadi: siz faqat o'z sexingiz taomlarini
ko'rasiz va **2-kurs tayyor** o'zingizniki uchun. Xato bosgan bo'lsangiz, taomni qayta bosing yoki **Yaqinda tayyor** dan **Qaytarish**
(4-bo'lim): xabar qaytib ketmaydi, lekin kurs yana tugaganda yangisi boradi.

### Og'irlik kutilmoqda

Baliq yoki go'sht kabi taom **tortilgach** hisoblanadi. Ofitsiant yoki kassir taomni qo'shganda uning og'irligini keyin kiritadi. Shu
paytgacha qatorda sariq **Og'irlik kutilmoqda** belgisi turadi, miqdori ("1.2 kg") esa **taxminiy**.

- Taomni odatdagidek pishiravering va tayyor bo'lganda belgilang: belgi bunga to'sqinlik qilmaydi. Tayyor bo'lgach belgi yo'qoladi.
- Og'irlikni oshxona ekranida kiritib **bo'lmaydi**: uni kassir yoki ofitsiant kiritadi. Tarozida tortilganini ularga ayting. Og'irlik
  kiritilmaguncha mehmonga schyot chiqmaydi, shuning uchun kechiktirmang.

### Mangal vaqti

Biznes egasi taomga mangal vaqtini belgilagan bo'lsa (masalan, 12 daqiqa), qator ostida **taymer** chiqadi: taom oshxonaga **yuborilgandan** boshlab
sanaydi.

| Ko'rinish | Ma'nosi |
|---|---|
| `Mangal 12 daq · 7:42 qoldi` (kulrang, olov belgisi) | Hali vaqt bor |
| Sariq, oxirgi daqiqa | Tez orada olish kerak |
| `Mangal 12 daq · vaqti o'tdi +1:20` (qizil, ogohlantirish belgisi) | Taom kerakli vaqtdan oshdi |

Taymer taom tayyor deb belgilanganda yo'qoladi. U faqat eslatma: buyurtma rangi (**Shoshiling**, **Kechikdi**) avvalgidek buyurtma kutishiga qarab
o'zgaradi. Vaqt belgilanmagan taomda taymer yo'q. Mangal ko'rinishida ([9-bo'lim](#9-mangal-korinishi-six-sanogi)) taymer taom nomi ostida
katta yozuvda chiqadi.

### Stol raqami (kafe)

Kafeda mehmon kassada oldindan to'laydi, taom esa **stolga olib boriladi**. Kassir buyurtmaga stol tablichkasi raqamini yozsa, uning
sarlavhasida raqam yonida **Stol 12** belgisi chiqadi (mangal ko'rinishida buyurtmaning katta sarlavhasi — **Stol 12**). Taomni tayyor qilgach,
yuguruvchi shu raqamli stolga olib boradi.

### Mangal ko'rinishida

Mangal ko'rinishida ham kurs belgisi (**2-kurs**), **Og'irlik kutilmoqda** va taymer qatorda chiqadi. Bir taomning boshqa kursdagi sixlari
**alohida qatorda** turadi (1-kursdagi 6 six va 2-kursdagi 4 six — ikki qator). Bu ko'rinishda kurs tugmasi yo'q: qatorni bosing yoki
**Hammasi tayyor**.

## 15. Fast food: vaqt maqsadi, kombo va yig'ish ekrani

Fast food va qahvaxonada sexlar boshqacha: **Grill**, **Fritur**, **Ichimliklar**, **Barista** va **Yig'ish**. Sex tanlash ekranida
har birining o'z belgisi bor ([8. Sexlar](#8-sexlar)). Biznes egasi sozlashi: [fast-food.md](fast-food.md#10-oshxona-sexlar-vaqt-maqsadi-va-yigish-ekrani).

### Vaqt maqsadi: sariq va qizil taymer

Sexda yoki taomda vaqt maqsadi berilgan bo'lsa, qator tagida taymer turadi:

- **Maqsad 4:00 · 2:10 qoldi** — hammasi vaqtida;
- **sariq** — maqsadning taxminan 80 foizi o'tdi: shoshiling;
- **qizil** va **Kechikdi +1:15** — maqsad o'tdi. Qizil bo'lganda ham taomni oddiy tayyor qilasiz.

Rang bilan birga ikonka va yozuv ham bor, shuning uchun ranglarni ajrata olmasangiz ham ko'rasiz. Maqsadsiz qatorda taymer yo'q.
Vaqt qator oshxonaga kelgan paytdan sanaladi (Telegram buyurtmasida — qabul qilingan paytdan). Tayyor qilingan qator taymeri to'xtaydi.

### Kombo

Kombo (masalan, lavash kombo) buyurtmada bitta taom emas: uning har qismi **o'z sexiga** tushadi. Qismlar tepasida **Kombo: Lavash kombo**
sarlavhasi turadi, shunda bu ichimlik yoki fri qaysi komboniki ekanini bilasiz. Siz faqat o'z sexingiz qismini tayyor qilasiz; kombo
hamma qismi tayyor bo'lganda tayyor hisoblanadi. Qismni alohida o'chirib bo'lmaydi: kombo bir butun o'chiriladi.

### Ichimliklar va barista

Ichimliklar va barista sexida ko'p mayda buyurtmalar bo'ladi, shuning uchun ular **ixcham ro'yxat** bo'lib chiqadi: raqam, ichimlik,
hajm va qo'shimchalar, taymer.

<!-- TEKSHIRILMAGAN: ixcham ko'rinish (barista, ichimliklar) hozir tayyorlanmoqda (stage B, M2): matnlar va tartib tekshirilsin. -->

### Yig'ish ekrani

**Yig'ish** sexini tanlasangiz, ekranda buyurtmalar chiqadi (standart — har biri; biznes egasi "faqat 2 va undan ko'p sexli" ni
tanlagan bo'lsa — faqat shular). Har buyurtmada qaysi sexlar
**tayyor** va qaysilari hali pishayotgani ko'rinadi. Hamma sex tayyor bo'lgach buyurtmani yig'ing (taomlar, ichimlik, sous, paket)
va **Yig'ildi** ni bosing: shundan keyin raqam **tayyor** bo'ladi — tayyor raqamlar ekranida chiqadi, ovoz chalinadi, onlayn mijozga
xabar boradi. Yig'ish uchun ham vaqt maqsadi bo'lishi mumkin (hamma sex tayyor bo'lgandan yig'ilguncha): **Yig'ish: 0:45** va
kechiksa **Kechikdi**.

Xato bosilsa yoki yig'ilgandan keyin sex qatorni qaytarsa, yig'ish bekor bo'ladi va buyurtma yana yig'ishga qaytadi. Bitta sexda
tayyorlanadigan buyurtmalar yig'ish ekraniga tushmaydi: ular avvalgidek oshpaz "tayyor" bossa tayyor bo'ladi.

<!-- TEKSHIRILMAGAN: yig'ish ekrani va "Yig'ildi" tugmasi hozir tayyorlanmoqda (stage B, M2). -->

## 16. Muammolar va yechimlar

| Muammo | Nima qilish kerak |
|---|---|
| Ulash kodi qabul qilinmayapti | Kod 10 daqiqada eskiradi va bir marta ishlaydi. Panelda **Yangi kod** yarating. Kodni to'g'ri yozganingizni tekshiring |
| PIN ekranida ism yo'q | Panelda oshpazga PIN o'rnatilmagan. **Xodimlar** bo'limida o'rnating, planshetda **Yangilash** ni bosing |
| **PIN noto'g'ri** | Qayta tering. 5 marta xato qilsangiz, bir daqiqa kutish kerak |
| Planshet o'zi ulash ekraniga qaytdi | Panelda bu qurilma o'chirilgan. Yangi kod yarating va qayta ulang |
| Linux kompyuterda ekran har ochilganda ulash kodini so'raydi va «Saqlangan ulanishni o'qib bo'lmadi» deb yozadi | Kompyuterda parollar ombori (`gnome-keyring` yoki KWallet) ishlamayapti. Uni o'rnating, kompyuterga oddiy foydalanuvchi sifatida kiring va yangi kod bilan qayta ulang. Android va Windows'da bu muammo yo'q |
| Yangi buyurtma kelmayapti | Tepadagi aloqa belgisini va qizil **Aloqa yo'q** lentasini tekshiring. Wi-Fi'ni tekshiring |
| "Server javobini o'qib bo'lmadi" yoki "N ta buyurtmani o'qib bo'lmadi" | Aloqa bor, lekin ilova eski bo'lishi mumkin. Menejerga ayting: ilovani yangilash kerak. Qolgan buyurtmalar bilan ishlashda davom eting |
| Ovoz yo'q | Karnay belgisi yoqilganini tekshiring (**Ovozni yoqish**), **Sozlamalar** da **Yangi buyurtma ovozi** yoqilganini ko'ring, planshet ovozini balandlating |
| Taom qatorini bosganda belgi qaytyapti | Server rad etdi yoki aloqa uzildi. Taom ostidagi sababni o'qing, aloqa tiklangach qayta bosing |
| Hamma taomni bosdim, buyurtma ekranda qoldi | Zal buyurtmasi stol yopilguncha qoladi. **Buyurtma tayyor** tugmasini bosing |
| Yaqinda tayyor taomni qaytarib bo'lmadi | Buyurtma allaqachon tayyor bo'lib ketgan. Menejerga ayting |
| Buyurtmalar juda kichik yoki juda katta | **Sozlamalar** → **Shrift** |
| Ekran o'chib qolyapti | Planshet yoki kompyuter sozlamalarida uyqu rejimini o'chiring |
| Sex tanlash ekrani chiqmayapti | Filialda ekranda ko'rsatiladigan sex yo'q. Biznes egasi panelda **Kassa sozlamalari** → **Sexlar** da sex qo'shib, **Ekranda** belgisini yoqadi |
| Ekranda kerakli taomlar yo'q | Boshqa sex tanlangan bo'lishi mumkin: **Sex: …** tugmasi. Onlayn buyurtmalar uchun **Umumiy** ham belgilang |
| Taom noto'g'ri sexda chiqyapti | Biznes egasi panelda **Kassa sozlamalari** → **Yo'naltirish** da taomni to'g'ri sexga biriktiradi |
| Oldindan buyurtma kerak vaqtda ekranga chiqmadi | **Sozlamalar** da **Osh/Mangal: oldindan chiqish** vaqtini oshiring. Qatorda "hali yuborilmagan" yozuvi bo'lsa, ofitsiant yubormagan |
| Oldindan buyurtmani "tayyor" deb bo'lmayapti | Qator hali yuborilmagan yoki ekranga o'tmagan. Muddati kelganda bosing |
| Mangalda six soni noto'g'ri | Six soni buyurtmadagi miqdordan olinadi. Ofitsiant yoki kassir buyurtmadagi sonni tekshirsin |
| **Qozon** yorlig'i yo'q | Sizda qozon ruxsati yo'q. Menejerga ayting |
| Qozon qoldig'i noto'g'ri | **Sanash** bilan haqiqiy qoldiqni kiriting |
| Osh menyuda **tugadi** turibdi, lekin bor | Qozon yopilgan yoki ochilmagan. **Yangi qozon** yoki **Qayta ochish** |
| Tepada sariq, qizil yoki ko'k lenta (**To'lov muddati o'tdi**, **Sozlamalar yopiq**, **Oshxona ekrani … tarifda bor**) | Tarif yoki hisob-faktura haqida xabar. Ekran ishlayveradi; biznes egasiga ayting ([lenta haqida](#tarif-va-tolov-lentasi)) |
| Kod yaratilmayapti yoki planshet ulanmayapti: "Oshxona ekrani Asosiy tarifda bor" yoki "tarifdagidan ortiq qurilma ulab bo'lmaydi" | Tarif oshxona ekranini o'z ichiga olmaydi yoki to'lanmagan hisob-faktura sababli limit to'lgan. Biznes egasiga ayting ([1-bo'lim](#1-planshetni-ulash-bir-marta)) |
| Qizil **O'CHIRILDI** belgili buyurtma chiqdi | Buyurtma yoki taom o'chirildi. Pishirmang; pishgan bo'lsa menejerga ayting |
| 2-kurs buyurtmada yo'q | Ofitsiant hali yubormagan: u mehmonlar oldingi kursni yeb bo'lgach yuboradi ([14-bo'lim](#kurslar)) |
| **2-kurs tayyor** tugmasi yo'q | Buyurtmada bitta kurs bor yoki sizda oshxona ruxsati yo'q (ekran faqat ko'rish uchun). Bitta kurs bo'lsa **Hammasi tayyor** ni bosing |
| Qatorda **Og'irlik kutilmoqda** turibdi | Taom hali tortilmagan. Pishirishda davom eting; og'irlikni kassir yoki ofitsiant kiritadi, shuning uchun ularga ayting |
| Taymer ko'rinmayapti | Taomga mangal vaqti belgilanmagan (biznes egasi menyuda **Mangal vaqti**ni yozadi) yoki taom hali yuborilmagan/tayyor |
| Fast foodda taymer yo'q | Sex yoki taomga **Vaqt maqsadi** berilmagan (biznes egasi **Kassa sozlamalari** → **Sexlar** da yozadi) yoki qator hali yuborilmagan |
| Yig'ish ekranida buyurtma yo'q | Filial "faqat 2 va undan ko'p sexli" rejimida va buyurtma bitta sexda pishadi, yoki hamma sex hali tayyor emas |
| Raqam tayyor bo'lmayapti, buyurtma yig'ishda turibdi | **Yig'ildi** bosilmagan. Shoshilinch bo'lsa kassir **Tayyor** ni bosadi |
| Buyurtmada **Stol 12** bor, zalda bunday stol yo'q | Bu kafe stol tablichkasi raqami, zal xaritasidagi stol emas. Taomni shu raqamli tablichkali stolga olib boring |
