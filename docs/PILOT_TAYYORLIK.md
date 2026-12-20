# Pilotga tayyorlik ro'yxati

Sana: 20.12.2026. Pilot — 1–3 ta haqiqiy do'kon haqiqiy tushum bilan. Asos: [LAUNCH_PLAN.md](LAUNCH_PLAN.md).

## 1. Tayyor

- **Kod.** Pilot uchun kerakli hamma to'lqinlar tugagan: M1, M2, M3, M4, M5, P (serversiz qismi), qoldiq tuzatishi (PR #70), Q1 (PR #71), H (PR #72).
- **Server, domenlar, DNS.** Ishchi server bor. Deploy GitHub Actions orqali qo'lda va tasdiq bilan ishlaydi.
- **Oxirgi deploy: 20.12.2026** (PR #72 gacha, a16c2b53): 16 xizmat ishlayapti, migratsiyalar bajarildi, `queue-reports` va scheduler ishga tushgan.
- **Qo'llanmalar.** Kassa, ofitsiant, oshxona ekrani, ega sozlamalari, uskunalar, internet uzilsa, kunlik hisobot: [guides/](guides/README.md). Qurilmalarni sinash: [HARDWARE_TEST.md](HARDWARE_TEST.md).
- **To'lovlar.** Click, Payme va Paylov haqiqiy kalitlarga tayyor: [PAYMENTS_GO_LIVE.md](PAYMENTS_GO_LIVE.md).
- **Huquqiy matnlar.** Landingda maxfiylik siyosati va foydalanish shartlari bor (PR #48).

## 2. Pilotdan oldin qilinadigan qadamlar

| # | Qadam | Kim | Holat |
|---|---|---|---|
| 1 | **Yangi deploy.** Serverga PR #66–#72 chiqadi: SMS sinovi, qoldiq tuzatishi, sharhlar va qaytarish shartlari, kunlik hisobot. Deploy migratsiyalarni ham bajaradi. Sharhlar migratsiyasi jadvallarni bir necha soniya band qiladi: hozir haqiqiy do'kon yo'qligi uchun istalgan vaqt mos, keyinchalik odam kam paytda. | Ega tasdiqlaydi, biz kuzatamiz | **Bajarildi** (20.12.2026) |
| 2 | **Deploydan keyingi tekshiruv.** `queue-reports` ishchisi va scheduler ishlayaptimi (OPERATIONS 33), boshqaruv markazida ogohlantirishlar toza. | Biz (server loglari egadan) | Deploydan keyin |
| 3 | **Kunlik hisobotni haqiqiy botda sinash.** Ega Telegram'ni bog'laydi, panelda "Kunlik" → "Sinov yuborish". | Ega | Deploydan keyin |
| 4 | **Pilot do'kon(lar)ni tanlash.** Format, manzil, ega bilan kelishuv. Suhbat savollari: [INVENTORY_ANALYSIS.md](INVENTORY_ANALYSIS.md) 8-bo'lim. | Ega | ? |
| 5 | **Qurilmalar.** Planshet yoki Sunmi, printer, kerak bo'lsa tarozi va oshxona ekrani. Haqiqiy qurilmada birinchi sinov ([HARDWARE_TEST.md](HARDWARE_TEST.md)). | Ega sotib oladi, biz sinovni boshqaramiz | ? |
| 6 | **Do'konni ulash.** Ega hisobi, menyu, xodimlar va PIN'lar, filial, printerlar. | Biz va do'kon | Do'kon tanlangach |
| 7 | **Onlayn to'lov kalitlari.** Click, Payme, Paylov haqiqiy merchant kalitlari serverga kiritiladi. | Ega (shartnoma), biz (sozlash) | ? |
| 8 | **Alohida bank hisobvarag'i** (O'RQ-1173, 23-modda). Marketda onlayn to'lov olish uchun shart. | Ega | ? |
| 9 | **Yurist.** Oferta, do'kon bilan shartnoma, qaytarish shartlarining namuna matni, 8 ta savol ([legal/ONLINE_SAVDO_QONUNI_1173.md](legal/ONLINE_SAVDO_QONUNI_1173.md)). | Ega | ? |
| 10 | **Fiskal yo'l.** Soliq qo'mitasi va OFD xatlari (LAUNCH_PLAN, P rejasi). Javob kelguncha kassa haqiqiy tushumda faqat sinov va parallel ishlaydi. Market pilotida chekni Click, Payme yoki Paylov chiqaradi. | Ega jo'natadi | ? |
| 11 | **Buxgalter namunasi.** Pilot buxgalteri hozir qo'lda nima teradi, 1C ga nima kerak. Excel eksporti shunga moslanadi. | Ega | ? |

"?" — holati bizga noma'lum; ega aytgach yangilanadi.

## 3. Ikki yo'l

- **Market pilot (tezroq).** Telegram Mini App va onlayn to'lov. Kerak: 1, 2, 4, 6, 7, 8, 9.
- **POS pilot.** Kassa do'konda. Kerak: 1–6. Haqiqiy tushum fiskal yo'l (10) hal bo'lgach. Unga qadar parallel ishlatish: do'kon eski kassasi bilan birga ishlaydi, raqamlar solishtiriladi.
