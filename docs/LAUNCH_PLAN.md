# Ishchi versiyaga chiqish rejasi

Sana: 2026-11-15. Egasi "Baza va masshtab" ishlarini boshlashga rozi bo'ldi (15.11.2026) va ilova ishchi versiyaga
chiqishi kerakligini aytdi. Bu hujjat ketma-ketlikni belgilaydi. Asoslar: [scale/TAHLIL.md](scale/TAHLIL.md) (sinov
natijasi), [research/reports/POS va market masshtab yechimlari.md](research/reports/POS%20va%20market%20masshtab%20yechimlari.md)
(boshqalar qanday yechgani), [ROADMAP.md](ROADMAP.md) (umumiy bosqichlar).

## Maqsad

Ikki marra bor:

1. **Pilot** — 1–3 ta haqiqiy do'kon, haqiqiy tushum bilan ishlaydi.
2. **Ochiq ishga tushirish** — istalgan do'kon ulanadi, market ham, POS ham.

Formatlar bo'yicha funksiyalar tayyor (1–4 va 6-bosqichlar tugagan). Qolgan ish ikki xil: tizimni yuk va nosozlikka
tayyorlash (kod, buni biz qilamiz) va tashqi narsalar (server, fiskal provayder, to'lov shartnomalari, qurilmalar;
bularni egasi beradi).

## Ketma-ketlik

Har to'lqin bitta PR: kod, testlar, ikki mustaqil tekshiruv, yashil CI. Merge faqat egasi aytganda.

| # | To'lqin | Nima qilinadi | Natija qanday o'lchanadi |
|---|---|---|---|
| M1 | **Tez yutuqlar** | Bazaga ulanishlar puli; sinovda tasdiqlangan indekslar; kassa va market uchun alohida PHP guruhlari va market so'rovlariga chegara; Telegram tarqatishni sekinlatish; har so'rovdagi ortiqcha yozuvni olib tashlash | Sinov qayta o'tkaziladi: market to'lqinida kassa javobi, baza protsessori |
| M2 | **Jonli aloqa va kesh** | WebSocket (Reverb) standart yoqiladi; takroriy so'rovlarga "o'zgarmagan bo'lsa bo'sh javob"; Reverb qotib qolsa o'zi sezadi; do'konlar ro'yxati va katalog keshdan beriladi; aloqasi uzilgan do'kon marketda buyurtma olishni o'zi to'xtatadi | Bir do'konning daqiqalik so'rovi (bugun 32), market so'rovlarining bazaga yuki |
| M3 | **Ishonchlilik** | Jurnallar (audit, fiskal, bildirishnoma) oylar bo'yicha bo'linadi; uzluksiz zaxira (istalgan daqiqaga qaytarish); zaxiradan tiklash soat bilan sinaladi; ogohlantirishlar (baza, navbat, Reverb, disk) | Tiklash vaqti; ma'lumot yo'qotish oynasi (maqsad: 5 daqiqadan kam) |
| M4 | **Do'konlar orasidagi himoya** | Har jadvalda do'kon belgisi; avtomatik filtr; baza darajasidagi himoya (RLS); ilova bazaga superfoydalanuvchi sifatida ulanmaydi | Maxsus testlar: bir do'kon boshqasining ma'lumotini ko'ra olmaydi |
| M5 | **Internetsiz rejim va yangilanish** | 24 soatlik qattiq to'xtashni qayta ko'rish; chegirmani internetsiz ruxsat qilish; navbatdagi amallarni imzolash; kassada mahalliy zaxira; ilovalar uchun minimal versiya va yangilanish xabari | Internetsiz ssenariy testlari |
| H | **Egaga hisobotlar** | Har kecha egasining Telegram guruhiga avtomatik kunlik hisobot (tushum, buyurtmalar, o'rtacha chek, kechagi kun bilan solishtirish, eng ko'p sotilganlar, xodimlar, to'lov turlari); hamkor panelida soatlik savdo va eng gavjum soat | Hisobot vaqtida keladi, raqamlar kassa smena hisobotiga mos |
| Q | **Elektron tijorat qonuni (O'RQ-1173, 12.12.2026 dan)** | Do'konga pul alohida bank hisobvarag'iga; oferta, foydalanish shartlari va maxfiylik siyosati, rozilik va 30 kunlik e'lon; do'kon sahifasida sotuvchi ma'lumoti va qaytarish shartlari; sharhlar o'chirilmaydi; tartiblash qoidasi sahifasi; cheklangan mahsulotlar va litsenziya hujjati. Tahlil: [legal/ONLINE_SAVDO_QONUNI_1173.md](legal/ONLINE_SAVDO_QONUNI_1173.md) | Hujjatdagi 12 band yopiladi, yurist tasdiqlaydi |
| P | **Pilotga tayyorlash** | Staging serverga o'rnatish va tekshirish; ilova qismini bir nechta serverda ishlatish tartibi; haqiqiy fiskal drayver; Click/Payme haqiqiy kalitlari; qurilmalarda tekshiruv ro'yxati ([HARDWARE_TEST.md](HARDWARE_TEST.md)); staging'da yuk sinovi | Tekshiruv ro'yxati to'liq yopiladi |
| L | **Ochiq ishga tushirish** | **1 000 do'konlik yuk sinovi staging serverda** (sinov skriptlari bilan, tushlik va market to'lqini birga); pilot xulosalari bo'yicha tuzatishlar; navbatchilik tartibi; hamkorlar uchun qo'llanmalar yangilanadi | Pilot do'konlarda 2 hafta jiddiy nosozliksiz |

M1–M5 va H tashqi narsalarga bog'liq emas, ketma-ket qilinadi. P bosqichi egasidan keladigan narsalarga bog'liq va ular
tayyor bo'lishi bilan M to'lqinlari orasida boshlanishi mumkin.

**Egasining qarorlari (10.12.2026, OPOS bilan solishtirishdan keyin):**
- H to'lqini (kunlik hisobot va soatlik savdo) qilinadi, M5 dan keyin.
- Do'kon, supermarket va ulgurji savdo bizning yo'nalish emas. Faqat ovqatlanish joylari.
- Ombor, kirim, tannarx, inventarizatsiya va retsept (taom sotilganda masalliq ombordan chiqishi): avval tahlil qilinadi, keyin qaror. Tahlil: [INVENTORY_ANALYSIS.md](INVENTORY_ANALYSIS.md).

## Marralar uchun shartlar

**Pilot uchun kerak:** M1, M2, M3 va P. M4 va M5 pilot davomida qilinishi mumkin, chunki pilot do'konlari kam va
tanish.

**Ochiq ishga tushirish uchun kerak:** hammasi, shu jumladan M4. Notanish do'konlar ulanadigan bo'lsa, do'konlar
orasidagi himoya shart.

**Keyinga qoldirilgan:** bazani do'konlar bo'yicha bo'lish va to'liq lokal server. Bo'lishga qaytish belgilari:
M1–M3 dan keyin ham baza protsessori eng band paytda 60 foizdan oshsa, baza 500 GB – 1 TB ga yetsa yoki zaxiradan
tiklash 1–2 soatdan uzoq cho'zilsa. To'liq lokal rejim faqat do'konlar butun kun internetsiz ishlashni talab qilsa.
5-bosqich (integratsiyalar) va 7–10-bosqichlar (kuryer, mobil ilovalar, analitika) pilotdan keyin, bozor talabiga
qarab.

## Egasidan kerak bo'ladiganlar

| Nima | Qaysi marra uchun | Kelmasa nima bo'ladi |
|---|---|---|
| Server (staging va ishchi) va domen | Pilot | **Bor:** ishchi server, domenlar va DNS sozlangan; birinchi deploy 27.11.2026 |
| Fiskal provayder: API hujjati va sinov kalitlari | Pilot | Haqiqiy tushum bilan ishlab bo'lmaydi (VM 393) |
| Click va Payme merchant kalitlari | Pilot | Onlayn to'lov ishlamaydi, faqat naqd va alohida terminal |
| Sinov qurilmalari: Android planshet yoki Sunmi, telefon, printer | Pilot | Qurilma kodi faqat CI'da yig'ilgan, haqiqiy qurilmada sinalmagan |
| Pilot do'kon(lar) | Pilot | — |
| Server qayerda joylashishi (shaxsiy ma'lumotlar qonuni bo'yicha yurist fikri) | Ochiq ishga tushirish | Huquqiy xavf |
| Do'konlar internetsiz butun kun ishlashi shartmi | M5 hajmi | **Javob (19.11.2026): bir necha soat yetarli.** M5 tor doirada qilinadi |
| Har do'konning o'rtacha kunlik buyurtmasi (POS va market alohida) | M3 sig'im hisobi | Taxmin bilan hisoblanadi: 150 POS + 20 market buyurtma |
| RIZQIM yuridik shaxsi uchun elektron tijorat hisob-kitoblari uchun alohida bank hisobvarag'i (O'RQ-1173, 23-m.) | Pilot (market onlayn to'lovi) | Qonunga zid |
| Yurist: oferta, foydalanish shartlari, maxfiylik siyosati, do'kon bilan shartnoma va [legal/ONLINE_SAVDO_QONUNI_1173.md](legal/ONLINE_SAVDO_QONUNI_1173.md) dagi 8 savol | Q to'lqini, pilot | Market ishga tushmaydi |

## Domenlar

Egasi qarori (19.11.2026): asosiy domen **rizqim.uz** (rizqim.com va rizq.im ham olingan, asosiyga yo'naltiriladi).

| Domen | Vazifasi | Holat |
|---|---|---|
| rizqim.uz | Asosiy landing sahifa | Landing va "Hamkor bo'lish" sahifasi tayyor (infra/landing, 21.11.2026), serverga joylash kutilmoqda; egasining logo va dizaynlari: [brand/](brand/README.md) |
| app.rizqim.uz | Telegram Mini App (mijozlar) | Hozir Mini App API bilan bitta manzilda ishlaydi; alohida domenga ko'chirish P to'lqinida |
| api.rizqim.uz | Backend API; jonli aloqa (WebSocket) ham shu yerda | Tayyor, sozlama kerak |
| business.rizqim.uz | Hamkor paneli (restoran egasi va xodimlari) | Tayyor (hujjatlarda `panel.<domen>`) |
| pos.rizqim.uz | POS ilovalarini yuklab olish va yangilanish manzili (ilovalar Android va Windows uchun, brauzerda ishlamaydi) | M5 (yangilanish xabari) bilan birga |
| admin.rizqim.uz | Boshqaruv markazi (RIZQIM jamoasi) | Tayyor |
| links.rizqim.uz | Havolalar (deep links) | Band qilinadi; mobil ilova chiqqanda ishlatiladi |

Sinov serveri uchun xuddi shu to'plam `stg.rizqim.uz` ostida. O'rnatish GitHub orqali (kalit GitHub Secrets'da).
Tayyor (serversiz): edge proksi (`infra/edge`, avtomatik HTTPS, hamma yuqoridagi hostlar), GitHub Actions deploy (`.github/workflows/deploy.yml`, production faqat qo'lda va egasi tasdiqlagandan keyin), orqaga qaytarish, domen bo'yicha `.env` namunalari. Qo'llanma: [SERVER_SETUP.md](SERVER_SETUP.md). Ishchi serverga qo'lda deploy qilingan: 27.11.2026 (PR #65 gacha) va 20.12.2026 (PR #72 gacha). Pilotga tayyorlik: [PILOT_TAYYORLIK.md](PILOT_TAYYORLIK.md).

## Maqsadli hajm

Egasi qarori (15.11.2026): POS taxminan **1 000 ta oshxonaga** o'rnatiladi va ularning hammasi marketda ham ishlaydi.
Bu ixtiyoriy maqsad emas, biznes sharti: 1 000 ga yaqin oshxona ulanmasa loyiha o'zini oqlamaydi. Shuning uchun ochiq
ishga tushirishdan oldin tizim shu hajmda sinab ko'rilgan bo'lishi shart.
Sig'im shu hajmga hisoblanadi. Taxmin (har do'kon kuniga 150 POS va 20 market buyurtma, M1 dan keyingi o'lchangan
xarajatlar asosida; haqiqiy serverda o'lchanmagan):

| Do'konlar | Eng band paytda so'rov/s | PHP yadrolari | Baza yadrolari | Baza o'sishi, yiliga |
|---|---|---|---|---|
| 100 | ~105 | 4-5 | 1-2 | ~75 GB |
| 300 | ~315 | 12-13 | 3-4 | ~225 GB |
| 1 000 | ~1 050 | ~40 | ~11 | ~750 GB |

M2 dan keyin qayta o'lchandi ([scale/RESULTS_M2.md](scale/RESULTS_M2.md), 9-bo'lim; o'sha test mashinasidan taxmin):

| Do'konlar | PHP yadrolari | Baza yadrolari |
|---|---|---|
| 100 | ~2 | ~0,7 |
| 300 | ~6 | ~2 |
| 1 000 | ~19-20 | ~6,5-7 |

Bundan chiqadigan xulosalar: (1) 1 000 do'kon bitta serverga sig'maydi, ilova qismi bir nechta serverda ishlashi kerak
(P bosqichiga qo'shiladi); (2) M2 so'rovlar sonini kamaytiradi, shuning uchun yadrolar soni shu jadvaldagidan kam
bo'lishi kutiladi; (3) M3 (jurnallarni bo'lish va arxivlash) majburiy: jurnallarsiz o'sish yiliga taxminan 315 GB;
(4) bazani bo'lish savoli 1 000 do'konda ikkinchi yilda qayta ko'riladi; (5) M3 jurnallarni cheklaydi (turg'un holatda
taxminan 290 GB), lekin buyurtmalar va ularning qatorlari cheklanmaydi (yiliga taxminan 367 GB): 1 000 do'konda baza
ikkinchi yil oxirida taxminan 1 TB ga yetadi, shuning uchun eski buyurtmalarni arxivlash pilot xulosasida ko'riladi.

## Holat

| To'lqin | Holat |
|---|---|
| M1 Tez yutuqlar | **Tugadi** (PR #24, 15.11.2026). Natija: [scale/RESULTS_M1.md](scale/RESULTS_M1.md) |
| M2 Jonli aloqa va kesh | **Tugadi** (PR #25, 17.11.2026). Natija: [scale/RESULTS_M2.md](scale/RESULTS_M2.md): market yuki 2-3 baravar kam, sokin vaqtda so'rovlar 73 % kam, tushlikda kassa tezligi M1 darajasida va ekranlar 2-5 soniyada yangilanadi |
| M3 Ishonchlilik | **Tugadi** (PR #26, 18.11.2026). Audit, fiskal va bildirishnoma jurnallari oylar bo'yicha bo'lingan va arxivlanadi; uzluksiz zaxira (CI sinovida yo'qotish oynasi ~1 daqiqa), vaqtga qaytarib tiklash, tiklash mashqi; 20 dan ortiq ogohlantirish. Loyiha: [scale/M3_DESIGN.md](scale/M3_DESIGN.md), qo'llanma: [OPERATIONS.md](OPERATIONS.md) 17-21-bo'limlar. Haqiqiy serverda sinash staging bosqichida (P) |
| M4 Do'konlar orasidagi himoya | 1-bosqich bajarildi (PR #27, 18.11.2026): himoya sinovi, teshiklar, baza rollari. 2-bosqich bajarildi (PR #28, 18.11.2026): avtomatik do'kon filtri (88 model), to'lovlarda do'kon belgisi. 3-bosqich bajarildi (PR #29, 19.11.2026): baza darajasidagi himoya 20 ta pul va audit jadvalida, himoya o'chib qolsa tizim ishga tushmaydi va ogohlantirish keladi; yuk ostida baza yuklamasi +3,2 % ([scale/RESULTS_M4.md](scale/RESULTS_M4.md)). Loyiha: [scale/M4_DESIGN.md](scale/M4_DESIGN.md), qo'llanma: [OPERATIONS.md](OPERATIONS.md) 22-24-bo'limlar. Keyinga qoldirilgan: o'qishlarni ham himoya ostiga olish (alohida o'lchov kerak), jadvallar orasidagi "birga o'chirish" bog'lanishlarini "rad etish"ga almashtirish (T5 da bajarildi, 21.12.2026, PR #77). O'qish rejimi T5 da qurildi va o'lchandi: FAIL (to'lov, hisob, yopish so'rovlari +11…+18 %, [scale/RESULTS_M4.md](scale/RESULTS_M4.md) 6-bo'lim), sukut bo'yicha o'chiq; keyingi qadam — issiq so'rovlarning o'qishlarini bitta tranzaksiyaga jamlash |
| M5 Internetsiz rejim va yangilanish | 1-bosqich bajarildi (PR #30, 20.11.2026): 24 soatdan keyin faqat yangi buyurtma to'xtaydi, to'lov va yopish doim ishlaydi; kassa jurnalining buzuq qatori qolgan savdolarni yo'qotmaydi; uzilgan kassa yuborilmagan savdolarni saqlab qoladi; PIN muddati internetsiz tugasa ochiq buyurtmalar yakunlanadi; xodim tasdiqlanmagan to'lov rad etilmaydi. Loyiha: [scale/M5_DESIGN.md](scale/M5_DESIGN.md). 2-bosqich bajarildi (PR #31, 20.11.2026): internetsiz chegirma kassir chegarasigacha (menejer ham), server bir xil hisoblaydi, egaga bitta umumiy xabar, smena hisobotida alohida qator. 3-bosqich bajarildi (PR #32, 20.11.2026): har bir kassaning o'z kaliti, internetsiz navbatdagi amallar zanjir bilan imzolanadi; server imzoni tekshiradi (avval kuzatish, egasi xohlasa do'kon bo'yicha qat'iy rejim, unda ham savdo va to'lov hech qachon tashlanmaydi, faqat chegirma va bekor qilish rad etiladi); RIZQIM ogohlantirishi va egaga zanjir uzilishi xabari. 4-bosqich bajarildi (PR #33, 21.11.2026; egasi qarori: Fable limiti tugagani uchun Opus bilan qilindi): kassa jurnalining ikkinchi nusxasi va undan tiklash, imzolangan navbat fayli, uni hamkor panelida yoki boshqaruv markazida serverga yuklash (kassa nomidan, takrorlanmaydi, uzilgandan keyingi savdo ham yo'qolmaydi), chop etiladigan qisqa hisobot. 5-bosqich bajarildi (PR #34, 21.11.2026): ilova versiyalari ro'yxati (boshqaruv markazi), kassa versiyasini bildiradi, yangilanish xabari (savdo, to'lov va smena hech qachon to'xtamaydi; to'lov paytida va navbat bor paytda "Yangilash" o'chiq), 14 kundan keyin egaga xabar, pos.rizqim.uz yuklab olish sahifasi, imzolangan relizlar uchun avtomatik yig'ish (Android kaliti egasi bilan yaratiladi). 6-bosqich bajarildi (PR #35, 21.11.2026; egasi qarori: Opus bilan): internetsiz 10 ta ssenariy testlari (haqiqiy stend bilan ham), kassa internetsiz qayta yonganda oxirgi xodim 12 soatgacha PIN'siz faqat hisob, to'lov va yopish bilan davom etadi; 12 soatdan keyin ham internet bo'lmasa to'lov va yopish ruxsat, to'lovlar menejer tekshiruviga tushadi (egasi qarori 21.11.2026, variant 2); hisobotlarda "PIN'siz davom etilgan". **M5 TUGADI (21.11.2026).** |
| P Pilotga tayyorlash | Boshlandi (21.11.2026). Reja egasi bilan kelishildi, quyida. Landing va "Hamkor bo'lish" sahifasi tayyor (infra/landing). |
| Tuzatish: taom qoldig'i | **Tugadi** (PR #70, 12.12.2026): qoldiq kiritilmagan taom 999 sotuvdan keyin kassada va marketplace'da rad etilmaydi; qoldiqni panelda kiritish va to'ldirish mumkin, o'zgarishi audit qilinadi |
| Ombor va retsept | Egasi qarori (20.12.2026): tavsiya bo'yicha. Hozir C (buxgalterga Excel eksporti) H to'lqini bilan birga; pilotdan keyin A1 tannarx kartasi, keyin A2 ombor daftari va A3 nazorat. To'liq ombor (B) faqat to'laydigan mijoz so'rasa. Tannarx va ombor hamma tarifda bo'ladi. Pilot hamma formatlarda o'tadi ([INVENTORY_ANALYSIS.md](INVENTORY_ANALYSIS.md)) |
| Q Elektron tijorat qonuni | **Q1 tugadi** (PR #71, 20.12.2026): sharhlar saqlanadi, sotuvchi ma'lumoti va qaytarish shartlari, tartiblash sahifasi. Ishchi serverga qo'yishda sharhlar migratsiyasini odam kam paytda ishga tushirish kerak; qaytarish shartlarining namuna matnini yurist ko'rishi kerak. Qolgani (hisobvaraq, oferta, 30 kunlik e'lon, litsenziya) egasi, bank va yuristni kutadi ([legal/ONLINE_SAVDO_QONUNI_1173.md](legal/ONLINE_SAVDO_QONUNI_1173.md)) |
| H Egaga hisobotlar | **Tugadi** (PR #72, 20.12.2026): kunlik Telegram hisobot 23:30 da egalar chatiga, soatbay savdo, buxgalterga xlsx, hisobot sozlamalari, monitoring. Ishchi serverda `reports` navbati ishchisi va scheduler kerak (OPERATIONS 33). Haqiqiy botda sinov server tayyor bo'lgach. Loyiha: [H_DESIGN.md](H_DESIGN.md); yo'riqnoma: [guides/kunlik-hisobot.md](guides/kunlik-hisobot.md) |
| T Tahlil va qoldiqlar | T1 bajarildi (22.12.2026: savdo tahlili, ilova xatolari, MXIK nusxasi); T2 bajarildi (21.12.2026: Davr akti, PR #74); T3 bajarildi (21.12.2026: kampaniyalar, sayt tashriflari, mavjudlik jurnali, PR #75); T4 bajarildi (21.12.2026: mijozlar, kogortalar, keshbek/promo, voronka, kampaniya hisobotlari, PR #76); T5 bajarildi (21.12.2026: tashqi kalitlar «rad etish»da — PR #77; o'qish rejimi qurildi, o'lchandi va o'chiq, buyurtma raqami 6 belgili — PR #78). Butun T rejasi tugadi. Boshlandi (21.12.2026): [ANALYTICS_PLAN.md](ANALYTICS_PLAN.md) qolgan qadamlari T1–T4 to'lqinlarida, T5 — M4 qoldiqlari. Egasi: to'xtamasdan, yashil PR'ni supervisor o'zi birlashtiradi; deploy ega bilan |
| F OFD marketpleys cheklari | **Bajarildi** (PR 79, 22.12.2026): emulyatorga qarshi qurilgan, sukut bo'yicha o'chiq. Egasining qadamlari (shartnoma, IP, sertifikat, reyestr) — [OPERATIONS.md](OPERATIONS.md) 43-bo'lim |
| U Mayda yaxshilanishlar | **Bajarildi** (PR 80, 22.12.2026): mijozga nasiya eslatmasi Telegram'da (qo'lda, sukut bo'yicha o'chiq), brauzerda ofitsiant (`/waiter`, to'lovsiz), kassada klaviatura tugmalari (to'lov faqat Ctrl+Enter). Tekshiruvda topilgan eski xato tuzatildi: zal buyurtmasi endi faqat kassada yopiladi |
| A1 Tannarx kartasi | **Bajarildi** (PR 81, 22.12.2026): masalliq narxlari jurnali, versiyali retseptlar, taom foydasi jadvali, "narx o'zgarsa" hisobi, foyda hisoboti (retsept qamrovi bilan), buxgalter Excel'ida tannarx ustunlari, kechki Telegram'da ixtiyoriy foyda xabari (sukutda o'chiq, faqat egaga). Tannarxni ega ko'radi, menejer faqat ruxsat bilan |
| A2 Ombor daftari | **Bajarildi** (PR 82, 23.12.2026): filial bo'yicha qoldiq va o'rtacha xarid narxi, o'zgarmas harakatlar jurnali, bozorlikdan kirim (narx sakrashi tekshiruvi, bekor qilish), sotuvda, qozon ochilganda va bekor qilishda avtomatik chiqim, foyda hisobotida haqiqiy xarid narxi ulushi, `stock:rebuild --check`. Qoldiqni oshpaz faqat ruxsat bilan ko'radi, summalar faqat tannarx ruxsati bilan. Kechki foyda xabari endi tannarx ruxsati bor menejerga ham boradi (filialga biriktirilgan bo'lsa, o'z filiali). Deploydan oldin OPERATIONS §44 tekshiruvi |
| A3 Nazorat | **Bajarildi** (PR 83, 23.12.2026): sanoq (xodim qoldiqni ko'rmay sanaydi, ega yoki menejer tasdiqlaydi; sanoqqa qo'li tekkan menejer o'zi tasdiqlay olmaydi), farq hisoboti (retsept bo'yicha va haqiqiy sarf), sababli chiqit va bekor qilingan pishgan taom isrofi, filial bo'yicha "kam qoldi" chegarasi va necha kunga yetishi, kechki Telegram ombor xabari (summasiz; guruhga faqat nom va chegara), retseptsiz sotilgan taomlar ro'yxati. Yangi ruxsatlar `stock.count`, `stock.adjust` |
| R Pilotga tayyorlik | **Bajarildi** (PR 84, 23.12.2026): hamma 14 format uchun bir kunlik e2e (yangi: kafe, qahvaxona, lag'monxona, tamaddixona, somsaxona, kabobxona, baliqxona) va ombor bilan to'liq kun; topilgan ikki xato tuzatildi (sanoqda pishgan taom isrofi ikki marta ayirilishi, "tayyor" buyurtmadan taom o'chirib bo'lmasligi); egasi uchun ishchi serverda bosib chiqish ro'yxati ([PILOT_TAYYORLIK.md](PILOT_TAYYORLIK.md) 4-bo'lim); A1–A3 dan keyingi yuk sinovi ([scale/RESULTS_A.md](scale/RESULTS_A.md)): ombor hisobi kassani sekinlashtirmaydi |
| S Tezlik tuzatishlari | **Bajarildi** (PR 85, 23.12.2026): foyda hisoboti o'z do'koni to'lovlarini indeks bilan o'qiydi va kunlar bo'yicha yig'indini bazada hisoblaydi (30 kun: ~6 baravar tez, raqamlar o'zgarmagan); isrof hisobotiga indeks, ombor daftari indekslari ~20% kichik, bo'sh tekshiruv arzon; ombor va tannarx hisobi alohida `sweep` navbatida (`queue-sweep` xizmati, protsessor chegarasi), navbat yoshi ogohlantirishlari; pishgan taom va qisman pishgan kombo qoldiqqa qaytmaydi. Deployda compose fayllari yangilanadi (OPERATIONS §45) |
| V Mayda qoldiqlar | **Bajarildi** (PR 86, 24.12.2026): internetsiz navbatdagi taom o'chirish va hisob "tayyor" buyurtmada internetli qoidalar bilan ishlaydi (oldin hisob rad etilib, to'lov hisobsiz qolardi); ombor "Harakatlar" sahifasi uchun indeks va chegara (kam ishlatiladigan filial 63 ms dan 0,1 ms ga); kechki hisobotlar navbati soni emas, kutish vaqti bo'yicha baholanadi (50+ do'konda har kecha yolg'on "nosoz" chiqmaydi, to'xtagan ishchi Redis'da ham ushlanadi); OPERATIONS §46 migratsiyalar qulf ro'yxati. Deployda serverdagi `.env` dan `HEALTH_REPORTS_BACKLOG_WARN=50` olib tashlanadi |
| W Haqiqiy Redis bilan testlar | **Bajarildi** (PR 87, 24.12.2026): CI'da `redis:7` xizmati va alohida `tests/Redis` to'plami (21 test): navbat yoshi, to'xtagan kechki hisobotlar, `sweep` ulanishi, takrorlanmaslik qulfi haqiqiy Redis'da tekshiriladi; oldingi ikki Redis xatosini ushlaydi. Oddiy `php artisan test` Redis talab qilmaydi |
| X Audit tuzatishlari va "bu manzilda do'kon yo'q" | **Bajarildi** (PR 88, 27.12.2026): savat summasini server hisoblaydi, to'lov havolasini qayta olish; internetsiz va kechikkan to'lovlar bir marta, to'g'ri smenada; berilmagan taom hisobga kirmaydi; bepul chek va to'lovni qaytarish; buyurtma javoblarida ortiqcha shaxsiy ma'lumot yo'q; taklif, PIN va promokod himoyasi; eng yaqin olib ketish joylari va "Do'kon ochilsa xabar bering". Uchta mustaqil tekshiruv o'tdi. Deployda egasi qiladi: `OPERATIONS.md` dagi yangi sozlamalar |
| K0 Kuryer ilovasi poydevori va mayda kamchiliklar | **Bajarildi** (PR 89, 27.12.2026): kuryer ilovasining server poydevori (`courier_app` bayrog'i ortida, o'chiq) va Android karkasi, dala sinovi APK'si; tuman nomlari har xil yozilganda ham taniladi; pishmasdan oldin to'langan zal buyurtmasi oshxona ekranida qoladi; planshet soati noto'g'ri bo'lsa kassa server vaqti bilan ishlaydi; panelda kassaning hal qilinmagan sinxronlash xatolari; hamkor va mijoz ilovalarining rejalari ([PHASE8_PLAN.md](PHASE8_PLAN.md), [PHASE9_PLAN.md](PHASE9_PLAN.md)). Dala sinovi (K0-T) telefonda o'tkaziladi ([COURIER_FIELD_TEST.md](COURIER_FIELD_TEST.md)) |
| 8-, 9-bosqich asosi: hamkor va mijoz ilovalari | Bajarildi (PR #90): mijoz ilovasi uchun server (telefon bilan kirish, hisobni o'chirish; ikkalasi o'chiq holda), havolalar sahifasi, Mini App platforma qatlami, hamkor ilovasi qobig'i va jiringlashi, kassadagi vaqt va stop-ro'yxat tuzatishlari. Deploy'dan keyin darhol: `customer/miniapp/src/platform/TELEGRAM_QOLDA_TEKSHIRUV.md` dagi 7 tekshiruv |
| 9-bosqich: mijoz ilovasi | Bajarildi (PR #91, 27.12.2026, o'chiq holda): Mini App o'rnatiladigan Android ilova sifatida; telefon raqami yoki Telegram orqali kirish, sessiya telefonning himoyalangan xotirasida, takror bosilganda ham bitta buyurtma, hisobni o'chirish, imzolangan reliz yo'li ([CUSTOMER_APP.md](CUSTOMER_APP.md)). Qolgani: haqiqiy telefonda sinov, Google Play hisobi, xarita manbai, iOS |
| 7-bosqich: kuryer ilovasi (K1) | Bajarildi (PR #92, 28.12.2026, `courier_app` bayrog'i ortida, o'chiq): server (smena, taklif, qabul qilish, topshirish kodi, yetkazib bo'lmadi, qarz), Android ilova, panel va Mini App'da do'kon tomoni; internetsiz ishlash va kirish tugab qolsa smena qoidasi. Yoqish: [OPERATIONS.md](OPERATIONS.md) 49.1. Qolgani: telefonda dala sinovi (K0-T), K2 va K3, 2–3 kuryer bilan pilot |
| 8-bosqich: hamkor ilovasi (H0, H1) | Bajarildi (PR #93, 28.12.2026, `partner_app` bayrog'i ortida, o'chiq): buyurtma signali (telefon, boshqa xodimlar, SMS, markaz), Android ilova (buyurtmalar, qabul, bekor qilish, "Ishda emasman"), panel va Mini App'da "Ko'rdim". Yoqish: [PARTNER_APP.md](PARTNER_APP.md) 2-bo'lim. Qolgani: telefonda jiringlash sinovi (H0-T, Firebase va telefonlar kerak), H2, H3, Google Play |
| 7-bosqich: kuryer puli (K2) | Bajarildi (PR #94, 29.12.2026, `courier_app` bayrog'i ortida, o'chiq): kuryer hisobi va limiti, kassada, panelda, Mini App'da va Telegram'da pul qabul qilish, yo'qolgan ovqat, kuryer daromadi. Yoqish: [OPERATIONS.md](OPERATIONS.md) 49-bo'lim. Qolgani: joylashuv (K3), 2–3 kuryer bilan pilot |
| 8-bosqich: hamkor ilovasi (H2, H3) | Bajarildi (PR #95, 29.12.2026, `partner_app` bayrog'i ortida, o'chiq): stop-ro'yxat, filialni "Band" qilish, kun hisoboti, filial ish vaqti, tekshiruvchi kirishi va reliz yo'li. **Deploy'dan oldin**: [OPERATIONS.md](OPERATIONS.md) 52.1 so'rovi, chunki ish vaqti yozilgan filial endi faqat shu vaqtda buyurtma oladi. Qolgani: telefonda sinov, Google Play, xodimlar ilovasi maxfiylik matni (yurist) |
| 7-bosqich: kuryer joylashuvi (K3) va 9-bosqich: mijoz ilovasining qolgani | Bajarildi (PR #96, 29.12.2026, `courier_gps` bayrog'i va `COURIER_GPS_ENABLED` ortida, o'chiq): kuryerning oxirgi nuqtasi, mijozga xarita, «Hozir» ro'yxati, SMS kod chegaralari, mijoz ilovasi relizi hujjatlari. Yoqish: [OPERATIONS.md](OPERATIONS.md), 49.6. Qolgani: telefonda sinov, Google Play, maxfiylik matni (yurist) |
| L: ish jarayonlarining mantiqiy tekshiruvi (mijoz, kassa, oshxona, kuryer, xodim, RIZQIM) | Bajarildi (PR #97, 29.12.2026): onlayn buyurtma pulining kassadagi yo'li, kechikkan qaytarish, to'lov turini tuzatish, taomni boshqa stolga ko'chirish, ekransiz oshxona markalari, qaytarilmagan pullar «Bugun»da, rol almashgan kun haqi kunma-kun. Joylashdan oldin: [OPERATIONS.md](OPERATIONS.md), 50.1 |
| Redis uzilganda ham savdo to'xtamaydi | Bajarildi (PR #98, 29.12.2026): hisoblagichlar, qulflar va fon vazifalari vaqtincha bazada turadi, Redis qaytganda bir marta qaytariladi. [OPERATIONS.md](OPERATIONS.md), 53 |
| Mayda ma'lum kamchiliklar | Bajarildi (PR #99, 12.2026): "Topshirildi" so'zi, summa butun so'mda, to'y va bron pulini qaytarishda ogohlantirish va javobi kelmagan so'rovni eslab qolish, boshqa stolga o'tgan taom oflaynda, server soati, QR va to'lov qulflari tartibi, 16 soatdan oshgan kuryer smenasi |
| Internetsiz o'chirishda ajratilgan taom | Bajarildi (PR #100, 30.12.2026): boshqa stolga ajratilgan bo'lak endi o'chirilgan taom bilan birga ketmaydi; yangi yilda yiqiladigan ikki sinov tuzatildi |
| D: dizayn silliqlandi (Mini App, panel, admin, kassa, ofitsiant, oshxona, mijoz ekrani) | Bajarildi (PR #101, 30.12.2026): ranglar, logotip va jarayonlar o'sha; telefonda sig'maydigan jadvallar, kesilgan summalar va sababi yozilmagan tugmalar tuzatildi. "Tez kassa"da pul olingach fiskal chek kechiksa ham keyingi mijoz kutmaydi, bo'lingan hisob va qaytim to'g'ri aytiladi; ochiq hisobda qaytarilgan to'lov yana qarz bo'ladi |
| Bo'lib to'lash, qaytim va chekdagi kam uchraydigan beshta xato | Bajarildi (PR #102, 30.12.2026): javobi yo'qolgan to'lov va ikki kassa bo'lib olgan hisobda qaytim to'g'ri aytiladi; ochiq hisobda qaytarilgan qism chekda chiqmaydi va buyurtmani bekor qilishga xalaqit bermaydi; kassa o'zi qulflansa ham talon chiqadi |
| Rad etilgan yoki javobsiz soliq chekidan chiqish yo'llari | Bajarildi (PR #103, 30.12.2026), sukutda o'chiq (`FISCAL_REFUSED_WAYS_OUT`): savdo va smena yopilishi to'xtamaydi, chek keyin qayta yuboriladi yoki boshqa qurilma cheki raqami bilan yopiladi. Yoqishdan oldingi shartlar: [OPERATIONS.md](OPERATIONS.md), 54 |
| Yangi sayt (rizqim.uz) va ochiq narxlar | Bajarildi (PR #104, 30.12.2026): haqiqiy ekranlar, barcha ovqatlanish turlari, ilovalar va POS narxlari. Aloqa telefoni va Telegram egasidan kutilyapti |
| Komissiya faqat taomdan | Bajarildi (PR #104, 30.12.2026): 10% yetkazish haqidan olinmaydi, eski buyurtmalar o'zgarmaydi. [BILLING.md](BILLING.md) |
| Ofitsiant telefoni kassa hisoblanmaydi | Bajarildi (PR #104, 30.12.2026): telefon smena yoki to'lov ishini qilmaguncha qo'shimcha kassa puli olinmaydi |
| Yetkazish, 1-bosqich: restoran o'zi yetkazadi, kilometr narxi, qaytarish turlari | Bajarildi (PR #105, 30.12.2026), `self_delivery` va `delivery_by_distance` bayroqlari ortida, o'chiq: kuryersiz restoranda "Yo'lga chiqdi" ni bosgan xodim yetkazadi, naqd puli smena hisobotida ko'rinadi; yetkazish narxi masofaga qarab; RIZQIM taom yoki yetkazish pulini alohida qaytaradi. Yoqish: [OPERATIONS.md](OPERATIONS.md), 55. Qolgani: bitta restoranda sinov |
| Qozon hayotdagidek | Bajarildi (30.12.2026, PR #106): bir taomdan bir vaqtda bir nechta qozon; son taxminiy va bir marta yoziladi; "Tugadi" qozonni yopadi; kassa 0 da ham sotaveradi, Mini App to'xtaydi; hisobotda faqat chiqqan porsiya |
| Hamma ilovada tushunarli so'zlar | Bajarildi (30.12.2026, PR #106): joy doim "Restoran", bronga oldindan pul "Zaklad", oshpazga chiqadigan qog'oz "Oshxona cheki"; server xabarlari, sayt va qo'llanmalar ham |
| Yetkazish 2-bosqich: RIZQIM kuryerlari | Kod tayyor (30.12.2026, PR #107), **o'chiq** (`FLEET_ENABLED=0`): restoran "RIZQIM" ni tanlasa, qabuldan keyin ~3 daqiqa bitta kuryer qidiriladi, topilmasa restoran o'zi yetkazadi va haq unda qoladi; kuryerga to'liq tarifdan 85 %, RIZQIM ga 15 %; haftalik to'lov ro'yxatini ikki kishi tasdiqlaydi; boshqaruv markazida "Yetkazish" bo'limi. Yoqishdan oldin: Click/Payme shartnomasi, yurist va buxgalter javobi, hudud va kuryerlar ([OPERATIONS.md](OPERATIONS.md) 56, [PHASE8_COURIERS_PLAN.md](PHASE8_COURIERS_PLAN.md)) |
| Yetkazish, 2 va 3-bosqich: RIZQIM kuryerlari, tashqi xizmatlar | Reja tayyor ([PHASE8_COURIERS_PLAN.md](PHASE8_COURIERS_PLAN.md)), 1-bosqich sinovidan keyin |
| Mijoz ilovasining yangi ko'rinishi | Bajarildi (PR #109, 31.12.2026): Mini App va o'rnatiladigan ilovada hamma mijoz ekrani; pastda to'rtta tugma (Bosh sahifa, Buyurtmalar, Savat, Profil), oq fon, to'q sariq asosiy tugma; klaviatura ochilganda asosiy tugma uning ustida turadi; tez ikki marta bosish buyurtma bermaydi va hisobni o'chirmaydi. Xodimlar ekranlari o'zgarmagan |
| Yangi ko'rinish haqiqiy Telegramda | Bajarildi (PR #110, 31.12.2026): egasi iPhone'da ko'rgan kamchiliklar: katta tugmani mijoz ekranlarida endi ilova o'zi chizadi (menyu ustida), qora kartalar qora mavzuda ham qora, sovg'a rasmi butun, keshbek yozuvi aniq, manzilda tuman nomi o'zbekcha |
| Kirish kodi Telegram bot orqali | Bajarildi (PR #109, 31.12.2026): botga ulangan mijozga kod botdan boradi, bot bloklangan yoki Telegram javob bermasa SMS; xabarda "Kodni nusxalash", ilovaga qaytganda kod o'zi yoziladi. Faqat o'rnatiladigan mijoz ilovasida; `CUSTOMER_BOT_CODE_ENABLED` bilan o'chiriladi. Haqiqiy telefonda hali sinalmagan |
| Paketlarning xavfsizlik yangilanishlari | Bajarildi (PR #111, 31.12.2026): server va veb paketlari yangilandi, haftalik tekshiruv qo'shildi, PHP'ning JIT tezlatkichi o'chirildi (server jarayonini yiqitardi) |
| Menyuni rasmdan kiritish | Kod tayyor (PR #112), **o'chiq** (`MENU_PHOTO_ENABLED=0`): qog'oz menyu rasmidan taom, hajm va narxlar ro'yxat bo'lib chiqadi, shubhali qator sariq, bitta tugma bilan menyuga qo'shiladi. Yoqishdan oldin: AI xizmati kaliti va haqiqiy rasmlar bilan `menu-photo:check` ([MENU_PHOTO.md](MENU_PHOTO.md)) |
| Ombor kirimi rasmdan | Kod tayyor (PR #112), **o'chiq** (`STOCK_PHOTO_ENABLED=0`): nakladnoy yoki bozor ro'yxati rasmidan kirim; qop, bog'lam, kilo, narx sakrashi va ikki marta kiritilgan qog'oz so'raladi; ekrandagi miqdor bilan omborga yoziladigani bir xil. Hamkor mobil ilovasida ham «Ombor» bo'limi bor (PR #114), ilova hali telefonlarga chiqarilmagan, haqiqiy telefonda sinalmagan ([STOCK_PHOTO.md](STOCK_PHOTO.md)) |
| Kechagi kun | Bajarildi (PR #112): foyda yoki tushum o'tgan haftaning shu kunidan nega farq qilgani, sabablar yig'indisi farqqa teng; sahifa va kechki Telegram xabari; Hamkor mobil ilovasida ham bor (PR #113), ilova hali telefonlarga chiqarilmagan |
| Cheklarning yangi ko'rinishi | Kod tayyor (PR #115): hisob bitta sodda ko'rinishda, sotuv va oshxona cheklari «Sodda» yoki «To'liq» (kassa sozlamasida tanlanadi), fiskal rejimda sotuv cheki doim to'liq; cheklar rasm bo'lib chiqadi, chizilmasa oddiy harflarda chiqadi. Kassa ilovasining yangi versiyasi bilan qurilmalarga yetadi, **haqiqiy chek printerida sinalmagan** ([HARDWARE_TEST](HARDWARE_TEST.md)) |
| RIZQIM agentlari, 1-bosqich (joylarni ulash) | Kod tayyor, **o'chiq** (`AGENTS_ENABLED=0`): agentlar o'z botidagi Mini App'da joyni yozadi, restoran egasi kod bilan rozilik beradi, ofis tekshiradi, sinov buyurtmadan keyin restoran ochiladi. Yoqishdan oldin: agentlar boti sozlanadi va haqiqiy telefonda sinaladi. Agentlar haqi 2-bosqichda, tashriflar keyingi bosqichda ([AGENTS.md](AGENTS.md)) |
| RIZQIM agentlari, 2-bosqich (agentlar haqi) | Kod tayyor, agentlar bilan birga **o'chiq** (`AGENTS_ENABLED=0`): shartnomalar, haq hisobi, to'lov ro'yxatlari, e'tirozlar. Yoqishdan oldin buxgalter va yurist javobi kerak: soliqlar (foizi, har to'lovdami yoki oylikmi, yaxlitlash, YaTT), akt shakli, qaytarilgan buyurtma va shartnoma tugagandan keyingi haq, kafolat so'zlari, qiymat o'zgarishidan ogohlantirish, shartnomagacha bajarilgan ish, «komissiya» deganda yozilgani yoki undirilgani ([AGENTS.md](AGENTS.md)) |
| L | Navbatda |

## P rejasi (egasi bilan kelishildi, 21.11.2026)

Fiskal tadqiqot ([research/reports](research/reports/), "Fiskal provayder - raqib bo'lmaganlar") ikki narsani ko'rsatdi: raqib bo'lmagan,
reyestrda turg'un va API'si ochiq provayder topilmadi; VM 943 ning 22.10.2026 dan kuchga kirgan 25-band 9-xatboshi (TXKM tartibi) va
161-band "RIZQIM birovning kassasiga chek yuboradi" sxemasini xavfli qiladi. Shuning uchun ikki parallel yo'l:

1. **Marketplace pilot (tezroq).** Telegram Mini App, onlayn to'lov: chekni Click/Payme chiqaradi. Kerak: server va domen, Click/Payme
   haqiqiy kalitlari. Serversiz tayyorlanadi: avtomatik o'rnatish, domenlar va SSL, Click/Payme haqiqiy kalitlarga tayyorgarlik, yuk sinovi
   skriptlari, sinov serveri qo'llanmasi, qurilmalar ro'yxati, qo'llanmalar, Mini App'ni app.rizqim.uz ga ko'chirish, links.rizqim.uz.
2. **POS uchun o'z virtual kassamiz (4-6 oy).** Soliq qo'mitasiga 25-band bo'yicha yozma savol va OFD ("Yangi texnologiyalar") ga ariza
   (egasi jo'natadi, xatlarni biz yozamiz); fiskal modulga ulanish emulyator va sinov serverida; ariza hujjatlari; OFD, Kiberxavfsizlik
   markazi, sertifikat, Soliq qo'mitasi qarori; raqib bo'lmagan TXKM yoki o'zimiz TXKM. Tasdiqgacha POS real tushum bilan ishlatilmaydi
   (sinov va parallel ishlatish, Soliq qo'mitasi javobidan keyin). Soliq qo'mitasi provayder sxemasini ruxsat etsa: vaqtinchalik ko'prik
   (FiscalBox yoki boshqa) bilan POS pilot ertaroq.

Egasi qarori (21.11.2026): Fable limiti tugagani uchun Click/Payme tayyorgarligi, o'z virtual kassamizning texnik ishi va deploy xavfsizlik tekshiruvi Opus bilan qilinadi.

Egasi qarori (21.11.2026, yakuniy): hozircha **faqat ishchi server** (production: 4 yadro, 8 GB, 100 GB NVMe) olinadi, chunki pilotgacha uni faqat egasi o'zi sinaydi. Sinov serveri (stg.rizqim.uz) haqiqiy restoranlar ulanishidan oldin qo'shiladi; sozlamalari tayyor. Deploy faqat qo'lda va tasdiq bilan (sinov serveri kalitlari yo'q ekan, push hech narsani o'rnatmaydi).

Egasi qarori (21.11.2026): Click va Payme bilan birga **Paylov** ham ulanadi (onlayn to'lov va uning fiskal cheki; Paylov hujjatida naqd to'lovni OFD da ro'yxatdan o'tkazish usuli ham bor, rasmiy hujjatdan tasdiqlash kerak).

Egasi qarori (21.11.2026): **UzQR** (dinamik QR, kassada) haqiqiy integratsiyasi kerak: tizimda asos va sinov drayveri bor, haqiqiy drayver bank yoki to'lov tashkiloti tanlangach yoziladi (avval tadqiqot). Paylov tekshiruvi: [research/reports/Paylov tekshiruvi.md](research/reports/Paylov%20tekshiruvi.md) — Mini App onlayn to'lovi uchun mos, kassadagi QR va naqd chek uchun hozircha yo'q.

Serversiz ishlar tartibi: fiskal xatlar -> landing PR -> avtomatik o'rnatish va domenlar -> Click/Payme -> qurilmalar ro'yxati va qo'llanmalar ->
sinov serveri tayyorgarligi -> o'z virtual kassamiz texnik ishi.
