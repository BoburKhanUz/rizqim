# Tannarx va ombor (A1–A3 to'lqinlari): yuk ostidagi sinov natijasi

Sana: 2026-12-23. Sinov skriptlari: `scripts/scale-test/` (yangi qismlar README da). Xom natijalar: `results_a/`
(`compare.txt` = hamma sinov yonma-yon, `plans.txt` = eng og'ir so'rovlarning rejalari).

Belgilar: **o'lchangan** = shu sinovda o'lchab olingan; **taxmin** = o'lchangan raqamdan hisoblab chiqarilgan.

## 1. Qisqa javob (ega uchun)

**Pilot uchun xavf yo'q.** Tannarx va ombor hisobi fonda ishlaydi va kassaga xalaqit bermaydi.

1. **Har 5 daqiqadagi hisob (sweep) kassani sekinlashtirmaydi.** Tushlik payti 33 POS do'kon, 99 kassa ishlab
   turganda 22 do'konning hisobi 1,4–3,3 soniyada tugadi (bir do'konga 0,03–0,09 soniya). Hisob ketayotgan paytdagi
   kassa amallari bilan qolgan paytdagilar orasida farq yo'q: buyurtma ochish p95 114 ms va 114 ms, to'lov p95 174 ms
   va 184 ms (o'lchangan). Ombor qulfini kutish eng ko'pi bilan 1,5 millisoniya; kassa bu qulfni umuman olmaydi.
2. **Ega ekranlari (foyda hisoboti, qoldiq, harakatlar, sanoq farqi, isrof) kassaga ta'sir qilmadi.** 22 ega bir
   vaqtda har 6–14 soniyada bitta sahifa ochganda kassa raqamlari o'zgarmadi. Bitta sekin ekran bor: 30 kunlik foyda
   hisoboti "kunlar bo'yicha" 0,6–0,9 soniyada ochiladi. Qolganlari 0,12 soniyadan tez.
3. **Tungi hisobot** 253 do'konning hammasiga 54 soniyada yuborildi (foyda va ombor xabarlari bilan), xatosiz.
   Bu vaqtning deyarli hammasi ataylab qo'yilgan cheklov (sekundiga 5 ta hisobot); ishning o'zi 21 soniya.
4. **1000 do'konda ham hisobning o'zi sig'adi** (taxmin): 1000 retseptli do'kon uchun har 5 daqiqada 60–90 soniya,
   ya'ni bitta fon ishchisining 20–30 foizi.

**Pilotdan keyin, yuzlab do'kondan oldin rejalashtirish kerak bo'lgan narsalar** (hech biri hozir tuzatilmagan,
6-bo'limda dalillari bilan):

- **Ombor daftari tez o'sadi.** Kuniga ~660 ta taom sotadigan bitta do'kon oyiga 88 ming qator, 37 MB yozadi. 1000 ta
  shunday do'kon: oyiga ~37 GB (taxmin). Bu bazadagi eng katta jadval bo'ladi.
- **Foyda hisoboti "kunlar bo'yicha"** har ochilganda 30 kunning hamma sotilgan qatorini qayta o'qiydi.
- **Isrof ekrani** uchun indeks yo'q: bir oylik hamma ombor harakatini o'qib, natijada 0 qator topadi.
- **Fon ishchisi uzoq to'xtab qolsa**, qayta yonganda to'planib qolgan ishni bitta protsessor yadrosini to'liq band
  qilib bajaradi. Shu 15 soniya ichida kassa 1,9 baravar sekinlashdi (bu mashinada hamma narsa 4 yadroda).

## 2. Nima sinaldi

**Ma'lumot** (L profili, `./run.sh L base gen mint`): 253 do'kon, 33 tasida POS, 279 274 buyurtma, 30 kun, 2 938 MB.
A1–A3 dan oldin shu profil 1 986 MB edi (`RESULTS_M2.md`); farqning 897 MB i ikki yangi jadval. Generatorga qo'shilgani
(`sql/gen.sql`, "costing and stock" bo'limi): har guruhda faqat-POS do'kon ombor yuritadi (`full`, 11 ta), birinchi
gibrid do'konda faqat retsept bor (`recipes`, 11 ta), ikkinchisida retsept yo'q (11 ta).

| Nima | Soni |
|---|---|
| Xomashyo / narx jurnali qatorlari | 904 / 3 901 (qo'lda kiritilgan va kirim narxlari, 35 % ida oyna ichida narx o'zgargan) |
| Retsept / retsept qatorlari | 1 941 / 9 762 (8 variantdan 7 tasida; 10 % ida ikkinchi versiya; chiqit foizi 0 / 20 / 37,5 / 50) |
| Tannarx qatorlari (`order_item_costs`) | 438 634 (costed 85 %, no_recipe 13 %, partial 2 %; narx manbai: ombor o'rtachasi, retsept narxi, aralash) |
| Ombor harakatlari (`stock_movements`) | 1 928 987 (sotuv 1 925 k, kirim 2 969, sanoq tuzatishi 440, chiqit 88) |
| Kirim hujjatlari / sanoqlar | 450 / 22 tasdiqlangan + 11 kutayotgan; chegaralar har `full` do'konda 15 xomashyoga |

Sotilgan taomning tannarxi sotuv narxining 37–42 foizi. FK lar yoqilgan holda yozildi, yetim qator 0.

**Generator mahsulot bilan bir xil yozadimi** (`./run.sh S check`, o'lchangan): `stock:rebuild --check` ikkala
do'konda "41 qoldiq qatori, 0 tasi daftardan farq qiladi". Ikkita do'konning tannarx qatorlari olib tashlanib, haqiqiy
`costing:sweep --from --sync` ishlatildi: 17 965 va 22 427 qatorning **0 tasi yo'q, 0 tasi farqli** (13 ustun
solishtirildi), yangi daftar qatori 0.

**Rejim**: mahsulot qanday chiqarilsa shunday (`m2.sh`): nginx + php-fpm (critical/market/default hovuzlari 4+4+4),
PgBouncer (transaction, hovuz 20), Reverb, navbat ishchisi, heartbeat (`RT=1`, M2b mijozlari: `m2b-L1`). Yangi:
`reports` navbatining **bitta** ishchisi (compose dagi `queue-reports` kabi), alohida baza roli `scale_rep` bilan, shuning
uchun uning so'rovlari va protsessor vaqti alohida ko'rinadi. Telegram: ishchi `api.telegram.org` ga o'zi "ok" deb
javob beradi (hech narsa tashqariga chiqmaydi), shu sabab hisobot foyda va ombor xabarlarigacha to'liq yuradi.

**Sinovlar** (har biri 300 s, tushlik: 99 kassa, 198 ekran):

| Belgi | Nima |
|---|---|
| `A_L1`, `A_L1b` | Faqat tushlik (boshida va oxirida: shovqin chegarasini ko'rish uchun) |
| `A_sweep` | Tushlik + `php artisan costing:sweep` 100- va 250-soniyada (jadvaldagidek, har 5 daqiqada bir marta) |
| `A_sweepx`, `A_sweepx15` | Tushlik + sweep har 45 s / har 15 s (6 va 18 marta) + har `full` do'kon egasi har 20 s da haqiqiy kirim kiritadi (ombor qulfining ikkinchi oluvchisi) |
| `A_catchup` | Tushlik + `costing:sweep --catch-up` (04:17 dagi 35 kunlik tekshiruv) tushlik o'rtasida |
| `A_backlog` | Tushlik + ishchi 2 kun ishlamagandek: 24 198 tannarx qatori o'chirilgan, 60-soniyadagi sweep ularni qayta hisoblaydi |
| `A_owner` | Tushlik + 22 ega panelda: har 6–14 s da bitta sahifa (jami 2,3 so'rov/s) |
| `A_nightly` | Tungi hisobot 253 do'konning hammasiga, retseptli do'konlarda foyda xabari yoqilgan (kassa yuki yo'q) |

**Shovqin haqida ochiq gap.** Mashina 4 yadroli va sinov paytida boshqa ikki agent ham ishlagan. Har o'lchovdan oldin
1 daqiqalik yuk 1,5 dan pastga tushishi kutildi: boshlanishda 0,32–1,45 edi (jadvalda), lekin sinov ichida 2,1 gacha
chiqqan. Shuning uchun sinovlar orasidagi ±15 % farq shovqin; ishonchli taqqos bitta sinov ichidagi "sweep
paytida / sweep yo'q paytda". PHP vaqti php-fpm jurnalidan, Postgres vaqti faqat shu bazaning jarayonlaridan olindi
(begona yuk aralashmaydi). `A_L1` va `A_sweep` da shu ikkinchi o'lchov hali yo'q edi.

## 3. Kassa: sweep bilan va sweepsiz (o'lchangan)

ms, p50 / p95 / p99. Har sinovda 272–282 buyurtma, kassa yoki POS javoblarida xato 0.

| Sinov | Boshlanishdagi yuk | Buyurtma ochish (`POST /pos/orders`) | To'lov (`POST /pos/bills/:id/payments`) | Zal (`GET /pos/floor`) |
|---|---|---|---|---|
| `A_L1` faqat tushlik | 0,71 | 90 / 137 / 191 | 149 / 219 / 270 | 27 / 43 / 80 |
| `A_L1b` faqat tushlik (oxirida) | 1,45 | 73 / 127 / 180 | 121 / 206 / 277 | 22 / 37 / 73 |
| `A_sweep` 2 ta sweep | 1,18 | 87 / 149 / 186 | 143 / 245 / 315 | 24 / 54 / 136 |
| `A_sweepx` 6 ta sweep + kirimlar | 0,41 | 86 / 123 / 170 | 137 / 191 / 241 | 25 / 39 / 69 |
| `A_sweepx15` 18 ta sweep + kirimlar | 0,32 | 86 / 114 / 140 | 138 / 184 / 206 | 25 / 38 / 87 |
| `A_catchup` | 1,00 | 84 / 141 / 188 | 136 / 205 / 288 | 25 / 42 / 95 |
| `A_backlog` | 0,92 | 84 / 160 / 295 | 130 / 236 / 341 | 24 / 57 / 104 |
| `A_owner` | 1,34 | 87 / 144 / 235 | 134 / 199 / 342 | 25 / 43 / 103 |
| M2b (2026-11, sweepsiz, bo'sh mashina) | 0,09–0,29 | 83 / 116 / 131 va 92 / 135 / 178 | 128 / 171 / 196 va 130 / 193 / 238 | p95 36 va 42 |

Eng ko'p sweep bo'lgan sinov (`A_sweepx15`) eng tez chiqdi, ya'ni sinovlar orasidagi farq sweepdan emas, mashina
yukidan. M2b ga nisbatan buyurtma p95 0…+18 %, to'lov p95 +7…+28 %: band mashinada o'lchangan, A to'lqinlariga
bog'lab bo'lmaydi (kassa so'rovidagi SQL soni o'smagan: so'rovga 30,2, M2b da 31,5–32,7).

**Bitta sinov ichida** (kassaning hamma yozuv amallari; sweep oynasi = buyruq boshlanishidan oxirgi do'kon tugaguncha):

| Sinov | Sweep paytida: n, p50 / p95 / p99 | Sweep yo'q paytda: n, p50 / p95 / p99 |
|---|---|---|
| `A_sweepx15` hamma yozuvlar | 146: 73 / 154 / 174 | 1 504: 70 / 148 / 178 |
| `A_sweepx15` buyurtma ochish | 25: 91 / 114 / 145 | 250: 86 / 114 / 137 |
| `A_sweepx15` to'lov | 22: 145 / 174 / 197 | 253: 138 / 184 / 206 |
| `A_sweepx` hamma yozuvlar | 54: 75 / 173 / 196 | 1 578: 70 / 152 / 189 |
| `A_backlog` hamma yozuvlar | 168: **122 / 269 / 355** | 1 524: 66 / 148 / 217 |
| `A_backlog` buyurtma ochish | 26: **156 / 296 / 306** | 256: 82 / 122 / 170 |
| `A_backlog` to'lov | 29: **202 / 355 / 378** | 253: 128 / 222 / 255 |

Oddiy sweepda farq yo'q (`A_sweep` va `A_catchup` da oyna 2,5–3,2 s, unga 18–21 so'rov tushgan: xulosa uchun kam).
`A_backlog` da farq bor, lekin qulfdan emas: 200 ms li namunalarda qulf kutayotgan ulanish 0 ta. Sabab protsessor:
ishchi 15 soniya davomida bitta yadroni to'liq band qildi (14,3 s ishning 10,9 s i PHP, 3,4 s i SQL).

## 4. Sweepning o'zi (o'lchangan)

| | Oddiy sweep (yangi sotuvlar) | `--catch-up` (35 kun) | To'planib qolgan ish (`A_backlog`) |
|---|---|---|---|
| 22 do'kon, bitta ishchi: jami | 1,4–3,3 s | 3,2 s | 14,9 s (24 198 qator, 1 620 qator/s) |
| Bir do'konga: p50 / p95 / eng ko'p | 33–93 / 75–109 / 185 ms | 90 / 106 / 153 ms | 647 / – / 992 ms |
| Bir do'konga SQL soni | 58 (yangi qator bo'lsa), 36 (bo'lmasa) | 53 | 106–135 |
| Bir do'konga SQL vaqti | 13–20 ms (baza hisobida), 27–49 ms (ishchi hisobida) | 65 ms | 155 ms |
| `costing:sweep` buyrug'ining o'zi | 0,33–0,48 s | 0,34 s | 0,47 s |
| Ishchi protsessori, 22 do'konga | PHP 0,4–1,0 s + Postgres 0,5–0,8 s | PHP 0,7 s + Postgres 1,1 s | PHP ~11 s + Postgres ~4 s |

- **Ombor qulfi** (`stock_ledger:<do'kon>`): 44 / 106 / 147 marta olindi (`A_sweep` / `A_sweepx` / `A_sweepx15`), eng
  uzun kutish 0,55 / 0,38 / 1,53 ms. 200 ms li 2 100–2 200 namunaning birortasida qulf kutayotgan ulanish yo'q.
- **Sweep paytidagi kirimlar** (`POST /owner/stock/receipts`): 161 va 168 ta, hammasi 201, p95 62 va 49 ms,
  409 `stock_busy` 0 ta.
- Yozilgani: `A_sweep` da 1 605 tannarx qatori va 7 185 ombor harakati (bitta sotilgan qatorga 4,4 harakat).
- **1000 do'kon** (taxmin): hammasi retseptli bo'lsa, har 5 daqiqada 60–90 s ish, bazada 13–20 s. Bitta ishchi
  ~3 000 do'kongacha yetadi. `--catch-up` tunda ~90 s.

Ishchining eng og'ir so'rovlari (`A_sweep`, 44 ish; to'liq ro'yxat `results_a/A_sweep_L.pgss.txt`):

| So'rov | Chaqiruv | O'rtacha | Bufer / chaqiruv | Izoh |
|---|---|---|---|---|
| To'langan hisoblarning hali hisoblanmagan qatorlari (`order_bills` → `order_bill_items` → `order_items`) | 44 | 5,6–6,3 ms | 18 500–22 700 | Har safar oxirgi 3–4 kunning hamma sotilgan qatorini qayta ko'radi |
| Onlayn buyurtmalarning hisoblanmagan qatorlari | 44 | 3,4 ms | 1 313 | 0 qator qaytardi |
| Variantlar ro'yxati | 44 | 0,95 ms | 209 | |
| `stock_movements` ga yozish (200–380 qator birdan) | do'konga 1 | 8–10 ms | ~11 000 | 7 ta indeks |

## 5. Ega ekranlari va tungi hisobot (o'lchangan)

**Ega ekranlari** (`A_owner`: 22 ega, 687 so'rov, xato 0; ms):

| Ekran | p50 / p95 / p99 |
|---|---|
| Foyda hisoboti, kunlar bo'yicha, 30 kun | **622 / 878 / 1 042** |
| Foyda hisoboti, taomlar bo'yicha, 30 kun | 222 / 322 / 366 |
| Foyda hisoboti, kategoriyalar bo'yicha, 7 kun | 59 / 82 / 97 |
| Isrof, 30 kun | 70 / 116 / 192 |
| Sanoq farqi (variance) | 59 / 79 / 105 |
| Tannarx jadvali | 47 / 69 / 76 |
| Qoldiqlar; kam qolganlar | 37 / 53 / 60; 40 / 54 / 95 |
| Harakatlar (oxirgi; 7 kun sotuv; bitta xomashyo) | 31 / 79 / 116; 37 / 53 / 71; 34 / 46 / 75 |
| Retseptsiz sotilganlar; kirimlar; chiqitlar; sanoqlar | p95 49; 48; 45; 27 |

Narxi: bir sahifaga o'rtacha 43 ms PHP va 45 ms baza vaqti (default hovuzi 31,0 s, bazada +30,7 s, 300 s da). Kassa
raqamlari shovqin ichida (3-bo'lim). Ega so'rovlari `default` hovuzida, kassa `critical` da: bir-birini kutmaydi.
1000 do'kon (taxmin): bir vaqtda 66 ega shu tezlikda ishlasa ~0,6 yadro.

**Tungi hisobot** (`A_nightly`: `reports:dispatch-daily` → `SendOwnerDailyReport`, bitta ishchi):

| | |
|---|---|
| Navbatga qo'yish (253 do'kon) | 1,2 s |
| Hammasi yuborilguncha | **54,2 s** (sekundiga 5 ta cheklovi: 50,6 s); 253 tasi `sent`, xato 0, 286 Telegram xabari |
| Ishning o'zi (yig'indi) | 20,9 s; ishchi PHP 11,7 s; Postgres 8,3 s; 21 847 SQL |
| Faqat-market do'kon (220) | 22 ms, 38 SQL |
| POS, retseptsiz (11) | p50 296 ms, eng ko'p 415 ms, 223–315 SQL |
| Faqat retsept (11): hisobot + foyda xabari | p50 607 ms, eng ko'p 956 ms, 478 SQL |
| To'liq ombor (11): hisobot + foyda + ombor xabari | p50 447 ms, eng ko'p 550 ms, 393–485 SQL |

1000 do'kon (taxmin): shu aralashmada ish ~83 s, cheklov bilan ~3,5 daqiqa. Hammasi retseptli POS bo'lsa 8–10 daqiqa;
shu vaqt ichida 5 daqiqalik sweep ishlari o'sha navbatda kutadi (kechikadi, yo'qolmaydi). Sinovda Telegram darhol
javob beradi; haqiqiysi har xabarga 0,1–0,3 s qo'shadi (1000 do'konda yana 2–6 daqiqa ishchi vaqti, taxmin).

## 6. Tavsiya qilinadigan tuzatishlar (dalil bilan)

Holat (S to'lqini, 2027-01): 1, 2, 3 (so'rov shakli bilan; yig'ma jadvalsiz), 4a, 5, 6 va 7 (bo'sh tekshiruv arzonlashtirildi) bajarildi; 4b (bo'laklash) reja sifatida [STOCK.md](../STOCK.md) §16 da.

| # | Nima | Dalil (o'lchangan) | Qachon |
|---|---|---|---|
| 1 | **Isrof ekrani uchun indeks**: `stock_movements (store_id, branch_id, occurred_at) WHERE kind = 'waste'` | So'rov `kind='waste' and source_type='order_item'` ni `stock_movements_occurred_index` bo'yicha o'qiydi: 99 969 qator tashlab yuboriladi, 0 qaytadi, 75 389 bufer; o'rtacha 45 ms, eng ko'p 123 ms (`plans.txt`) | Pilotgacha qilsa arziydi (kichik) |
| 2 | **Foyda hisobotining onlayn qismida `payments` to'liq o'qiladi**: `NOT EXISTS (payments ...)` ga do'kon sharti (`payments.store_id`) qo'shish yoki `order_id` indeksidan yurgizish | `Seq Scan on payments`: 153 657 qator o'qiladi, 130 893 tasi tashlanadi, har chaqiruvda 6 264 bufer; chegirma yig'indisi so'rovi 16 ms × har ko'rishda 3 marta, taomlar so'rovi 44–85 ms. Bu **hamma do'konlarning** to'lovlari bilan o'sadi (bitta do'konniki bilan emas) | 100+ do'kondan oldin |
| 3 | **Foyda hisoboti "kunlar bo'yicha"**: kunlik yig'ma jadval (do'kon, filial, kun, variant; sweep yozadi) yoki yopilgan kunlarni keshlash | Smenalar bo'yicha so'rov 30 kunga 27 698 qatorni 252 000 bufer bilan o'qiydi, 130–300 ms, 2 ta parallel yordamchi bilan (bitta hisobot 3 yadro oladi); ekran p50 622 / p95 878 ms | 100+ do'kondan oldin |
| 4 | **Ombor daftari o'sishi**: (a) indekslarni ko'rib chiqish: indekslar 550 MB, jadvalning o'zi 260 MB; `stock_movements_history_index` (160 MB) hamma sinovda 4 marta ishlatilgan, `..._occurred_index` (142 MB) bilan deyarli bir xil ustunlar; (b) oylik bo'laklash (partition) yoki arxiv qoidasi | 22 do'kon × 30 kun = 1 928 987 qator, 810 MB: do'konga oyiga 87 700 qator, 36,8 MB (kuniga ~660 sotilgan qator, qatoriga 4,4 harakat). 1000 do'kon: ~37 GB/oy (taxmin). Tannarx jadvali: do'konga oyiga 4,2 MB | Pilotda kuzatish; 100+ do'kondan oldin qaror |
| 5 | **Fon ishchisiga protsessor chegarasi** (`queue-reports`: `cpus: 1` yoki past ustuvorlik) va `reports` navbati yoshi bo'yicha ogohlantirish | `A_backlog`: 24 198 qator 14,9 s da, PHP bilan cheklangan (qatoriga ~0,45 ms PHP); shu paytda kassa p50 66 → 122 ms, buyurtma p95 122 → 296 ms; qulf kutish 0. 1000 do'konda 1 soatlik to'xtashdan keyin ~150 000 qator ≈ 95 s (taxmin) | Pilotgacha (sozlama) |
| 6 | **Jadvalni yoyish**: tungi hisobot va sweep bitta `reports` navbatida, bitta ishchida. Yuzlab POS do'konda sweep uchun alohida navbat yoki ikkinchi ishchi | Retseptli do'kon hisoboti 0,45–0,96 s; 1000 tasi 8–10 daqiqa (taxmin), shu paytda sweep kutadi | 300+ do'konda |
| 7 | **Sweep nomzodlar so'rovi** har 5 daqiqada oxirgi 3–4 kunning hamma sotilgan qatorini qayta ko'radi; yangi to'lov bo'lmagan do'konni arzon tekshiruv bilan o'tkazib yuborish mumkin | 18 500–22 700 bufer, 5,6–6,3 ms har do'konga; yangi qator bo'lmasa ham 36 SQL, 33 ms. 1000 do'konda har 5 daqiqada ~6 s baza vaqti (taxmin): hozircha arzon | Shoshilinch emas |

Batch hajmini (500 qator, 40 tur) o'zgartirish kerak emas: `A_backlog` da do'konga 1 100 qator 0,65 s da, bitta
tranzaksiya 10 ms atrofida yozdi, qulf 1 ms dan kam ushlab turildi.

## 7. Hukm

- **Pilot (5–20 do'kon)**: xavf yo'q. Sweep, ega ekranlari va tungi hisobot kassaga o'lchanadigan ta'sir qilmadi;
  xato, 409 yoki qulf kutish 0. 1- va 5-tuzatish kichik va pilotgacha qilsa arziydi.
- **1000 do'kon**: hisobning o'zi bitta ishchiga sig'adi (taxmin). Xavf boshqa joyda: ombor daftarining hajmi
  (4-tuzatish), umumiy `payments` jadvalini o'qiydigan hisobot so'rovi (2) va 30 kunlik foyda hisoboti (3). Uchalasi
  ham bitta baza ichida tuzatiladi.

## 8. Sinovning chegaralari

- Mashina band edi (2-bo'lim): mutlaq raqamlar ±15 % shovqinli, nisbiy xulosalar bitta sinov ichidagi taqqosdan.
- Bitta `reports` ishchisi, compose dagidek. Telegram o'rnida darhol javob beradigan tiqin.
- Haydovchi taom bekor qilmaydi va qozon ochmaydi: sweepning "qaytarish" va "tayyorlangan taom bekor qilindi"
  qismlari bo'sh o'tdi (generator ham ularni yozmaydi).
- Bir do'konda 41 xomashyo, kuniga ~660 sotilgan qator: gavjum oshxona. Kichik do'konda hamma raqam kichikroq.
- Har sinov ~1 700 buyurtma qo'shadi va ular oshxona taxtasida qoladi (M2 dan ma'lum artefakt); baza sinovlar orasida
  qayta yaratilmadi, shuning uchun `A_L1` va `A_L1b` boshida va oxirida o'lchandi.
- Kichik o'lchamdagi (S) tekshiruv: uchala yangi qism ishladi, natijalar saqlanmagan.

## 9. Qayta o'tkazish

```
cd scripts/scale-test
DB_DATABASE=scale_a ./run.sh L base gen mint
DB_DATABASE=scale_a ./run.sh L check
export DB_DATABASE=scale_a RT=1 LOAD_MAX=1.5 LOAD_WAIT_S=1200
./m2.sh A_L1 a-L1; SWEEP_AT=100,250 ./m2.sh A_sweep a-sweep; ./m2.sh A_owner a-owner
./m2.sh A_sweepx a-sweep-x; SWEEP_EVERY=15 ./m2.sh A_sweepx15 a-sweep-x
./m2.sh A_catchup a-catchup; ./m2.sh A_backlog a-backlog; ./m2.sh A_nightly a-nightly
./server.sh stop; ./pgbouncer.sh stop; ./server.sh drop-rt-role; rm -rf cache
```

## 10. «Harakatlar» sahifasi uchun indeks (V to'lqini, o'lchangan)

Sana: 2026-12-24, M o'lcham (`scale_v2`: 507 840 daftar qatori, 6 ta ombor yuritadigan do'kon). Xom rejalar
(`EXPLAIN (ANALYZE, BUFFERS)`, oldin va keyin): `results_v/harakatlar_before.txt`, `results_v/harakatlar_after.txt`.

**So'rov** (`GET /owner/stock/movements`, `StockView::movements`): `WHERE store_id = ? AND branch_id = ?
[AND id < kursor] ORDER BY id DESC LIMIT 51`. Sahifa har doim **bitta filialniki** («hamma filial» ko'rinishi yo'q).
Filtrsiz holatda uning o'z indeksi yo'q edi: PostgreSQL birlamchi kalitni orqadan o'qib, **boshqa hamma do'konning**
qatorlarini tashlab borardi.

**Qaror: indeks qo'shildi** — `stock_movements_branch_history_index (store_id, branch_id, id)`
(`2027_01_04_100100_add_branch_history_index_to_stock_movements`, `CONCURRENTLY`). Quyidagi jadval `(branch_id, id)`
shaklida o'lchangan; yakuniy shaklga `store_id` chegara so'rovi uchun qo'shildi (pastda «Chegara»), filial sahifasining
o'zi ikkala shaklda bir xil o'qiladi (300 filial, 1-sahifa: 56 bufer, 0,08–0,1 ms).

| Holat | Oldin | Keyin |
|---|---|---|
| Daftar 300 filialga yoyilgan (har biri 0,33 %), 1-sahifa | 1,79 ms, 348 bufer, 15 092 qator tashlandi | 0,31 ms, 57 bufer, 0 tashlandi (**6×**) |
| O'sha, chuqur sahifa (kursor o'rtada) | 3,72 ms, 357 bufer, 15 249 tashlandi | 0,22 ms, 54 bufer (**17×**) |
| O'sha, `kind=sale` | 2,00 ms, 348 bufer | 0,05 ms, 54 bufer (**44×**) |
| O'sha, oxirgi 7 kun | 0,82 ms, 401 bufer (bitmap + saralash) | 0,08 ms, 54 bufer (**10×**, saralash yo'q) |
| Gavjum do'konning **jim ikkinchi filiali** (2 000 eski qator), 1-sahifa | 42,1 ms, 11 600 bufer, **507 840 qator tashlandi** (butun daftar) | 0,035 ms, 4 bufer (**1 200×**) |
| O'sha, HTTP (60 so'rov) | p50 110 / p95 172 ms | p50 57 / p95 80 ms |
| Sinov to'plamining o'zi: eng oxirgi do'kon (ulushi 20 %), 1-sahifa va chuqur sahifa | 0,07–0,08 ms, 6–7 bufer | o'zgarmadi (birlamchi kalit yetarli) |
| Sinov to'plami: eng **birinchi** do'kon (ulushi 15,6 %, qatorlari eng eski), 1-sahifa | 32,5 ms, 7 557 bufer, 331 136 tashlandi | **o'zgarmadi**: 38,2 ms (pastga qarang) |
| O'sha, 20 kun oldingi bitta kun | 60,2 ms, 10 118 bufer | 17,5 ms, 2 120 bufer (3,4×) |
| Bir turdagi (`kind=in`) va bitta xomashyo sahifalari | 0,04 / 0,12 ms | o'zgarmadi (o'z indekslari) |

- **Nega kerak.** Indekssiz sahifa narxi ombor yuritadigan do'konlar soniga to'g'ri proporsional (51 × filiallar soni
  qator o'qiladi: 300 filialda 15 000, 1000 filialda ~51 000, taxmin), bir muddat harakati bo'lmagan filial esa
  o'zidan keyin yozilgan **hamma** qatorni to'laydi (butun daftar: M da 42 ms, 100 mln qatorda sekundlar, taxmin).
- **Narxi.** Har daftar qatoriga yana bitta indeks yozuvi: M da 15 MB (jadval 69 MB, qolgan indekslar 117 MB, +13 %).
  50 000 qatorli ommaviy yozuv 8 indeks bilan 0,79–0,89 s, 7 indeks bilan 0,58–0,82 s (shovqinli; qatoriga ~0,003 ms).
  Sotuv yo'li daftarga yozmaydi (sweep yozadi).
- **Ortiqcha indeks yo'q.** `(store_id, branch_id, posted_at)` ni sweep va «kam qoldi» o'qiydi (birinchi yozuv vaqti),
  `..._other_kinds_index` kam uchraydigan turlar sahifasi uchun qoladi (yangi indeks ularni topish uchun filialning hamma
  sotuvini o'qir edi), birlamchi kalit — kalit. Hech biri o'chirilmadi.
- **Narxi (yakuniy shakl).** `(store_id, branch_id, id)` yangi qurilganda 0,5 mln qatorga 19 MB (`(branch_id, id)` 15 MB edi).

**Chegara: katta ulushli jim filial (V to'lqini, davomi).** Filialning ulushi katta (bir necha foizdan ko'p) **va**
qatorlari eski bo'lsa (katta do'kon ombor yuritishni to'xtatgan; sinov to'plamining birinchi do'koni shunday),
rejalashtiruvchi indeks bo'lsa ham birlamchi kalitni tanlaydi (qatorlar bir tekis yoyilgan deb hisoblaydi) va boshqalar
keyin yozgan hamma qatordan o'tadi. Tuzatish: `StockView::movements` har sahifani filialning eng yangi `id` si bilan
chegaralaydi — `AND id <= (SELECT max(id) FROM stock_movements WHERE store_id = ? AND branch_id = ?)`. Bu hech bir
qatorni olib tashlamaydi (filialda undan yangi qator yo'q; bo'sh filialda `max` = NULL, natija avvalgidek bo'sh);
birlamchi kalit bo'yicha yurish filialning o'z eng yangi qatoridan boshlanadi.

O'lchov: 500 000 qatorli ikki sun'iy daftar (`stock_movements` ustun va indekslari bilan): `sim6` (jim filial eng eski
80 000 qator = 16 %, qolgani 5 filial) va `sim300` (jim filial 20 000 eski qator = 4 %, qolgani 300 filial). Xom rejalar:
`results_v/harakatlar_bound_before.txt`, `results_v/harakatlar_bound_after.txt`.

| Holat | Chegarasiz | Chegara bilan |
|---|---|---|
| `sim6` jim filial (16 %), 1-sahifa | 63,5 ms, 9 186 bufer | 0,13 ms, 12 bufer |
| O'sha, `kind=sale` | 36,3 ms, 9 186 bufer | 0,05 ms, 9 bufer |
| O'sha, bitta xomashyo | 41,9 ms, 9 231 bufer | 0,27 ms, 54 bufer |
| O'sha, `kind=in` / chuqur sahifa | 0,23 / 0,07 ms | 0,15 / 0,10 ms |
| `sim300` jim filial (4 %), 1-sahifa | 62,9 ms, 10 497 bufer | 0,10 ms, 8 bufer |
| O'sha, `kind=sale` | 49,3 ms | 0,06 ms |
| `sim6` oddiy filial: 1-sahifa / chuqur / 7 kun | 0,05 / 0,07 / 0,06 ms, 10 bufer | 0,10 / 0,12 / 0,08 ms, 14 bufer |
| `sim300` oddiy filial: 1-sahifa / chuqur / 7 kun | 0,08 / 0,05 / 0,04 ms, 54 bufer | 0,21 / 0,12 / 0,12 ms, 58 bufer |
| Oddiy filial, `kind=in` / bitta xomashyo (`sim300`) | 0,01 / 0,09 ms | 0,03 / 0,17 ms |
| Bo'sh filial | 0,02–0,03 ms | 0,02–0,04 ms |
| `pgbench`, 1 mijoz, 1-sahifa (rejalash bilan): jim filial `sim6` / `sim300` | 34,1 / 39,0 ms | 0,29 / 0,31 ms |
| `pgbench`: oddiy filial `sim6` / `sim300` | 0,18 / 0,18 ms | 0,32 / 0,35 ms |

- **Oddiy holat narxi:** har so'rovga indeksdan bitta qo'shimcha o'qish (+4 bufer) va ichki so'rovni rejalash:
  **+0,1–0,2 ms** (HTTP so'rovi ~60 ms). Yomonlashgan reja yo'q.
- **Nega `store_id` indeksda.** Chegara so'rovi faqat indeksdan javob olishi kerak. `(branch_id, id)` bilan `store_id`
  sharti (so'rovda yozilgan yoki RLS siyosati qo'shgan) qatorning o'zini o'qishni talab qilardi va rejalashtiruvchi
  chegaraning o'zi uchun ham birlamchi kalitni tanlardi: 65,6 → 70,8 ms (foyda yo'q), `kind=in` esa 0,3 → 37,9 ms
  (yomonlashdi). `(store_id, branch_id, id)` bilan bu yo'q.
- **Qolgan chegara.** Ko'rinish xaritasi bo'sh daftarda (hech qachon `VACUUM` qilinmagan; `relallvisible = 0` qilib
  sinaldi) rejalashtiruvchi chegarani yana birlamchi kalitdan o'qiydi: 63,6 / 71,9 ms — foyda ham, zarar ham yo'q.
  Faqat qo'shiladigan jadvalda autovacuum (qo'shishlar bo'yicha) xaritani to'ldirib boradi.
- Sinov: `StockReadApiTest` (so'rovda chegara borligi; har filtr, kursor va bo'sh filial uchun natija chegarasiz
  so'rov bilan bir xil).
