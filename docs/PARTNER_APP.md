# Hamkor ilovasi: do'konda yoqish, pilot va nosozlik

Hamkor ilovasi (`partner/mobile`, Android) ega va menejer telefonida ishlaydi: yangi buyurtma kelganda telefon chaladi,
odam qabul qiladi yoki rad etadi. Bu hujjat serverni yurituvchi uchun: nimani qaysi tartibda yoqish, signal eshitilmasa
nima qilish, pilotni qanday o'lchash. Reja va sabablari: [PHASE8_PLAN.md](PHASE8_PLAN.md) (4-bo'lim), API:
[API.md](API.md) 9.3-bo'lim, ilovani chiqarish: [MOBILE_RELEASE.md](MOBILE_RELEASE.md), telefonda sinash:
[PARTNER_DEVICE_TEST.md](PARTNER_DEVICE_TEST.md), odamlar uchun qo'llanma: [guides/hamkor-ilovasi.md](guides/hamkor-ilovasi.md).

## 1. Signal qanday ishlaydi

Yangi buyurtma (naqd: qabul kutmoqda; onlayn to'langan: o'zi qabul qilingan, kimdir **ko'rishi** kerak) signal ochadi.
Vaqtlar buyurtma signali boshlanganidan (`backend/config/partner.php`):

| Vaqt | Nima bo'ladi |
|---|---|
| darhol; filialning kassasi oxirgi 3 daqiqada ishlagan bo'lsa naqd buyurtmada 15 s keyin | filial uchun «Darhol chaladi» tanlangan (menejerning odatdagisi) hamma telefon chaladi, har 30 soniyada qayta. Telegram xabari bugungidek darhol ketadi |
| 90 s | «Hech kim javob bermasa chaladi» tanlaganlar (menejeri bor do'konda egasining odatdagisi) ham chaladi, do'konning Telegram guruhiga eslatma |
| 3 daqiqa | SMS: ega, filialning qo'shimcha raqamlari, menejerlar, ko'pi 3 raqam (8-bo'lim). Filialda SMS o'chirilgan bo'lsa hech kimga |
| 5 daqiqa | to'langan, lekin hech kim ko'rmagan buyurtma boshqaruv markazining «Diqqat talab qiladi» ro'yxatiga chiqadi |
| 10 daqiqa | signal tugaydi (`expired`); buyurtmaning o'zi qoladi |

Birinchi javob (ilova, kassa, panel, Mini App, Telegram) hamma telefonni jim qiladi. Filialda **sinov signali
eshitilgan** birorta ham telefon bo'lmasa 90 soniya kutilmaydi: eslatma darhol, SMS 30 soniyada ketadi. Faqat bog'langan
telefon (shu odamning boshqa do'kondagi hisobi) chaladigan filialda eslatma ham, SMS ham 90 soniyada.

SMS chegarasi: bitta do'konga kuniga 20 ta, butun platformaga soatiga 200 ta. Chegaraga yetilsa SMS pog'onasi to'xtaydi,
qolgani ishlayveradi.

Ilova faqat **ega va menejerga** xizmat qiladi: kassir, ofitsiant va oshpaz kirsa 403 `role_not_supported` oladi, signal
ham unga chalinmaydi.

## 2. Yoqish: tartibi muhim

Joylashning o'zi hech narsani yoqmaydi (hamma do'konda o'zgaradigan uchta mayda narsa: 7-bo'lim). Quyidagi tartibni
buzmang: har qadam keyingisiga suyanadi. `artisan` buyruqlari doim `-u www-data` bilan: root yaratgan log fayliga php-fpm
yoza olmaydi ([DEPLOY.md](DEPLOY.md)).

1. **Ishchi `alerts` navbatini o'qisin.** Serverdagi `docker-compose.yml` da `queue` xizmatining buyrug'i
   `--queue=alerts,default,broadcasts` bo'lsin; keyin qayta yarating va tekshiring:

   ```bash
   docker compose up -d queue
   docker compose exec queue sh -c 'tr "\0" " " < /proc/1/cmdline; echo'
   ```

2. **Keyin** `backend/.env` da `PARTNER_ALERTS_QUEUE=alerts` va shu kod ishlaydigan **hamma** konteynerni qayta yarating
   (birortasi eski qiymatda qolsa, undan chiqqan signal eski navbatga tushadi):

   ```bash
   docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler reverb
   ```

   Teskari tartibda signal hech kim o'qimaydigan navbatga tushadi va **telefonlar jim turadi**. Shu qadamsiz ham signal
   ishlaydi (`default` navbatida), lekin ommaviy e'lon yoki boshqa ko'p ishlar ortida kutib qoladi; boshqaruv markazi
   bayroqni yoqayotganda shuni ogohlantiradi.
3. **Firebase.** Loyiha va service account: [PUSH.md](PUSH.md) 2 va 3-bo'limlar (`FIREBASE_CREDENTIALS_JSON`). Ilova
   **shu loyihaning** Android ilovasi (`uz.rizqim.partner`) qiymatlari bilan yig'ilgan bo'lsin: to'rtta `FIREBASE_*`
   (`partner/mobile/README.md`). Loyihalar har xil bo'lsa kirish ishlaydi, signal esa hech qachon kelmaydi.
4. **Haqiqiy SMS.** Tizim → Tizim sozlamalari → SMS: `eskiz` yoki `onlinegroup`, balansi bilan. `log` drayverida SMS
   faqat faylga yoziladi: ilovaga kirish kodi ham, 3-daqiqadagi SMS ham kelmaydi. O'zingizga sinov SMS yuboring.
5. **Telegram.** Do'konning guruhi panelda ulangan, bot guruh a'zosi. Operatorlar guruhi: `TELEGRAM_OPS_CHAT_ID`
   ([OPERATIONS.md](OPERATIONS.md) 21-bo'lim). «Buyurtma signallariga javob berilmayapti», «Signal navbati
   kechikmoqda» va SMS chegarasi xabarlari o'sha yerga keladi.
6. **Xodimlarning raqami.** Ega va har menejer hisobida o'z telefoni bo'lsin: ilovaga shu raqamga kelgan kod bilan kiriladi,
   SMS ham shu raqamga ketadi.
7. **Bayroq.** Boshqaruv markazi → Tizim → Tizim sozlamalari → Funksiyalar → do'kon → «Hamkor ilovasi». Avval **bitta**
   do'konda, buyurtma kam vaqtda.
8. **Har odam uchun sinov signali.** Har ega va menejer o'z telefonida: ilovaga kirish → bildirishnomaga ruxsat →
   «Signalni sinash» → ekranni qulflash → 15 soniyadan keyin chaladi → «Eshitdim». Shundan keyingina telefon «tayyor»
   hisoblanadi. Tekshirish: 5-bo'limdagi «tayyor telefoni yo'q filiallar» so'rovi **bo'sh** natija bersin.
9. **Dala sinovi** (yangi telefon modeli uchun). Telefonning `uuid` si sinov APK'si ulashadigan hisobotda
   (`device_uuid=…`) yoki bazada, odamning raqami bo'yicha emas, do'kon bo'yicha qidiriladi (`12` o'rniga do'kon `id` si):

   ```bash
   docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT uuid, user_id, name, last_seen_at FROM devices WHERE store_id = 12 AND type = '"'"'partner_mobile'"'"' AND revoked_at IS NULL"'
   docker compose exec -u www-data backend php artisan alerts:field-test <device_uuid> --count=20
   ```

   Har 2–7 daqiqada tasodifiy vaqtda sinov signali boradi (20 tasi taxminan 1,5 soat). Buyruq darhol tugaydi, signallar
   navbatda kutadi. Shartlar va o'tish chegaralari: PHASE8_PLAN 4.8.
10. **Bitta haqiqiy buyurtma** bilan oxirigacha: buyurtma bering, telefon chalsin, ilovada qabul qiling, ikkinchi telefon jim
    bo'lsin va «… qabul qildi» desin.

Birinchi hafta har kuni 5-bo'limdagi so'rovlarni ko'ring.

## 3. Signal eshitilmadi

Avval bitta savol: **bitta** telefondami yoki **hammasida**mi.

**Bir nechta do'kon birdan jim** — server tomon:

| Tekshiring | Qanday | Tuzatish |
|---|---|---|
| Ishchi | `docker compose ps queue`; `docker compose logs --tail=100 queue` | `docker compose up -d queue` |
| Navbat nomi | `.env` dagi `PARTNER_ALERTS_QUEUE` ishchi buyrug'idagi ro'yxatda bormi | 2-bo'lim, 1 va 2-qadam |
| Navbat yoshi | Monitoring: «Signal navbati kechikmoqda»; `/health` | ishchini qayta ishga tushiring; tuzalguncha do'konlarga qo'ng'iroq qiling |
| Firebase | `docker compose logs --since=1h queue` da Firebase xatolari; 5-bo'limdagi «qurilma voronkasi» da `rad_etildi` | [PUSH.md](PUSH.md) |
| Zaxiradan tiklangan baza | tiklashdan keyin `order_alerts_id_seq` surilganmi | [OPERATIONS.md](OPERATIONS.md) 4-bo'lim: surilmasa telefon yangi signalni eskisi deb bilib chalmaydi |

**Bitta do'kon yoki bitta telefon** — tartib bilan:

1. Bayroq yoqiqmi, odam ega yoki menejermi, filiali to'g'rimi.
2. Ilovadagi «Signalni tekshirish» ekrani: ruxsat, kanal, batareya cheklovi, «Bezovta qilmang» (bu rejimda signal **ataylab**
   ovozsiz ko'rinadi). Telefonda budilnik ovozi balandligi nolmi.
3. «Signal sozlamalari» da shu filial «Chalmaydi» yoki «Hech kim javob bermasa chaladi» qilinganmi, «Ishda emasman» yoqiqmi.
4. «Signalni sinash» ni qayta o'tkazing. U eshitilib, buyurtma signali eshitilmasa, 5-bo'limdagi «bitta signal» so'rovi har qadamni
   ko'rsatadi: yuborilgan, Firebase qabul qilgan, telefon olgan, ko'rsatgan.
5. Yuborilgan, lekin telefon olmagan: telefon internetsiz bo'lgan yoki tizim ilovani to'xtatgan. Batareya cheklovini
   olib tashlang, ilovani so'nggi ilovalarda qulflang (Xiaomi, Tecno, Infinix); yana bo'lsa dala sinovi (2-bo'lim, 9).
6. **Boshqa do'kondagi hisobi ham bor odam**: ikkinchi do'konning signali shu telefonda faqat odam ikkala hisobda ham SMS
   kod bilan raqamini isbotlagan bo'lsa chaladi. `APP_KEY` almashtirilgandan keyin hamma bog'lanish uziladi, keyingi SMS bilan
   kirishgacha ([OPERATIONS.md](OPERATIONS.md) 51-bo'lim): odam o'sha hisoblarga bir martadan qayta kirsin.
7. **Ishdan chiqib qaytgan odam**: signal sozlamalari ishdan chiqarilganda o'chadi, qaytganda standart holatdan boshlanadi
   (menejerda chaladi). Raqamini do'kon qayta yozib qo'ygan bo'lsa, boshqa do'kondagi telefoni bu yerga chalishi uchun
   shu hisobga SMS kod bilan yana bir marta kiradi. U javob bergan signallar yozuvida **ismi qoladi** (buyurtma
   sahifasidagi `accepted_by` esa faqat hozirgi jamoa a'zosini ko'rsatadi). Hisobini o'chirsa (mijoz sifatida)
   telefonlari, sozlamalari va qabul jurnali o'chadi, javobning o'zi ismsiz qoladi; faqat pul yoki xizmat yozuvi (kassa,
   smena, to'lov, yetkazish, ish vaqti) bor odamning ismi o'sha yozuvlar uchun saqlanadi va signalda ham turadi.

Har qanday holatda do'kon buyurtmasiz qolmaydi: Telegram xabari, veb-panel va Mini App signalga bog'liq emas.

## 4. O'chirish

- **Bitta do'konda:** xuddi shu bayroqni o'chiring. Chalayotgan signallar keyingi takrorda (30 soniyagacha) yopiladi,
  yangisi ochilmaydi, ilova «do'konda yoqilmagan» deydi; Telegram va oddiy push avvalgidek keladi. Joylash yoki qayta
  ishga tushirish kerak emas, ma'lumot o'chmaydi.
- **Bog'langan hisoblar chalinishini hammada:** `PARTNER_ALERTS_RING_LINKED_ACCOUNTS=false`, konteynerlarni qayta yarating
  (2-bo'lim, 2-qadamdagi ro'yxat).
- **Alohida navbatdan qaytish:** avval `PARTNER_ALERTS_QUEUE=default` va qayta yaratish, `alerts` bo'shagach ishchi buyrug'i.
  Teskarisi navbatda qolgan signallarni yo'qotadi.

## 5. Pilot so'rovlari

Hammasi **faqat o'qiydi**. Qaysi rol: bosh rol (`$POSTGRES_USER`) yoki `rizqim_app`; `rizqim_tenant` bilan `row_security = off`
bo'sh natija emas, xato beradi. Mijoz ismi, telefoni va summasi chiqmaydi. Vaqtlar Toshkent bo'yicha. Yuborilganlar
30 kun, signallar 180 kun saqlanadi. So'rov matnini `PilotSqlTest` shu fayldan o'qib, ma'lumot ustida yurgizadi.

```bash
docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
```

### 5.1. Javob vaqti va o'tkazib yuborilganlar (filial va kun)

Maqsad: mediana ≤ 45 s, p90 ≤ 120 s, `otkazilgan_foiz` < 2. `otkazilgan`: signal 10 daqiqada javobsiz tugagan yoki javob
5 daqiqadan kech. Mijoz o'zi bekor qilgani (`void`) hisobga kirmaydi.

```sql
BEGIN READ ONLY;
SET LOCAL statement_timeout = '30s';
SET LOCAL row_security = off;
SELECT to_char(a.started_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Tashkent', 'YYYY-MM-DD') AS kun,
       s.name AS dokon, coalesce(b.name, '-') AS filial, count(*) AS signallar,
       round(percentile_cont(0.5) WITHIN GROUP (ORDER BY extract(epoch FROM a.acked_at - a.started_at))) AS mediana_s,
       round(percentile_cont(0.9) WITHIN GROUP (ORDER BY extract(epoch FROM a.acked_at - a.started_at))) AS p90_s,
       count(*) FILTER (WHERE a.state = 'expired' OR a.acked_at > a.started_at + interval '300 seconds') AS otkazilgan,
       round(100.0 * count(*) FILTER (WHERE a.state = 'expired' OR a.acked_at > a.started_at + interval '300 seconds') / count(*), 1) AS otkazilgan_foiz
FROM order_alerts a JOIN stores s ON s.id = a.store_id LEFT JOIN branches b ON b.id = a.branch_id
WHERE a.state IN ('acked', 'expired') AND a.created_at > now() AT TIME ZONE 'UTC' - interval '14 days'
GROUP BY 1, a.store_id, s.name, a.branch_id, b.name
ORDER BY 1 DESC, 2, 3;
COMMIT;
```

### 5.2. Ilovadan oldin va keyin

Ikki davr **bir xil** o'lchov bilan: qabul qilish muddati (boshqaruv markazidagi buyurtma muddatlari) o'tib ketgan
buyurtmalar ulushi. `oldin` — do'konning birinchi signalidan oldingi 30 kun, `keyin` — undan keyingisi. Maqsad: kamida
2 baravar kam. Muddat sozlamasini pilot vaqtida o'zgartirmang, solishtirish buziladi.

```sql
BEGIN READ ONLY;
SET LOCAL statement_timeout = '60s';
SET LOCAL row_security = off;
WITH pilot AS (
    SELECT store_id, min(started_at) AS boshlangan FROM order_alerts GROUP BY store_id
)
SELECT s.name AS dokon, CASE WHEN o.created_at < p.boshlangan THEN 'oldin' ELSE 'keyin' END AS davr,
       count(*) AS buyurtmalar, count(e.id) AS kech_qabul,
       round(100.0 * count(e.id) / count(*), 1) AS kech_foiz
FROM pilot p JOIN stores s ON s.id = p.store_id
JOIN orders o ON o.store_id = p.store_id AND o.created_at > p.boshlangan - interval '30 days'
LEFT JOIN order_sla_events e ON e.order_id = o.id AND e.stage = 'accept' AND e.state = 'late'
WHERE o.channel NOT IN ('pos_hall', 'pos_takeaway')
GROUP BY p.store_id, s.name, 2
ORDER BY 1, 2 DESC;
COMMIT;
```

### 5.3. Qayerdan javob berildi, qaysi pog'onagacha bordi

`qayerdan`: `partner_app` ilova, `pos` kassa, `web` panel, `miniapp`, `telegram`, `system` tizim o'zi, `javobsiz`.
`sms_foiz` — SMS yuborilgan signallar ulushi, maqsad ≤ 3.

```sql
BEGIN READ ONLY;
SET LOCAL statement_timeout = '30s';
SET LOCAL row_security = off;
SELECT s.name AS dokon, coalesce(a.ack_via, 'javobsiz') AS qayerdan, count(*) AS signallar,
       count(*) FILTER (WHERE a.tier <= 1) AS telefonda, count(*) FILTER (WHERE a.tier = 2) AS eslatmada,
       count(*) FILTER (WHERE a.tier >= 3) AS sms_va_keyin,
       round(100.0 * count(*) FILTER (WHERE m.sms) / count(*), 1) AS sms_foiz
FROM order_alerts a JOIN stores s ON s.id = a.store_id
CROSS JOIN LATERAL (
    SELECT EXISTS (SELECT 1 FROM order_alert_deliveries d WHERE d.alert_id = a.id AND d.channel = 'sms' AND d.sent_at IS NOT NULL) AS sms
) m
WHERE a.state IN ('acked', 'expired') AND a.created_at > now() AT TIME ZONE 'UTC' - interval '14 days'
GROUP BY a.store_id, s.name, 2
ORDER BY 1, 3 DESC;
COMMIT;
```

### 5.4. Qurilma voronkasi

Yuborildi → Firebase qabul qildi → telefon oldi → ko'rsatdi, telefon bo'yicha. Maqsad: `oldi_foiz` ≥ 95, `pasaytirilgan`
1% dan kam. Telefon qabul jurnalini ilova keyingi ochilganda yuboradi: oxirgi soatlar kam ko'rinishi tabiiy. `kechikish_p90_s`
faqat soati server bilan to'g'rilangan yozuvlardan.

```sql
BEGIN READ ONLY;
SET LOCAL statement_timeout = '30s';
SET LOCAL row_security = off;
SELECT s.name AS dokon, d.device_id AS qurilma, coalesce(v.app_version, '-') AS ilova, count(*) AS yuborildi,
       count(*) FILTER (WHERE d.provider_status = 'sent') AS firebase_oldi,
       count(*) FILTER (WHERE d.provider_status IN ('invalid_token', 'failed', 'disabled')) AS rad_etildi,
       count(d.received_at) AS telefon_oldi, count(*) FILTER (WHERE d.shown) AS korsatdi,
       round(100.0 * count(d.received_at) / count(*), 1) AS oldi_foiz,
       count(*) FILTER (WHERE d.priority_delivered = 'normal') AS pasaytirilgan, count(*) FILTER (WHERE d.dnd) AS bezovta_qilmang,
       round((percentile_cont(0.9) WITHIN GROUP (ORDER BY extract(epoch FROM d.received_at - d.sent_at))
              FILTER (WHERE d.received_clock = 'corrected'))::numeric, 1) AS kechikish_p90_s
FROM order_alert_deliveries d JOIN stores s ON s.id = d.store_id LEFT JOIN devices v ON v.id = d.device_id
WHERE d.channel = 'push' AND d.sent_at IS NOT NULL AND d.created_at > now() AT TIME ZONE 'UTC' - interval '7 days'
GROUP BY d.store_id, s.name, d.device_id, v.app_version
ORDER BY oldi_foiz, 1, 2;
COMMIT;
```

### 5.5. Tayyor telefoni yo'q filiallar

Ilova yoqilgan do'konlarning faol filiallari, ularda hozir chalinishi **aniq** bo'lgan telefon yo'q (sinov signali
eshitilgan, bloklanmagan, egasi yoki menejeri filialni o'chirmagan va «Ishda emasman» emas). Maqsad: bo'sh natija. Do'kon
menejerdan buyurtma huquqini olib qo'ygan bo'lsa so'rov buni bilmaydi; ilovaning o'zi (`branches[].alert_ready`) biladi.

```sql
BEGIN READ ONLY;
SET LOCAL statement_timeout = '30s';
SET LOCAL row_security = off;
SELECT s.name AS dokon, b.name AS filial,
       (SELECT count(*) FROM devices v JOIN users u ON u.id = v.user_id
        WHERE u.store_id = s.id AND v.type = 'partner_mobile' AND v.revoked_at IS NULL AND coalesce(v.push_token, '') <> '') AS dokonda_telefonlar
FROM features f
JOIN stores s ON f.scope = 'App\Models\Store|' || s.id
JOIN branches b ON b.store_id = s.id AND b.status = 'active'
WHERE f.name = 'partner_app' AND f.value = 'true' AND NOT EXISTS (
    SELECT 1 FROM users u
    JOIN devices v ON v.user_id = u.id AND v.type = 'partner_mobile' AND v.revoked_at IS NULL AND coalesce(v.push_token, '') <> ''
                  AND v.alert_ready_at IS NOT NULL AND v.alert_blocked_at IS NULL
    LEFT JOIN order_alert_subscriptions h ON h.user_id = u.id AND h.store_id = s.id AND h.branch_id IS NULL
    LEFT JOIN order_alert_subscriptions x ON x.user_id = u.id AND x.store_id = s.id AND x.branch_id = b.id
    WHERE u.store_id = s.id AND u.role IN ('owner', 'manager') AND u.blocked_at IS NULL
      AND (u.role = 'owner' OR u.branch_id IS NULL OR u.branch_id = b.id)
      AND (h.away_until IS NULL OR h.away_until <= now() AT TIME ZONE 'UTC')
      AND coalesce(x.mode, h.mode, 'ring') <> 'off'
)
ORDER BY 1, 2;
COMMIT;
```

### 5.6. Bitta signal: nima bo'ldi

Buyurtma `uuid` sini birinchi qatordagi `'00000000-0000-0000-0000-000000000000'` o'rniga qo'ying (panel havolasida bor).

```sql
BEGIN READ ONLY;
SET LOCAL statement_timeout = '30s';
SET LOCAL row_security = off;
WITH q AS (SELECT '00000000-0000-0000-0000-000000000000'::uuid AS uuid)
SELECT to_char(d.created_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Tashkent', 'HH24:MI:SS') AS vaqt,
       a.state AS signal, coalesce(a.ack_via, '-') AS javob, d.tier AS pogona, d.channel AS kanal, d.seq AS takror,
       d.user_id AS odam, d.device_id AS qurilma, coalesce(d.provider_status, '-') AS yuborish,
       d.received_at IS NOT NULL AS telefon_oldi, d.shown AS korsatdi, d.priority_delivered AS ustuvorlik,
       d.dnd AS bezovta_qilmang, d.muted_at IS NOT NULL AS ovozi_ochirilgan
FROM q JOIN orders o ON o.uuid::text = q.uuid::text JOIN order_alerts a ON a.order_id = o.id
LEFT JOIN order_alert_deliveries d ON d.alert_id = a.id
ORDER BY d.created_at, d.id;
COMMIT;
```

Bo'sh natija — signal ochilmagan: bayroq o'chiq bo'lgan yoki bu kassa buyurtmasi. Bitta qator, `kanal` bo'sh — signal
bor, hech kimga yuborilmagan: 5.5 ni ko'ring.

## 6. Play Console: `shortService` e'loni

Ilovada zaxira yo'l bor (V2): dala sinovidan oddiy yo'l bilan o'tmagan telefon modellarida signal qisqa muddat old fon
servisi (`foregroundServiceType="shortService"`, ko'pi 40 soniya) bilan chaladi. Google Play Android 14+ ga mo'ljallangan
ilovadan ishlatgan old fon servisi turlarini **e'lon qilishni** so'raydi
([13392821](https://support.google.com/googleplay/android-developer/answer/13392821)); `shortService` ozod degan gap
u sahifada yo'q. Shuning uchun u e'lon qilinadi:
tavsif, video ssenariysi va qolgan javoblar tayyor: [PLAY_CONSOLE.md](PLAY_CONSOLE.md), 3-bo'lim.

Dala sinovi hech qaysi modelga V2 kerak emasligini ko'rsatsa, servis manifestdan olib tashlanadi va e'lon kerak bo'lmaydi.
To'liq ekranli intent (`USE_FULL_SCREEN_INTENT`) so'ralmaydi. APK'ni to'g'ridan-to'g'ri tarqatishga bu bo'lim tegmaydi.

## 7. Bu reliz hamma do'konda nimani o'zgartiradi

Bayroq o'chiq do'konda ham, joylangan zahoti (boshqa hech narsa o'zgarmaydi, javoblar shakli avvalgidek):

- **Xodimning buyurtma qidiruvi** (panel, Mini App, `GET /staff/orders?q=`): raqamni odam ko'rgandek yozish mumkin, boshida
  `#` va ichida bitta chiziqcha bilan (`#ORD-AB12CD`, `ab12cd`). To'liq yozilgan raqam ro'yxatning boshida, u bilan
  boshlanadigan uzunroqlari keyin.
- **Kassani yangilash talabi:** kuchga kirgan minimumdan past kassa keyinga yangi, balandroq minimum e'lon qilinsa ham
  `update_required` (qizil xabar) holatida qoladi. Avval yangi e'lon eskisini muddati kelguncha bekor qilar edi.
- **`alerts:sweep`** hamma serverda har daqiqada, `alerts:prune` har kecha (03:27) ishlaydi. Ilova yoqilmagan bo'lsa hech
  narsa ochmaydi va yubormaydi; `scheduler` logida har daqiqa bitta qator ko'rinadi. `branches:end-pauses` ham har
  daqiqada: bayroqqa qaramaydi, chunki pauza paytida bayroq o'chirilsa ham filial vaqtida ochilishi kerak.

Bayroq o'chiq do'konning buyurtmasi (yaratish, qabul, bekor qilish, tafsilot) har so'rovda ko'pi bilan bitta qo'shimcha
o'qish (`features`) qiladi; `FlagOffCostTest` shuni sanaydi.

## 8. Boshqaruv ekranlari: «Pauza», «Bugun», SMS sozlamasi (H2)

Hammasi shu `partner_app` bayrog'i bilan ochiladi, alohida yoqish yo'q. Ega uchun matn:
[guides/hamkor-panel.md](guides/hamkor-panel.md) 9-bo'lim va [guides/hamkor-ilovasi.md](guides/hamkor-ilovasi.md).

**Ish vaqti.** Mijoz filialga faqat filialning ish vaqtida buyurtma bera oladi (o'z vaqti yo'q bo'lsa, do'konnikida). Deploydan oldin
vaqtlarni tekshiring: [OPERATIONS.md](OPERATIONS.md) 52.1.

**«Pauza» (pauza).** Filial 15 daqiqadan 2 soatgacha yoki ish vaqti oxirigacha yangi **onlayn** buyurtma olmaydi. Ilova va
panelda qo'yiladi va tugatiladi (`branches.manage`; filialga bog'langan menejer o'z filialida).

| To'xtaydi | Davom etadi |
|---|---|
| Mini App va mijoz ilovasida shu filialga yangi buyurtma: olib ketish ro'yxatida yo'q, checkout rad etadi | kassa, zal, smena, to'lov, chek, qaytarish; kassa menyusi va stop-list ikki tomonga ham |
| do'konning boshqa ishlayotgan filiali qolmagan bo'lsa (pauzada yoki qo'lda yopilgan): kartasi, menyusi va lentasi ham «yopiq» | qabul qilingan buyurtmalar; pauzadan oldin tushgan buyurtma signali ham chalaveradi |

Boshqa filial ishlayotgan bo'lsa do'kon ochiq ko'rinadi, yetkazish unga ketadi. Mijozga sabab va vaqt aytilmaydi, xodimlarga push
yoki SMS bormaydi. Qo'yilgani **boshqa** telefon va ochiq turgan panelda bir daqiqagacha kechikib ko'rinadi (jonli hodisa yo'q, holat
taxminan 50 soniyada bir o'qiladi); ekranni tortib yangilasa darhol. Pauza `branches:end-pauses` bilan tugaydi: vaqti kelgach bir
daqiqagacha. Filial ochilmasa: [OPERATIONS.md](OPERATIONS.md) 52-bo'lim.

**SMS kimga boradi.** 3-daqiqada (hech kimda tayyor telefon bo'lmasa 30 soniyada): ega(lar), keyin filialning 1 va 2-qo'shimcha raqami,
keyin menejerlar; bir raqam bir marta, jami ko'pi 3 ta. Qo'shimcha raqam faqat unga kelgan kod bilan qo'shiladi (kod 5 daqiqa, 5 urinish;
do'konga kuniga 10 ta kod). Filialda SMS o'chirilsa **hech kimga** bormaydi, egaga ham: telefonda internet yo'q bo'lsa javobsiz
buyurtmani hech kim bilmay qoladi. «SMS kelmadi» shikoyatida tartib: filialning sozlamasi yoqiqmi, raqam birinchi uchtaga
kiradimi, do'konning kunlik 20 ta chegarasi tugamaganmi, keyin 5.6-bo'limdagi so'rov.

**«Bugun».** Raqamlar panelning bugungi sotuv hisoboti bilan bir xil (`GET /owner/reports/sales`, faqat onlayn emas, hamma
buyurtma; tushum — topshirilganlar, qaytarilgani kirmaydi), kesh 60 soniya: yangi buyurtma bir daqiqagacha ko'rinmasligi mumkin.

**«Kechagi kun».** «Bugun» tepasidagi karta va uning sahifasi: panelniki bilan bir xil raqam, sabab va so'zlar (`GET /owner/reports/day-story`,
`reports.view`; foyda faqat tannarx ruxsati bilan, aks holda tushum). Karta yo'q bo'lsa: kecha sotuv bo'lmagan, ruxsat yo'q yoki javob kelmagan.

**Ilova versiyasi.** Bu ekranlar bor APK — `0.2.0+2` (`0.1.0+1` da faqat signal va buyurtmalar bor edi). Raqam
`partner/mobile/pubspec.yaml` va `lib/src/app_config.dart` da birga o'zgaradi (`scripts/check-app-versions.sh`). Eski ilova yangi
serverda ishlayveradi, faqat bu ekranlar ko'rinmaydi.
