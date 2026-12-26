# Qolgan bosqichlar rejasi (ustuvorlik bo'yicha)

Sana: 26.12.2026. Holat: **tartib tasdiqlangan** (egasi, 26.12.2026). Kuryer ilovasi Flutter'da, integratsiyalar ochiq
bo'ladi (egasi qarorlari, 26.12.2026). Har bosqichning o'z savollari o'sha bosqich boshida hal qilinadi. Umumiy bosqichlar: [ROADMAP.md](ROADMAP.md). Pilot va ishga
tushirish: [LAUNCH_PLAN.md](LAUNCH_PLAN.md).

## 1. Tartib nimaga asoslangan

1. **Marketpleys POS'dan oldin pul keltiradi.** RIZQIM kassasi haqiqiy tushum bilan faqat fiskal tasdiqdan keyin
   ishlaydi (o'z virtual kassamiz: 4–6 oy, LAUNCH_PLAN "P rejasi"). Marketpleysga esa to'lov kalitlari va yuridik
   hujjatlar yetadi. Shuning uchun avval marketpleysni kuchaytiradigan ishlar turadi.
2. **Bitta buyurtma ham yo'qolmasin.** Buyurtmani yetkazish (kuryer) va do'konga aniq yetib borishi (integratsiya,
   baland signal) yangi qulayliklardan oldin.
3. **Hech kimni kutmaydigan ish oldin.** Hamkor kaliti, ishga olish yoki yig'ilgan ma'lumot kerak bo'lgan ish o'z sharti
   bajarilganda boshlanadi.

## 2. Umumiy tartib

| Navbat | Ish | Bosqich | Qachon boshlanadi | To'lqin (PR) |
|---|---|---|---|---|
| 0 | Audit tuzatishlari va "bu manzilda do'kon yo'q" | — | Hozir ishlayapti | 1 |
| 1 | Marketpleys piloti va deploy | P | Egasining qadamlari tayyor bo'lishi bilan; kod ishlariga parallel | — |
| 1 | Fiskal yo'l (o'z virtual kassamiz yoki provayder) | P | **Hozir**: eng uzoq kutiladigan ish; parallel | javobga qarab |
| 2 | Kuryer ilovasi: Android, do'konning o'z kuryerlari | 7A | 0-navbat merge bo'lgach | 4–5 |
| 3 | Ochiq integratsiya: umumiy qatlam va Partner API | 5 (1–2) | Kuryerning server qismi tugagach, ilova qismiga parallel | 3–4 |
| 4 | 1 000 do'konlik yuk sinovi, navbatchilik tartibi | L | Sinov serveri olingach; ommaviy ishga tushirishdan oldin **shart** | 1–2 |
| 5 | RIZQIM buyurtmasi Alipos va iiko'ga | 5 (3) | Hamkor kaliti kelganda (navbatni kutmaydi) | 1–2 |
| 6 | Hamkor mobil ilovasi | 8 | Kuryer ilovasidan keyin: kirish, push va yig'ish qismi umumiy | 2–3 |
| 7 | RIZQIM kuryer tarmog'i va iPhone | 7B | RIZQIM kuryer yollashga tayyor bo'lganda | 3–4 |
| 8 | Mijoz mobil ilovasi | 9 | Mini App'da barqaror buyurtma oqimi bo'lgach | 4–5 |
| 9 | Yandex va Uzum buyurtmasi RIZQIM kassasida, boshqa POS'lar | 5 (4–6) | RIZQIM kassasi real tushum bilan ishlay boshlagach va hamkor javobi kelgach | 3–5 |
| 10 | Python servislari: prognoz, kuryer taqsimoti, tavsiyalar | 10 | 6–12 oylik toza ma'lumot yig'ilgach | 2–3 |

## 3. Bosqichlar

### 3.1. Kuryer ilovasi, do'konning o'z kuryerlari (7A)

To'liq loyiha alohida hujjatda bo'ladi (`PHASE7_PLAN.md`, tayyorlanyapti va mustaqil tekshiriladi). Quyidagi bo'linish
dastlabki, o'sha hujjatda aniqlashadi.

| To'lqin | Tarkibi |
|---|---|
| K1 | Server: kuryer smenasi, qabul qilish va rad etish, muddat o'tsa qayta biriktirish, topshirishni tasdiqlash, yetkazib bo'lmagan holatlar |
| K2 | Server: naqd pul (kuryer qo'lidagi summa, kassaga topshirish, farq) va daromad; joylashuvni qabul qilish, kassalarni yukdan himoya qilish |
| K3 | Ilova: kirish, ruxsatlar, smena, buyurtmalar, baland signal, navigatorga o'tish, internetsiz navbat |
| K4 | Ilova: fon joylashuvi, tasdiqlash, naqd pul, daromad va tarix; mijozga kuryerni xaritada ko'rsatish |
| K5 | Haqiqiy telefonlarda sinov, to'liq e2e, qo'llanma, tarqatish |

- **Tugadi deymiz, agar:** ilova yopiq turganda ham yangi buyurtma signali keladi; internet uzilganda birorta amal va
  birorta so'm yo'qolmaydi; naqd pul smena hisobiga mos; pilot do'kon kuryerlari 2 hafta ishlatadi.
- **Egasidan:** Google Play hisobi, Firebase loyihasi, 2–3 ta arzon Android telefon (Xiaomi, Samsung, Tecno), sinovga
  rozi 2–3 kuryer.

### 3.2. Ochiq integratsiya (5-bosqich, 1–2-to'lqin)

Batafsil: [PHASE5_PLAN.md](PHASE5_PLAN.md) (P5-11…P5-23). Hamkor ruxsati kerak emas, soxta hamkor bilan sinaladi.

- **Umumiy qatlam:** ulanishlar, har so'rov jurnali, qayta urinish, menyu bog'lash, stop-list, sog'liq nazorati.
- **Partner API:** ochiq hujjat, sinov muhiti, avtomatik sertifikat testi, egasining filial bo'yicha ruxsati.
- **Tugadi deymiz, agar:** begona dasturchi faqat ochiq hujjat bo'yicha sinov muhitida buyurtmani oxirigacha o'tkaza
  oladi; takror yuborish ikkinchi buyurtma ochmaydi; ruxsat berilmagan do'kon ma'lumoti ko'rinmaydi.
- **Egasidan:** PHASE5_PLAN 13-bo'limidagi qarorlar, `integrations.rizqim.uz` domeni, API shartlarini yurist ko'rishi.
  Alipos, iiko, Yandex va Uzum bilan muzokarani hozirdan boshlash kerak: javob uzoq kutiladi.

### 3.3. Ommaviy ishga tushirishdan oldin (L)

- 1 000 do'konlik yuk sinovi (tushlik va market to'lqini birga), ilovani bir nechta serverda ishlatish.
- Navbatchilik tartibi, zaxiradan tiklash mashqi haqiqiy serverda, pilot xulosalari bo'yicha tuzatishlar.
- **Tugadi deymiz, agar:** yuk ostida kassa sekinlashmaydi; pilot do'konlar 2 hafta jiddiy nosozliksiz ishlaydi.
- **Egasidan:** sinov serveri.

### 3.4. Hamkor mobil ilovasi (8)

Ega va menejer hozir veb-panel, Mini App va Telegram xabaridan foydalanadi. Ilovaning asosiy foydasi: kassasi yo'q
do'konda ham yangi buyurtma **baland signal** bilan keladi va o'tkazib yuborilmaydi.

| To'lqin | Tarkibi |
|---|---|
| H1 | Kirish, buyurtma signali, qabul qilish va rad etish, holat, kuryer biriktirish |
| H2 | Stop-list, ish vaqti va "band" tugmasi, tasdiqlash so'rovlari, kunlik raqamlar |
| H3 | iPhone, sinov, do'konlarga chiqarish |

- **Tugadi deymiz, agar:** qabul qilinmay o'tib ketgan buyurtmalar ulushi pilotdagidan aniq kamayadi.

### 3.5. RIZQIM kuryer tarmog'i va iPhone (7B)

- Kuryer arizasi va tekshiruvi; eng yaqin bo'sh kuryerga taklif; dispetcher ekrani markazda.
- Yetkazish haqi: asosiy narx + km + gavjum vaqt ustamasi (qaror bor); komissiya 10%.
- Kuryer hisobi va to'lovlari, qo'lidagi naqd pul chegarasi.
- **Eng qiyin joyi:** bitta kuryer ko'p do'konga xizmat qiladi, do'konlar ma'lumoti esa bir-biridan ajratilgan qolishi
  shart. Loyihasi `PHASE7_PLAN.md` da.
- **Egasidan:** kuryerlar bilan huquqiy munosabat (yurist), narxlar, birinchi shahar, dispetcher, Apple hisobi.

### 3.6. Mijoz mobil ilovasi (9)

Mini App mijozning hamma asosiy ishini bajaradi, shuning uchun alohida ilova buyurtma oqimi bo'lgandan keyin foyda beradi.

- C1: kirish, katalog, savat, to'lov. C2: buyurtmani kuzatish, kuryer xaritada, push. C3: keshbek, sharhlar, manzillar.
  C4: iPhone. C5: do'konlarga chiqarish.
- Saqlangan karta faqat to'lov provayderi bunga ruxsat bersa qilinadi.
- **Tugadi deymiz, agar:** ilovadagi buyurtma Mini App'dagi bilan bir xil narx va qoidada o'tadi (bitta server hisobi).

### 3.7. Agregator buyurtmalari kassada va boshqa POS'lar (5-bosqich, 4–6-to'lqin)

Yandex Eats va Uzum Tezkor buyurtmasi RIZQIM kassasi va oshxonasiga tushadi; keyin R-Keeper, Clopos, Poster. RIZQIM
kassasi haqiqiy tushum bilan ishlamaguncha foydasi yo'q, shuning uchun fiskal tasdiqdan keyin.

### 3.8. Python servislari (10)

Talab prognozi, kuryer taqsimoti, tavsiyalar. Ma'lumotsiz qilib bo'lmaydi. Hozirgi hisobotlar 1 000 do'kongacha
PostgreSQL'da yetarli (ANALYTICS_PLAN). Buyurtma va pul yo'liga kirmaydi: servis to'xtasa, savdo davom etadi.

## 4. Egasi hozirdan boshlashi kerak bo'lgan ishlar

Bular uzoq kutiladi va keyingi navbatlarni to'xtatib qo'yadi.

| Ish | Nimani ochadi |
|---|---|
| Click, Payme, Paylov shartnomasi va kalitlari; alohida bank hisobvarag'i | Marketpleys piloti |
| Yurist: oferta, maxfiylik siyosati, do'kon shartnomasi | Marketpleys piloti |
| Fiskal xatlar va ariza | Kassani real tushum bilan ishlatish, 9-navbat |
| Google Play hisobi, Firebase loyihasi | Kuryer ilovasi |
| Alipos va iiko'ga murojaat | 5-navbat |
| Sinov serveri | Yuk sinovi, ommaviy ishga tushirish |

## 5. Ish tartibi va muddat

- Har to'lqin: loyiha, parallel agentlar, avval xatoni ko'rsatadigan test, mustaqil tekshiruv, yashil CI, merge.
  Deploy egasida.
- Bir vaqtda ko'pi bilan ikkita yo'nalish, fayllari kesishmasa. Buyurtma va pul kodini bir vaqtda bitta to'lqin
  o'zgartiradi.
- Muddat: 20–24.12.2026 dagi to'lqinlar odatda 2–6 soatda tugadi. Yangi ilovalar bundan og'irroq, shuning uchun bir
  to'lqinga yarim kundan bir kungacha olinadi (taxmin, o'lchov emas). Haqiqiy telefonlarda sinov, ilova do'konlari
  tekshiruvi va hamkor javobi bunga kirmaydi.
- Pilot boshqa narsani ko'rsatsa (masalan, do'konlar birinchi bo'lib iiko so'rasa), tartib shu hujjatda o'zgaradi.
