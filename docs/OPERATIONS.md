# Rizqim: ekspluatatsiya (monitoring, loglar, zaxira)

Deploy: `docs/DEPLOY.md`. Bu hujjat ishlab turgan tizimni kuzatish va tiklash haqida. Hamma sozlamalar env orqali; qiymat bo'sh bo'lsa tegishli funksiya o'chiq turadi va ilova odatdagidek ishlaydi.

M3 («Ishonchlilik») bo'limlari: 17 (uzluksiz zaxira, PITR), 18 (vaqtga qaytarib tiklash), 19 (tiklash mashqi), 20 (jurnallar arxivi), 21 (ogohlantirishlar va tashqi kuzatuvchilar). Zaxira ikki qatlamli: uzluksiz zaxira (17) va kunlik `pg_dump` (4-bo'lim, ikkinchi himoya qatori).

## 1. Sentry (xatolar monitoringi)

| Qayerda | O'zgaruvchi | Fayl |
|---|---|---|
| Backend (web, queue, scheduler) | `SENTRY_LARAVEL_DSN`, `SENTRY_RELEASE`, `SENTRY_ENVIRONMENT`, `SENTRY_TRACES_SAMPLE_RATE` (standart `0.05`) | `backend/.env` |
| Mini App | `VITE_SENTRY_DSN`, `VITE_SENTRY_RELEASE`, `VITE_SENTRY_ENVIRONMENT`, `VITE_SENTRY_TRACES_SAMPLE_RATE` (standart `0`) | ildizdagi `.env` (build argumenti) |

**Ulash.**
1. sentry.io da ikkita loyiha oching: `rizqim-backend` (PHP/Laravel) va `rizqim-mini-app` (React). Har birining DSN'i alohida.
2. DSN'larni yuqoridagi fayllarga yozing. `SENTRY_RELEASE` va `VITE_SENTRY_RELEASE` ga bir xil deploy versiyasini bering (masalan `git rev-parse --short HEAD`): Sentry xato qaysi deploydan boshlanganini ko'rsatadi.
3. Backend: `docker compose up -d --build backend queue queue-reports queue-sweep queue-photos scheduler`. Tekshirish: `docker compose exec -u www-data backend php artisan sentry:test` (Sentry'da test xato paydo bo'ladi).
4. Mini App: `VITE_*` qiymatlar **build vaqtida** kiradi: `docker compose up -d --build frontend`. DSN bo'sh bo'lsa SDK bundlega ham tushmaydi.

**Nima yuboriladi.** Ushlanmagan istisnolar (backend: web va navbat joblari; Mini App: `window.onerror`, promise xatolari va error boundary ushlagan render xatolari), release, environment, `X-Request-Id` (teg `request_id`). 4xx/HTTP istisnolar, validatsiya va avtorizatsiya xatolari yuborilmaydi (Laravel ularni hisobot qilmaydi).

**Nima yuborilmaydi.** Foydalanuvchi IP/email/cookie, so'rov tanasi, header'lar. Qolgani `before_send` da yana tozalanadi (`backend/app/Support/SentryScrubber.php`, `customer/miniapp/src/lib/sentry.ts`): `Authorization`, tokenlar, Telegram `initData` (URL `#tgWebAppData=` qismi ham), OTP kodlar, telefon raqamlar, to'lov kalitlari (`CLICK_*`, `PAYME_*`), karta raqamlari (Luhn tekshiruvi bilan). Matn ichidagi (istisno xabari, SQL) shunday qiymatlar ham `[Filtered]` bo'ladi.

**Cheklov.** Mini App'da source map yuklanmaydi, shuning uchun brauzer stack trace'lari minifikatsiyalangan ko'rinishda bo'ladi.

**Tavsiya etilgan ogohlantirishlar (Sentry > Alerts):** yangi xato turi paydo bo'lsa; bir soatda 20 dan ko'p xato bo'lsa; `release` almashgandan keyin xato keskin oshsa.

## 2. Salomatlik tekshiruvi: `GET /health`

Autentifikatsiyasiz va rate-limit'siz: hisobot (`redis: fail`, 503) limiter va kesh qanday ishlayotganiga bog'liq bo'lmasin. Backend portida `/health`, Mini App portida (nginx orqali) `/api/v1/health`: ikkalasi bir xil hisobot.

Ommaga (tashqi so'rovga) faqat umumiy holat va har bir komponent uchun bitta xulosa (`ok` / `degraded` / `fail`) qaytadi, raqamlarsiz:

```json
{"status":"ok","checks":{
  "database":{"status":"ok"},
  "redis":{"status":"ok"},
  "queue":{"status":"ok"},
  "scheduler":{"status":"ok"}}}
```

Batafsil raqamlar (kechikish, navbat uzunligi, scheduler yurak urishi yoshi) **ichki tarmoqdan** (loopback, `10/8`, `172.16/12`, `192.168/16`: Docker tarmog'i, VPN; mijoz IP'si nginx qo'ygan `X-Forwarded-For` bo'yicha aniqlanadi) yoki to'g'ri `X-Health-Token` header'i bilan so'ralganda qaytadi:

```json
{"status":"ok","checks":{
  "database":{"status":"ok","latency_ms":1.4},
  "redis":{"status":"ok","latency_ms":0.6},
  "queue":{"status":"ok","default_backlog":0,"reports_backlog":0,"reports_oldest_age_seconds":null,"sweep_backlog":0,"sweep_oldest_age_seconds":null},
  "scheduler":{"status":"ok","last_heartbeat_age_seconds":12}}}
```

Token `backend/.env` dagi `HEALTH_TOKEN` (bo'sh = o'chiq; uzun tasodifiy qiymat qo'ying: `openssl rand -hex 24`). Masalan: `curl -H "X-Health-Token: $HEALTH_TOKEN" https://<domen>/api/v1/health`. HTTP kodi hamma uchun bir xil, shuning uchun Docker healthcheck'lar va oddiy uptime monitor (faqat kod yoki `"status":"ok"` kalit so'zi) o'zgarishsiz ishlayveradi.

| `status` | HTTP | Ma'nosi |
|---|---|---|
| `ok` | 200 | Hammasi joyida |
| `degraded` | 200 | Ilova ishlaydi, lekin fon ishi muammoli: scheduler yurak urishi yo'q yoki 180 s dan eski (`stale`/`missing`), navbat muammoli (`backlog`: `default` > 500 ta vazifa; `reports` navbatining eng eski tayyor vazifasi 30 daqiqadan, `sweep` niki 15 daqiqadan ko'p kutmoqda: 45.5-bo'lim) yoki navbat hajmini o'qib bo'lmadi (`unknown`). Ommaviy javobda bu komponentlar `degraded` deb ko'rinadi, aniq sabab (`stale`, `backlog`...) faqat batafsil javobda |
| `fail` | 503 | Baza yoki Redis (Redis ishlatilsa) javob bermayapti. Baza yo'q bo'lsa ilova so'rovga xizmat qila olmaydi; faqat Redis yo'q bo'lsa savdo davom etadi (53-bo'lim), lekin uni darhol tiklash kerak |

Eslatmalar:
- Javobda parol, versiya, xost yoki istisno matni yo'q; tafsilot faqat logda (`Health: ... check failed`).
- Scheduler har daqiqada `health-heartbeat` vazifasi bilan kesh'ga vaqt yozadi. Deploy paytidagi `cache:clear` dan keyin 1 daqiqagacha `missing` ko'rinishi normal.
- `scheduler` ishlayaptimi: `docker compose exec -u www-data scheduler php artisan health:scheduler` (0 = sog'lom). Shu buyruq `scheduler` konteynerining healthcheck'i.
- Healthcheck'lar (`docker compose ps` da `healthy/unhealthy`): `backend` > `/health` (503 bo'lsa nosog'lom), `scheduler` > `health:scheduler`, `frontend` > `/api/v1/health` (nginx > backend zanjiri), `postgres`, `redis`. Docker nosog'lom konteynerni o'zi qayta ishga tushirmaydi: `docker compose ps` va monitoringga qarang.

## 3. Loglar

- **Format.** Productionda `backend/.env`: `LOG_CHANNEL=stack`, `LOG_STACK=stderr_json`, `LOG_LEVEL=info`. Har qator bitta JSON (`message`, `level_name`, `datetime`, `context`, `extra.request_id`) stderr'ga yoziladi; Docker uni yig'adi: `docker compose logs -f --tail=100 backend queue queue-reports queue-sweep queue-photos scheduler`. Fayl logi (`storage/logs/laravel.log`) kerak bo'lsa `LOG_STACK=stderr_json,single`.
- **So'rov raqami.** Har javobda `X-Request-Id` header'i bor. Raqamni doim backend o'zi yaratadi (UUID): mijoz yuborgan `X-Request-Id` e'tiborga olinmaydi, shuning uchun loglarga soxta qiymat yozib bo'lmaydi. Istisno: `TRUST_INCOMING_REQUEST_ID=true` bo'lsa, ishonchli proksi (Mini App nginx, u mijozniki o'rniga o'z `$request_id`'sini qo'yadi) bergan xavfsiz qiymat saqlanadi va nginx logi bilan backend logi bir xil raqamga ega bo'ladi; barcha trafik shu nginx orqali kelsagina yoqing. Foydalanuvchi muammo haqida yozsa shu raqamni so'rang va qidiring: `docker compose logs backend | grep <request-id>`. Navbatga qo'yilgan joblar loglarida ham shu `request_id` bo'ladi, Sentry'da esa `request_id` tegi.
- **Docker log hajmi.** Standart `json-file` drayveri o'sishda davom etadi. `/etc/docker/daemon.json` ga `{"log-driver":"json-file","log-opts":{"max-size":"20m","max-file":"5"}}` qo'shing va Docker'ni qayta ishga tushiring (yangi konteynerlar uchun).
- Loglarda telefon, OTP va token bo'lmasligi kerak; yangi `Log::...` yozganda shuni tekshiring.

## 4. Zaxira nusxa va tiklash

**Nima zaxiralanadi.** Bu bo'lim kunlik `pg_dump` haqida: u M3 dan keyin ham ikkinchi himoya qatori bo'lib qoladi (jismoniy buzilish, PITR ishlamay qolgan holat, Postgres versiyasi almashganda). Bazani istalgan daqiqaga qaytarish uchun 17–18-bo'limlarga qarang. PostgreSQL (barcha buyurtmalar, moliya, foydalanuvchilar) `pg_dump --format=custom` bilan (siqilgan, `.dump`), yonida `.sha256`. Yuklangan rasmlar (`backend_storage` volume) alohida (pastda). Redis'dagi narsa (kesh, sessiya, navbat) zaxiralanmaydi: tiklash shart emas.

**Avtomatik zaxira.** `backup` xizmati `docker compose up -d` bilan ishga tushadi: har kuni `BACKUP_TIME` (UTC, standart 21:30 = Toshkent 02:30; M3 gacha 03:00 edi) da va xizmat ishga tushganda dump oladi, `BACKUP_HOST_DIR` (standart `./backups`) ga yozadi, `BACKUP_RETENTION_DAYS` (14) kundan eskilarini o'chiradi. Sozlamalar ildizdagi `.env` da. Log: `docker compose logs backup`. **Mavjud o'rnatishlar:** ildizdagi `.env` eski `.env.example` dan nusxalangan bo'lsa unda `BACKUP_TIME=03:00` yozilgan va u o'zgarmaydi (03:00 UTC = Toshkent 08:00: savdo boshlanayotgan payt). Ko'chirish: `.env` da `BACKUP_TIME=21:30` qiling va `docker compose up -d backup`. Shu vaqtda ketma-ket: uzluksiz zaxira (yoqilgan bo'lsa), `pg_dump` (endi `--load-via-partition-root` bilan: oylik jurnallar istalgan bo'linma tuzilmasiga tiklanadi), jurnallar arxivi (20-bo'lim).

**Qo'lda zaxira.** Deploy/migratsiya oldidan ham bitta oling (`backup` xizmati shu konteynerda, bazaga o'zi ulanadi):
```bash
docker compose exec backup sh /usr/local/bin/backup.sh
```

**Server tashqarisiga nusxa (majburiy deb hisoblang): S3-mos xotira.** Server disk'i yo'qolsa shu serverdagi zaxira ham yo'qoladi. `backup` obrazida (`infra/backup/Dockerfile`: `postgres:17-alpine` + qat'iy versiyali `rclone`) tashqi nusxa tayyor: ildizdagi `.env` ga to'rt qiymatni yozsangiz, har bir muvaffaqiyatli dump (va `.sha256`) S3-mos xotiraga (AWS S3, Cloudflare R2, Backblaze B2, MinIO, ...) yuklanadi. To'rttasi ham bo'sh bo'lsa hech narsa qilinmaydi.

| O'zgaruvchi | Ma'nosi |
|---|---|
| `BACKUP_S3_ENDPOINT` | Provayderning S3 manzili, masalan `https://s3.eu-central-1.amazonaws.com` yoki `https://<account>.r2.cloudflarestorage.com` |
| `BACKUP_S3_BUCKET` | Oldindan yaratilgan bucket (skript bucket yaratmaydi) |
| `BACKUP_S3_ACCESS_KEY`, `BACKUP_S3_SECRET` | Faqat shu bucket'ga kalit (`$` belgisiz) |
| `BACKUP_S3_REGION` | Ixtiyoriy (ba'zi provayderlar talab qiladi: `auto`, `eu-central-1`) |
| `BACKUP_S3_PREFIX` | Ixtiyoriy papka, masalan `rizqim/production` |
| `BACKUP_S3_RETENTION_DAYS` | Ixtiyoriy: S3 dagi shu kundan eskilarini skript o'zi o'chiradi (kalitda o'chirish huquqi kerak) |

Yuklash xato bersa (tarmoq, noto'g'ri kalit) mahalliy zaxira saqlanadi va skript `2` kodi bilan tugaydi (`docker compose logs backup` da `XATO: S3 ga yuklash`); to'rt asosiy qiymatdan faqat bir qismi berilsa ham shunday (S3 o'chiq, ogohlantirish chiqadi). Mahalliy aylanish (`BACKUP_RETENTION_DAYS`) va `sha256` tekshiruvi o'zgarmagan. Yoqqandan keyin tekshiring: `docker compose up -d --build backup`, so'ng `docker compose exec backup sh /usr/local/bin/backup.sh` va `docker compose exec backup sh /usr/local/bin/backup.sh --list-remote`.

**S3 dagi eski nusxalarni o'chirish (retention).** *M3 dan keyin muhim:* kunlik dump'lar, jurnallar arxivi (`archive/`, 20-bo'lim) va uzluksiz zaxira (`pitr/`, 17-bo'lim) bitta `BACKUP_S3_PREFIX` ostida turishi mumkin. **Butun bucket yoki prefiksga lifecycle o'chirish qoidasi qo'ymang**: u `archive/` (hech qachon o'chirilmasligi kerak) va `pitr/` (pgBackRest o'zi boshqaradi) fayllarini ham o'chirib yuboradi. Uzluksiz zaxira uchun alohida bucket oching (`PITR_S3_*`, kalitda o'chirish huquqi bilan: pgBackRest eski nusxalarni o'zi o'chiradi). Kunlik dump'lar uchun lifecycle qoidasini faqat `archive/` papkasini qamramaydigan qilib qo'yish mumkin bo'lsa qo'ying; bo'lmasa `BACKUP_S3_RETENTION_DAYS` ishlating (u faqat `rizqim-*.dump` fayllarini o'chiradi, lekin kalitga o'chirish huquqini talab qiladi). Quyidagi tavsiya shu shartlar bajarilganda amal qiladi: eng xavfsiz yo'l bucket'ning **lifecycle qoidasi** (masalan, 30–90 kundan keyin o'chirish; AWS S3: Management > Lifecycle rules, R2: Settings > Object lifecycle rules, B2: Lifecycle Settings). Shunda `BACKUP_S3_ACCESS_KEY` ga o'chirish huquqi kerak emas: server buzilsa ham tajovuzkor tashqi nusxalarni o'chira olmaydi (faqat yozish va o'qish huquqi yetadi; ransomware'dan himoya). Bucket versiyalash (versioning) yoqilgan bo'lsa, eski versiyalar uchun ham qoida qo'ying. `BACKUP_S3_RETENTION_DAYS` faqat lifecycle imkoni bo'lmagan provayderlar uchun; u kalitga o'chirish huquqini talab qiladi. Tashqi saqlash muddati mahalliydan uzun bo'lsin (masalan, mahalliy 14 kun, S3 da 60 kun).

**S3 dan tiklash.** Dump'ni olib, odatdagi tartibda tiklang (`restore.sh` `.sha256` ni tekshiradi):
```bash
docker compose exec backup sh /usr/local/bin/backup.sh --list-remote
docker compose exec backup sh /usr/local/bin/backup.sh --fetch rizqim-rizqimbot-<vaqt>.dump   # /backups ga yuklab oladi
docker compose exec -it backup restore.sh /backups/rizqim-rizqimbot-<vaqt>.dump rizqimbot_restore
```

**Muqobil.** `BACKUP_OFFSITE_CMD` har dump'dan keyin `sh -c` bilan **konteyner ichida** ishga tushadi, fayl yo'li `$BACKUP_FILE` da (konteynerda `rclone` bor, lekin o'zingiz sozlashingiz kerak: `RCLONE_CONFIG_*` env yoki fayl); xato bersa zaxira saqlanadi, skript `2` kodi bilan tugaydi. Yoki `BACKUP_HOST_DIR` papkasini serverdagi cron (`rclone`/`rsync`) ko'chirsin. S3 va `BACKUP_OFFSITE_CMD` birga ishlatilsa ikkalasi ham bajariladi.

**Yuklangan rasmlar (storage).**
```bash
docker compose exec -T backend tar czf - -C /var/www/html/storage/app . > backups/storage-$(date +%F).tar.gz
```

### Tiklash (runbook)

`scripts/restore.sh [--yes] [--allow-live] <fayl.dump> <maqsad-baza>`. Fayl `.sha256` bilan tekshiriladi; mavjud baza ustiga yozishda bazaning nomini yozib tasdiqlash kerak; tiklash bitta tranzaksiyada (xato bo'lsa baza o'zgarmaydi).

1. **Avval boshqa nomli bazaga tiklab ko'ring** (ish bazasiga tegmaydi):
   ```bash
   docker compose exec -it backup restore.sh /backups/rizqim-rizqimbot-<vaqt>.dump rizqimbot_restore
   docker compose exec postgres psql -U rizqimbot -d rizqimbot_restore -c 'select count(*) from orders'
   ```
2. **Ish bazasini almashtirish** (faqat haqiqiy avariyada):
   ```bash
   docker compose stop backend queue queue-reports queue-sweep queue-photos scheduler frontend
   docker compose exec -it backup restore.sh --allow-live /backups/<fayl>.dump rizqimbot
   # hamkor ilovasi: signal raqamlagichini oldinga surish (ilova hali yopiq paytda; sababi pastda)
   docker compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT setval('"'"'order_alerts_id_seq'"'"', nextval('"'"'order_alerts_id_seq'"'"') + 100000)"'
   docker compose up -d
   ```
   Raqamlagich nega suriladi: telefonlar chalingan signallarning raqamini (`alert_id`) eslab qoladi. Zaxiradan keyin
   `order_alerts_id_seq` orqada qoladi va yangi signal eski raqamni oladi: telefon uni «allaqachon javob berilgan» deb bilib
   **chalmaydi**. Buyruq bir marta, har qanday tiklashdan (shu yo'l yoki 18-bo'lim) keyin; takrorlansa zarari yo'q.
   `up` deploy qadamlarini (migratsiya, `queue:restart`) o'zi bajaradi. Zaxira koddan eski bo'lsa migratsiyalar yetishmagan qismini qo'llaydi.
3. **Zaxiradan keyingi yo'qotish.** (Uzluksiz zaxira yoqilgan bo'lsa yo'qotish ~1–2 daqiqa va aniq vaqtga qaytarish mumkin: 18-bo'lim.) Dump olingandan keyingi buyurtmalar/to'lovlar tiklanmaydi: Click/Payme kabinetidan shu oraliqdagi to'lovlarni solishtiring, kerak bo'lsa qo'lda kiriting. Telegram webhook qayta o'rnatiladi (`up` da avtomatik).

**Oyiga bir marta mashq qiling:** uzluksiz zaxira mashqi o'zi ishlaydi (19-bo'lim); kunlik dump'ni esa qo'lda sinang: eng yangi dump'ni `..._restore` bazasiga tiklab, jadvallardagi qatorlar sonini ish bazasi bilan solishtiring, so'ng `drop database` qiling. Tiklanmaydigan zaxira zaxira emas.

## 5. Nimani kuzatish kerak

| Nima | Qanday | Ogohlantirish sharti |
|---|---|---|
| Ilova tirikmi | Tashqi uptime monitor (UptimeRobot, Better Stack) `https://<domen>/api/v1/health` ga har 1 daqiqada (raqamlar kerak bo'lsa `X-Health-Token` header'i bilan) | HTTP `200` emas (503 yoki javob yo'q) bo'lsa darhol |
| Fon ishlari | Shu monitorda kalit so'z `"status":"ok"` | 5 daqiqa `ok` bo'lmasa (scheduler/navbat muammosi) |
| Xatolar | Sentry (1-bo'lim) | Yangi xato turi, xatolar keskin oshishi |
| Navbat | `/health` dagi `default_backlog`, `reports_backlog`, `sweep_backlog` (S to'lqini: tannarx va ombor hisobi navbati, 45-bo'lim; ichki tarmoqdan yoki `X-Health-Token` bilan) va `reports_oldest_age_seconds`, `sweep_oldest_age_seconds` (V to'lqini: eng eski tayyor vazifa necha soniyadan beri kutmoqda; 45.5); hamkor ilovasi birorta do'konda yoqilgan bo'lsa `alerts_oldest_age_seconds` (signal navbati; `PARTNER_ALERTS_QUEUE=alerts` bo'lsa `alerts_backlog` ham): 2 daqiqadan oshsa `degraded` (21-bo'lim); `failed_jobs` jadvali: `docker compose exec -u www-data backend php artisan queue:failed` | Backlog o'smoqda; `failed_jobs` bo'sh emas |
| Moliyaviy xato | Settlement xatolari `TELEGRAM_SUPERADMIN_CHAT_ID` ga keladi; `php artisan orders:retry-settlements` (belgisiz buyurtma — avval moliya tuzatishlarini tekshirib, `--confirm-unbooked` bilan; «Kechikkan to'lovning hisob-kitobi yiqilsa») | Har bir xabar |
| Zaxira yangiligi | `find backups -name '*.dump' -mmin -1560 \| grep -q .` (26 soat ichida dump bor) cron'da | Dump yo'q yoki `docker compose logs backup` da `XATO` |
| Disk | `df -h`, `docker system df`; Postgres volume va `backups/` hajmi | 80% dan oshsa |
| Redis xotira | `docker compose exec redis redis-cli info memory` (parol bo'lsa `-a`) | `used_memory` konteyner xotirasiga yaqinlashsa. `maxmemory-policy` ni `allkeys-*` qilmang (navbat kalitlari o'chadi) |
| Konteynerlar | `docker compose ps` (`unhealthy`, qayta ishga tushish soni) | Har qanday `unhealthy` |
| Real-time (Reverb) | `docker compose ps reverb` (healthcheck `GET /up`); `failed_jobs` dagi `Illuminate\Broadcasting\BroadcastEvent` | `reverb` `unhealthy`; `BroadcastEvent` joblari muvaffaqiyatsiz (6-bo'lim) |
| Uzluksiz zaxira (PITR) | Markaz: Monitoring → Holat → «Uzluksiz zaxira»; `scripts/pitr-restore.sh --info` (17-bo'lim) | Oxirgi o'zgarishlar omborga 5 daqiqadan eski; `wal_archive` ogohlantirishi |
| Tiklash mashqi | Markaz: «Tiklash mashqi» kartasi; oyiga bir marta o'zi ishlaydi (19-bo'lim) | Mashq 35 kundan beri o'tmagan yoki muvaffaqiyatsiz |
| Jurnallar bo'limlari | `php artisan db:partitions:status` (20-bo'lim) | Oldinda 2 oydan kam; `Hammasi joyida.` emas |
| Server butunlay o'chgan | Tashqi kuzatuvchilar: UptimeRobot va healthchecks.io (21-bo'lim) | Ichkaridan hech narsa ogohlantirmaydi: ikkalasini ulang |
| Sertifikat | Reverse proxy'dagi TLS muddati (Telegram webhook va Mini App faqat HTTPS) | 14 kun qolganda |

**Birinchi yordam.** Hamma narsa to'xtagan bo'lsa: `curl -i https://<domen>/api/v1/health` > `fail` bo'lsa `database`/`redis` qaysi biri; `docker compose ps`; `docker compose logs --tail=200 backend`. Bazani buzgan deploy bo'lsa: kodni qaytaring (`docs/DEPLOY.md`, 7-bo'lim), kerak bo'lsa 4-bo'limdagi tiklash. Ma'lumot yo'qolgan yoki buzilgan bo'lsa: 18-bo'lim (istalgan daqiqaga qaytarib tiklash).

## 6. Real-time (Laravel Reverb)

Sozlash va kanallar: `docs/DEPLOY.md`, 9-bo'lim. Reverb ixtiyoriy qatlam: ishlamay qolsa buyurtmalar, to'lovlar va Telegram xabarlari odatdagidek ishlaydi, Mini App esa so'rov (polling) bilan yangilanadi. Shuning uchun u `/health` ga kiritilmagan (backend'ni nosog'lom qilmaydi).

| Holat | Belgisi | Nima qilish |
|---|---|---|
| `reverb` konteyneri to'xtagan / `unhealthy` | Mini App'da yangilanishlar faqat so'rov bilan; DevTools'da `wss://.../app/...` ulanmaydi (502) | `docker compose logs --tail=200 reverb`; `docker compose up -d reverb` |
| Backend Reverb'ga yoza olmayapti | `failed_jobs` da `BroadcastEvent` (`cURL error`, `401`/`Invalid auth signature`; `broadcasts` navbati, bitta urinish), Sentry'da `BroadcastException`. API so'rovlari baribir muvaffaqiyatli tugaydi | Kalitlar backend va `reverb` da bir xilmi (`REVERB_APP_ID`/`KEY`/`SECRET`), `REVERB_HOST`/`PORT` to'g'rimi. Eski hodisalarni qayta yuborish shart emas (mijozlar baribir qayta so'raydi): `php artisan queue:forget <id>` yoki `queue:flush` |
| Obuna `403` | Mini App ulanadi, lekin kanalga qo'shilmaydi | Foydalanuvchining roli, `store_id`, `branch_id` kanalga mos emas (`routes/channels.php`); do'konsiz xodimni `user:assign-role` bilan biriktiring |
| WebSocket tez-tez uzilyapti | DevTools'da qayta ulanishlar | Tashqi proksi `/app/` uchun `Upgrade`/`Connection` va `proxy_read_timeout` (≥ 120 s) ni o'tkazayotganini tekshiring |
| Ekran eski holatda qolyapti, deb shubha (M2 `ETag`) | Klient `304` olyapti, lekin ma'lumot o'zgargan | `backend/.env` da `CONDITIONAL_GET_ENABLED=false`, `docker compose up -d --force-recreate backend`: har so'rov yana to'liq javob. Sababini (yozuv tokenni almashtirmagan jadval) `App\Domain\Realtime\RevisionMap` da toping. Kuzatish: nginx access logda `304` ulushi (`GET /api/v1/pos/floor` va boshqalar, [API.md](API.md) 7.1) |
| Real-time'ni vaqtincha o'chirish | — | Ildiz `.env` da `BROADCAST_CONNECTION=null`, so'ng `docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler` |

**M2: o'zgarish tokenlari (`ChangeRevision`).** Har filial, do'kon va mijoz uchun Redis'da bitta raqamli token (`rev:b:{id}`, `rev:s:{id}`, `rev:u:{id}`, cache prefiksi bilan). Ekran ko'rsatadigan jadvalga har yozuv (Eloquent, ommaviy `update`, `DB::table`, pivot) tranzaksiya commit bo'lgach tokenni +1 qiladi: qoidalar `backend/app/Domain/Realtime/RevisionMap.php` da, **sxemadagi har jadval** ro'yxatda bo'lishi shart (`RevisionMapCoverageTest`: yangi migratsiya jadvalni tasniflamasa test yiqiladi). Menyu, stop-list, do'kon/filial sozlamasi do'kon tokenini va uning hamma filialini o'zgartiradi; buyurtma, schyot, to'lov, stol, smena, bron, navbat — filial tokenini va mijozning tokenini. Qurilmaning `last_seen_at` kabi "tiriklik" belgilari tokenni o'zgartirmaydi.

- **Oddiy savdo faqat sotgan filialni o'zgartiradi** (review M2 R3-1, `RevisionMap::NARROW_COLUMNS` da har ekran bo'yicha sabab). Hisob-kitob ustunlari (`stores.debt_balance`, `wallet_balance`, `subscription_debt`) va `store_transactions` / `store_wallet_transactions` qatorlari hech qaysi tokenni o'zgartirmaydi; faqat qarz qulfi (`is_order_locked`, market do'kon hujjatida) almashsa do'kon va hamma filial o'zgaradi (status o'zgarishi — doim). Qoldiq (`product_variants.stock`) hech qaysi filial ekranida ko'rinmaydi (POS menyusida yo'q): qoldiq oldin yoki keyin `REALTIME_EXACT_STOCK_BELOW` (20) yoki undan kam bo'lsa faqat do'kon tokeni o'zgaradi (Mini App menyusidagi qoldiq shu chegaragacha aniq, "tugadi" va "yana bor" darhol); undan yuqorida menyu ko'rsatgan qoldiq haqiqiydan katta bo'lishi mumkin (savat chegarasi; checkout jonli qatorni tekshiradi). Qozon (`menu_batches.quantity_left`): sotgan filial, chegarada esa do'kon ham. Natija: 3 filialli do'konda sotuv boshqa filiallarning 304 ulushiga ta'sir qilmaydi; sotuv boshiga Redis'ga 1–2 skript chaqiruv (oldin 5–10 INCR).
- **Arzon yozish.** Tranzaksiyaga bitta after-commit chaqiruv; kutilayotgan doiralar takrorsiz to'plam; filiallar ro'yxati flush'da bitta SQL; inkrementlar Redis'ga bitta Lua skriptda (5 000 kalitgacha). Platforma ma'lumoti (`categories`, `regions`, `settings` ...) 1 000 do'kon × 2 filialda: yozuv boshiga 1 SQL va 1 Redis chaqiruv (oldin 2 006 SQL, 6 003 buyruq); 300 ta yozuvli tranzaksiya xotirada bitta bayroq saqlaydi.
- **Redis yozuvni rad etsa ham eski token qaytmaydi** (review M2 R1-2). INCR rad etilsa (`maxmemory` + `noeviction`, timeout) kalitlar o'chiriladi (`DEL` to'la Redis'da ham ishlaydi): keyingi o'qish yangi tasodifiy token, klient to'liq o'qiydi. `DEL` ham o'tmasa doira shu jarayonda "hal qilinmagan" bo'lib qoladi: har o'qish yangi token beradi, keyingi flush, o'qish yoki so'rov oxiri kalitni o'chiradi. So'rov INCR ham, DEL ham o'tmay tugasa, o'chirish bazaga qarz bo'lib yoziladi va Redis qaytgach birinchi bo'lib bajariladi (53-bo'lim). Bu yozuv ham o'tmasa, eski tokenni klientlarning `If-None-Match` siz xavfsizlik so'rovi (live: 60 s) va ETag umri chegaralaydi.
- Token yo'q bo'lsa (TTL 7 kun, Redis tozalangan) tasodifiy yangisi beriladi: klient bir marta to'liq o'qiydi. Redis ishlamasa har o'qish yangi token (hamma to'liq o'qiydi, eski ekran yo'q; yuk vaqtincha M2 dan oldingidek). Ekran eskirgan deb shubha bo'lsa: `CONDITIONAL_GET_ENABLED=false` (yuqoridagi jadval) va `RevisionMap` dagi qoidani tekshiring.
- **Do'kon tokeni nimani oshkor qiladi** (review M2 R2-2). Buyurtma va hisob-kitob uni o'zgartirmaydi. Hali o'zgartiradi: menyu/stop-list/sozlama tahriri, har sharh (`store_ratings`, sharhlar soni baribir ochiq), qarz qulfi almashishi, chegaradagi qoldiq va qozon sotuvlari (variant/qozon boshiga to'ldirishgacha eng ko'pi ~20 ta) va qozon tugashi. Mijozga do'kon doirasining xom tokeni berilmaydi ([API.md](API.md) 7.1); menyu hujjatidagi `stock` raqamining o'zi esa sotuvni ko'rsatadi (mijoz kontrakti, o'zgartirilmagan).

**Heartbeat va sog'liq.** Scheduler har `REALTIME_HEARTBEAT_SECONDS` (30) da `broadcasts` navbatiga `SendRealtimeHeartbeat` qo'yadi; u Reverb'dan band kanallar ro'yxatini oladi va har `pos-branch.*`, `branch.*`, `store.*` kanaliga `realtime.heartbeat` (`{"at","interval","rev"}`) yuboradi. Bu har event yuradigan yo'lning o'zi (scheduler → navbat → ishchi → Reverb), shuning uchun "soketlar ochiq, eventlar kelmaydi" holati ko'rinadi: klient 3 interval (90 s) jim qolsa tez so'rovga o'tadi. Server tomoni: oxirgi muvaffaqiyatli heartbeat `REALTIME_HEARTBEAT_STALE_SECONDS` (120) dan eski yoki `broadcasts` navbati `REALTIME_QUEUE_BACKLOG_THRESHOLD` (500) dan uzun bo'lsa real-time **degraded**: `GET /api/v1/realtime` `live: false` beradi, `reverb` konteyneri `unhealthy` (`php artisan realtime:health`; `REVERB_SCALING_ENABLED` bilan Redis'ni ham tekshiradi). Qo'lda: `docker compose exec -u www-data reverb php artisan realtime:health`. `/health` ga kiritilmagan: real-time ishlamasa hech narsa to'xtamaydi.

**Kanal obunasi keshi.** `POST /api/broadcasting/auth`: shu token shu kanalga ruxsat olgan bo'lsa, `REALTIME_AUTH_CACHE_SECONDS` (60) davomida qayta obuna Redis'dan imzolanadi (baza va token tekshiruvisiz, 2 ta Redis o'qishi; faqat `pos-branch`, `branch`, `store`, `user`, `courier` kanallari, `platform.ops` emas, rad javobi keshlanmaydi; daqiqasiga 60 ta cheklovi keshdan ham xuddi shu hisobda). Har ruxsat o'z "epoxa"larini eslaydi: token, foydalanuvchi yoki terminal, PIN sessiya bog'langan terminal, do'kon (ruxsat sozlamalari) va umumiy epoxa. Yozuv faqat o'zgargan qatorlarnikini commit bilan almashtiradi: token yangilansa yoki o'chirilsa — faqat shu token, rol/do'kon/filial o'zgarsa — shu foydalanuvchi, terminal uzilsa — shu terminal va uning PIN sessiyalari, ruxsat sozlamasi (qo'shish ham) — shu do'kon; filial boshqa do'konga o'tsa yoki qatorlar aniqlanmasa — hammasi (review M2 R2-4: oldin har 15 daqiqalik token yangilanishi butun platformadagi ruxsatlarni bekor qilardi). Muddati o'tgan token (`expires_at`, `SANCTUM_TOKEN_EXPIRATION`) keshdan imzolanmaydi (R2-5). Kanal qarori faqat shu jadvallarga bog'liq (tarif moduli, do'kon statusi emas), boshqa hollarni TTL (60 s) chegaralaydi; do'kon tekshiruvchisi hisobi (`is_app_review`) sozlama bilan yopilgani uchun hech qachon keshlanmaydi (ochiq soket esa, avvalgidek, yopilguncha kanalda qoladi). `0` keshni o'chiradi.

**O'lcham (1 000 do'kon).** Do'konga ~7 ulanish (2 kassa, KDS, 3 ofitsiant, mijoz ekrani) + ochiq panel/Mini App: ~7 000–10 000 soket. Bitta Reverb jarayoni (ext-uv) ~10 000 gacha; har soket bitta fayl deskriptori (`nofile` 65536). Heartbeat: band kanal soni / 10 ta HTTP so'rov har 30 s da (1 500 kanal ≈ 5 so'rov/s, `broadcasts` navbatida bitta job). **Reverb qayta ishga tushishi = qayta ulanish to'lqini:** hamma klient bir vaqtda qayta ulanadi va obunani qayta imzolatadi (kesh shu to'lqin uchun). Klientlar: POS ilovalari (`packages/dart/rizqim_api` `Backoff`) 1 s dan 30 s gacha eksponensial, ±20% jitter — birinchi urinish ~1 s da hammada bir vaqtda; Mini App va panel `pusher-js` ning o'z qayta ulanishi (jitter yo'q). Stage B: birinchi qayta ulanishni 0–10 s oralig'iga tarqatish. Reverb'ni ish vaqtida qayta ishga tushirmang.

Loglar: `docker compose logs -f reverb` (ulanishlar sonini ko'rish uchun vaqtincha `php artisan reverb:start --debug`). Hodisalarda shaxsiy ma'lumot yo'q (faqat buyurtma `uuid`, holat va id'lar), shuning uchun Reverb loglari maxfiy emas. Yangi kod bilan Reverb `docker compose up -d --build` da qayta yaratiladi.

**Ko'p ulanish (ext-uv, nofile).** Reverb ReactPHP event loop'ida ishlaydi. Standart `stream_select()` loop bitta jarayonda ~1000 ulanishdan keyin ishdan chiqadi (PHP'ning `FD_SETSIZE` chegarasi), shuning uchun backend obraziga `ext-uv` (libuv, uv-0.3.0; `redis` bilan birga `backend/docker/ext` dagi PECL arxividan yig'iladi, shuning uchun pecl.php.net ishlamay qolsa ham obraz yig'iladi) o'rnatilgan: ReactPHP uni o'zi tanlaydi, kodni o'zgartirish shart emas. Tekshirish: `docker compose exec reverb php -m | grep -x uv` va `docker compose exec reverb php -r 'require "vendor/autoload.php"; echo get_class(React\EventLoop\Loop::get());'` (`React\EventLoop\ExtUvLoop` chiqishi kerak; `StreamSelectLoop` bo'lsa kengaytma yuklanmagan). Har ulanish bitta fayl deskriptori, shuning uchun `reverb` xizmatida `ulimits.nofile` = 65536 (`docker-compose.yml`); hisob: `docker compose exec reverb sh -c 'ls /proc/1/fd | wc -l'`. Bitta jarayon ~10 000 ulanishgacha mo'ljallangan; undan ko'pi uchun Reverb'ni gorizontal masshtablash kerak (`REVERB_SCALING_ENABLED`, Redis pub/sub: `config/reverb.php`) va tashqi proksida `worker_connections`/`ulimit -n` ni oshirish. Obrazni qayta yig'ing (`docker compose build --no-cache backend`), so'ng `docker compose up -d`.


## 7. PostgreSQL versiyasi (17)

Hamma joyda bir xil major versiya: `docker-compose.yml` (`postgres` obrazi `infra/postgres/Dockerfile` da `FROM postgres:17-alpine`, `backup`: `postgres:17-alpine`), `infra/backup/Dockerfile` va CI (`postgres:17`). `pg_dump` server versiyasidan eski bo'lmasligi kerak, shuning uchun `backup` obrazi har doim `postgres` bilan bir xil major versiyada bo'lsin; versiyani oshirsangiz to'rttasini birga o'zgartiring. 16 dan 17 ga o'tish (pastda) uzluksiz zaxirani (17-bo'lim) yoqishdan **oldin** bajariladi: PITR yoqilgandan keyin major versiya almashsa pgBackRest'da `stanza-upgrade` kerak bo'ladi: bu yo'l M3 da mashq qilinmagan, texnik yordamchi bilan rejalashtiring.

**Mavjud deployment (16 yoki undan eski) 17 ga o'tishi.** Docker `postgres_data` volume'idagi fayllar major versiyalar orasida mos emas: eski volume bilan `postgres:17` ishga tushmaydi (`database files are incompatible with server`). `docker compose pull`/`up --build` dan **oldin** quyidagini bajaring (dump/restore; ma'lumot hajmi kichik va o'rta bo'lsa eng sodda va ishonchli yo'l):

```bash
# 1. Eski versiya ishlayotganda: yangi zaxira + to'liq SQL dump (server tashqarisiga ham nusxa oling)
docker compose exec backup sh /usr/local/bin/backup.sh
docker compose stop backend queue queue-reports queue-sweep queue-photos scheduler reverb frontend      # yozuvlar to'xtasin
docker compose exec -T postgres sh -c 'pg_dumpall -U "$POSTGRES_USER"' > pg-upgrade-$(date +%F).sql
# 2. Eski volume'ni ARXIVLANG (o'chirmang), yangisini 17 bilan yarating
docker compose down
docker volume ls | grep postgres_data                        # nomi: <loyiha>_postgres_data
docker run --rm -v <loyiha>_postgres_data:/v -v "$PWD":/b alpine tar czf /b/postgres_data-16.tar.gz -C /v .
docker volume rm <loyiha>_postgres_data
# 3. Kodni yangilab (postgres:17-alpine), faqat postgres'ni ko'taring va dump'ni yuklang
git pull
docker compose up -d postgres
docker compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d postgres' < pg-upgrade-<sana>.sql
# 4. Hammasini ko'taring va tekshiring
docker compose up -d --build
curl -fsS http://127.0.0.1:8000/health
```

`pg_dumpall` yuklashda "role ... already exists" va "database ... already exists" xatolari normal (rol va baza `POSTGRES_USER`/`POSTGRES_DB` bilan oldindan yaratilgan, qolgan hammasi yuklanadi); boshqa xatolar bo'lsa to'xtating va dump'ni tekshiring.

Katta bazada `pg_upgrade` (`--link`) tezroq, lekin ikkala versiyaning binarlari bir muhitda kerak (masalan `tianon/postgres-upgrade:16-to-17` obrazi); bunda ham avval to'liq zaxira oling va birinchi marta staging'da sinang. Yuqoridagi `pg_dumpall` yo'li uchun 5–15 daqiqalik to'xtash rejalashtiring (hajmga qarab). 17 dan keyin: `docker compose exec postgres psql -U <user> -d <baza> -c 'ANALYZE'` (statistika `pg_dumpall` bilan ko'chmaydi). Migratsiyalar va testlar versiyaga bog'liq emas (standart SQL va `CREATE INDEX CONCURRENTLY`; CI 17 da yuradi). Orqaga qaytish: arxivlangan `postgres_data-16.tar.gz` ni qaytarib, kodni eski commit'ga o'tkazing.

## 8. Feature flaglar (Laravel Pennant)

Yangi imkoniyatni hamma restoranga birdan emas, avval bitta restoranda yoqish uchun. Flaglar bitta joyda e'lon qilinadi: `backend/app/Features/Features.php` (`FLAGS` ro'yxati: nom, tavsif, standart qiymat). Qiymatlar `features` jadvalida (Pennant `database` drayveri), **restoran (Store) bo'yicha**; restoranga alohida qiymat berilmagan bo'lsa flagning standart qiymati ishlaydi.

- **Yoqish/o'chirish:** boshqaruv markazi, Tizim → Tizim sozlamalari → **Funksiyalar** — restoranlar jadvali, har flag uchun tugma (sabab va 6 xonali kod bilan, jurnalga yoziladi); "Standartga qaytarish" restoranning qo'lda qiymatini o'chiradi.
- **Mijozlar uchun:** `GET /api/v1/features` (kirgan foydalanuvchining restorani bo'yicha) `{"success":true,"data":{"features":{"new-checkout-copy":false}}}` qaytaradi; yo'q flag = o'chiq deb hisoblang.
- **Kodda:** `Feature::active('nom')` (foydalanuvchining restorani bo'yicha) yoki `Feature::for($store)->active('nom')`. Yangi flag: `Features::FLAGS` ga qator qo'shing. Flag to'liq yoyilgach uni ro'yxatdan va kod tekshiruvlaridan olib tashlang, `php artisan pennant:purge nom` bilan jadvaldagi qiymatlarni tozalang.
- Pennant qiymatni birinchi tekshiruvda hisoblab jadvalga yozadi: kodda **standart qiymatni** keyin o'zgartirsangiz, allaqachon yozilgan restoranlarga ta'sir qilmaydi (`pennant:purge nom` yoki markazda "Standartga qaytarish").

## 9. Tokenlarni tozalash

Eski tokenlarni scheduler `auth:prune-tokens` buyrug'i bilan o'zi tozalaydi (u POS/KDS terminal tokenlarini o'chirmaydi). **`php artisan sanctum:prune-expired` ni qo'lda ishga tushirmang:** u `SANCTUM_TOKEN_EXPIRATION` dan eski barcha tokenlarni, shu jumladan terminal tokenlarini o'chiradi va har bir POS/KDS terminal ulanishdan chiqib, qayta ulash kodini talab qiladi. Token muddatlari (`AUTH_*`) `backend/.env.example` va `docs/AUTH.md` da.

## 10. Boshqaruv markazi: birinchi superadmin va yo'qolgan 2FA (P4-11)

**Birinchi superadmin** (yoki boshqa jamoa a'zosi) serverda yaratiladi:

```bash
cd backend
php artisan rizqim:admin:create boss@rizqim.uz "Bosh admin"            # superadmin
php artisan rizqim:admin:create op@rizqim.uz "Navbatchi" --role=operator
php artisan rizqim:admin:create ali@rizqim.uz "Ali" --role=operator,sales   # bir nechta rol: ruxsatlari qo'shiladi
```

Buyruq bir martalik taklif havolasini chiqaradi (`{ADMIN_APP_URL}/invite/...`, 72 soat). Uni egasiga xavfsiz
yo'l bilan bering: havolani ochgan odam parol (kamida 12 belgi) qo'yadi va Google Authenticator'da 2FA ni yoqadi
(24 soat ichida, pastda).
Havola faqat bir marta ko'rsatiladi; yo'qolsa, boshqa superadmin Tizim → Jamoa'da "Taklifni qayta berish" qiladi.
Keyingi a'zolarni superadmin markazning o'zidan taklif qiladi. Yaratish jurnalga `admin.cli.member_created` bo'lib
yoziladi. `ADMIN_APP_URL` `.env` da admin ilova manzili bo'lishi kerak.

**2FA o'rnatish oynasi.** 2FA'si yo'q a'zo uni faqat **24 soatlik oyna** ichida o'rnatadi: oynani taklifni qabul
qilish yoki 2FA'ni tiklash ochadi, 2FA yoqilganda yopiladi (`users.two_factor_setup_allowed_until`). Oynadan tashqarida
to'g'ri parolning o'zi hech narsa ochmaydi: markaz `403 setup_not_allowed` qaytaradi. Sabab: parolni topib olgan odam o'z telefonidagi ilovani hisobga ulab
olmasin. Oyna o'tib ketsa — taklifni qayta berish yoki 2FA'ni qayta tiklash.

**Mavjud superadmin'lar (eski `super_admin`) va 2FA'siz a'zolar.** Ular jamoaga avtomatik o'tgan, lekin endi faqat
parol bilan 2FA o'rnatolmaydi. Deploydan keyin ro'yxatni oling va har biriga yangi taklif havolasi bering:

```bash
php artisan rizqim:admin:invite --without-2fa                # 2FA'siz faol a'zolar ro'yxati
php artisan rizqim:admin:invite boss@rizqim.uz --reason="2FA ni yoqish"
```

Havola (72 soat, bir marta ko'rsatiladi) yangi parol qo'ydiradi, a'zoning barcha sessiyalarini yopadi va 2FA
o'rnatishga olib boradi (24 soat ichida). Uni egasiga xavfsiz yo'l bilan bering; jurnalga `admin.cli.member_reinvited`
yoziladi. Boshqa superadmin markazda Tizim → Jamoa → "2FA ni tiklash" ni ham bosishi mumkin: u ham 24 soatlik oynani
ochadi (a'zo eski paroli bilan kiradi). Shu buyruq unutilgan parol uchun ham (2FA'si bor a'zoda 2FA o'zgarmaydi).

**Telefon va zaxira kodlari yo'qolgan bo'lsa:** avval boshqa superadmin Tizim → Jamoa → "2FA ni tiklash" qiladi.
Hech kim qolmagan bo'lsa (yagona superadmin), serverda:

```bash
php artisan rizqim:admin:reset-2fa boss@rizqim.uz --reason="Telefon yo'qoldi"
```

Bu 2FA kaliti va zaxira kodlarini o'chiradi, a'zoning barcha sessiyalarini yopadi, 24 soatlik o'rnatish oynasini ochadi
va jurnalga `admin.cli.2fa_reset` (sabab bilan) yozadi. A'zo shu 24 soat ichida kirib, 2FA ni qaytadan o'rnatadi. Buni
faqat egasining shaxsini boshqa yo'l bilan (qo'ng'iroq, uchrashuv) tekshirgandan keyin qiling.

**Kirishni bloklash.** Bitta hisob + bitta manzil (IPv6 da butun `/64` tarmoq) dan 5 ta noto'g'ri parol yoki kod —
15 daqiqa; hisob bo'yicha barcha manzillardan jami 15 ta noto'g'ri parol (yoki 15 ta kod) — hisob 15 daqiqaga hamma
joydan bloklanadi (to'g'ri parol bilan ham). Qo'lda
ochish kerak bo'lsa: kesh (Redis) dagi `admin-login:*` kalitlari. Jamoa a'zosiga tegishli bo'lmagan email bilan
urinishlar jurnalga emas, ilova logiga yoziladi (daqiqasiga ko'pi bilan 30 qator, emailsiz).

**Backend porti.** `BACKEND_PORT` standart bo'yicha faqat `127.0.0.1` da ochiladi (`BACKEND_BIND`, ildiz `.env`):
`/up` (va kerak bo'lsa `/health`) ni shu xostdagi tashqi proksi oladi; veb-panel backend'da yo'q. Backend ichki tarmoqdan kelgan `X-Forwarded-For`
ga ishonadi, shuning uchun port internetga ochiq bo'lsa (Docker userland proksisi orqali, masalan IPv6 so'rovlar)
kishi IP'sini soxtalashtirib bloklashni aylanib o'tardi. Proksi boshqa xostda bo'lsa `BACKEND_BIND` ni o'zgartiring va
portni firewall bilan yoping.

Jurnal (`audit_logs`) o'zgarmaydi: PostgreSQL trigger yozuvni yangilash va o'chirishni rad etadi. Zaxiradan
tiklash (`pg_restore`) bunga ta'sir qilmaydi.

**Bir nechta rol: migratsiya va orqaga qaytarish (Wave P).** `2026_12_05_100000_add_platform_roles_to_users_table`
migratsiyasi har bir a'zoning rolini bitta rolli to'plamga (`users.platform_roles`) ko'chiradi. Undan oldin
`users.role` va `platform_role` bir-biriga mos kelmagan qatorlarni tuzatadi va har birini logga yozadi
(`platform_roles migration: role and platform role brought into line`, `user_id`, oldin/keyin): jamoa hisobida
`users.role` ni platforma roli belgilaydi; do'kon darajasidagi hisob (`owner`, `cashier`...) do'kon rolini saqlab,
platforma rolini yo'qotadi; platforma rolisiz `super_admin` — superadmin. Deploydan keyin logni ko'zdan kechiring.

Migratsiyani orqaga qaytarish (`php artisan migrate:rollback`) har bir a'zoga **faqat asosiy rolini** qoldiradi
(`platform_role`, to'plamning birinchisi): qolgan rollar **yo'qoladi**, ularning ruxsatlari bilan. Yo'qolgan rollar
logga yoziladi (`platform_roles rollback: secondary roles dropped`, `user_id`, `kept`, `dropped`) va konsolga
chiqariladi; kerak bo'lsa ularni shu logdan qo'lda qaytaring. Orqaga qaytarishdan oldin ro'yxatni saqlab qo'ying:

```bash
psql -c "SELECT id, email, platform_roles FROM users WHERE jsonb_array_length(platform_roles) > 1"
```

## 11. Boshqaruv markazi: monitoring va ogohlantirishlar (P4-15)

Boshqaruv markazining **Monitoring** bo'limi (`docs/guides/boshqaruv-markazi.md`, "Monitoring") bu hujjatdagi tekshiruvlarni
bitta joyga yig'adi va ularga ogohlantirish qoidalarini qo'shadi.

- **Ops guruhi.** `backend/.env` da `TELEGRAM_OPS_CHAT_ID` (bo'sh bo'lsa `TELEGRAM_SUPERADMIN_CHAT_ID`) — ogohlantirishlar
  ochilganda va hal bo'lganda xabar boradigan guruh. Botni guruhga qo'shing. Bir xil muammo `MONITORING_TELEGRAM_COOLDOWN`
  (15) daqiqada bir martadan ko'p, jami soatiga `MONITORING_TELEGRAM_HOURLY_LIMIT` (20) tadan ortiq yuborilmaydi. Hamma qoidalar, chegaralar va har ogohlantirishda nima qilish: 21-bo'lim.
- **Qoidalar har daqiqada tekshiriladi** (`EvaluateAlertsJob`, scheduler). Chegaralarni markazdan o'zgartirasiz (Monitoring →
  Qoidalar), env kerak emas. Scheduler butunlay to'xtasa qoidalar ham to'xtaydi: shuning uchun 5-bo'limdagi tashqi uptime
  monitor (`/health`) baribir kerak.
- **Zaxira vaqti.** `scripts/backup.sh` tekshirilgan dump'dan va (sozlangan bo'lsa) tashqi nusxadan (`BACKUP_OFFSITE_CMD`, S3)
  **keyin** `monitoring_markers` jadvaliga (`key = backup`) vaqt yozadi (`psql` orqali, `backup` konteynerida bor). Tashqi nusxa
  xato bersa mahalliy dump saqlanadi, skript `2` kodi bilan tugaydi, lekin vaqt **yozilmaydi**: belgi eskirib, 26 soatdan keyin
  "Zaxira nusxa eskirgan" ogohlantirishi chiqadi (log: `tashqi nusxa bajarilmadi`). Vaqtni yozib bo'lmasa zaxira baribir
  saqlanadi, logda "OGOHLANTIRISH" chiqadi. Yangilangandan keyin `docker compose up -d --build backup` qiling; migratsiya bajarilgan bo'lishi kerak. Shundan
  keyin Holat → "Zaxira nusxa" va "Zaxira nusxa eskirgan" qoidasi (26 soat) ishlaydi.
- **Versiya va Sentry havolasi.** Build vaqtida `APP_VERSION` va `APP_COMMIT` (masalan `git rev-parse --short HEAD`), Sentry
  loyihasi manzili `SENTRY_PROJECT_URL`. Bo'sh bo'lsa versiya o'rniga `SENTRY_RELEASE` ko'rsatiladi.
- **Yiqilgan vazifalar** shu yerdan ham ko'riladi, qayta uriladi va o'chiriladi (`php artisan queue:failed` o'rniga); har amal
  harakatlar jurnaliga yoziladi. Maxfiy qiymatlar yashiriladi.
- **Real-time.** Ogohlantirishlar `platform.ops` kanalida (`ops.alert.*`). Reverb ishlamasa sahifa 30 soniyada yangilanadi.

## 12. Bazaga ulanishlar puli (PgBouncer)

**Nima uchun.** Har PHP so'rovi Postgres'ga yangi ulanish ochardi: bitta ulanish ~20 ms va Postgres protsessorining ~90 %
(`docs/scale/RESULTS.md`, 1-topilma). O'lchov (2026-11-15, 4 yadroli umumiy mashina, `pgbench -C`, `select 1`, 4 mijoz):

| Yo'l | Ulanish ochish | tps (ulanish bilan) |
|---|---|---|
| To'g'ridan-to'g'ri Postgres (SCRAM) | 20,3 ms | 194 |
| PgBouncer, mijoz SCRAM bilan | 20,3 ms | 172 |
| **PgBouncer, mijoz md5 bilan (yetkazilgan rejim)** | **0,35 ms** | **7 627** |
| Ochiq ulanishda so'rov: to'g'ridan-to'g'ri / PgBouncer orqali | — | 0,023 ms / 0,15 ms bir so'rov |

Ya'ni 20 ms ning asosiy qismi parolni SCRAM bilan tekshirish (PBKDF2), shuning uchun php-fpm → PgBouncer qismida `md5`
(faqat ichki compose tarmog'ida, port tashqariga ochilmagan), PgBouncer → Postgres esa SCRAM (har server ulanishi uchun
bir marta). Pul har so'rovga ~0,13 ms qo'shadi (Mini App so'rovida 13–27 SQL: +2–4 ms), 20 ms ni olib tashlaydi.

**Kim pul orqali, kim to'g'ridan-to'g'ri.**

| Jarayon | Ulanish |
|---|---|
| `backend` konteyneridagi php-fpm (barcha HTTP so'rovlar), shu konteynerdagi `docker compose exec backend php artisan ...` | PgBouncer (`DB_POOLER=pgbouncer`) |
| `migrate` (entrypoint, `DB_POOLER=direct`), `queue`, `queue-reports`, `queue-sweep`, `queue-photos`, `scheduler`, `reverb`, `backup` (`pg_dump`) | to'g'ridan-to'g'ri `postgres:5432` |

Tranzaksiya rejimida server ulanishi so'rovga faqat bitta tranzaksiya davomida beriladi. Shuning uchun:
- PHP nomli prepared statement yaratmaydi (`PGSQL_ATTR_DISABLE_PREPARES`, `config/database.php`): har so'rov parametrlari
  bilan bitta `PQexecParams` chaqiruvida ketadi, turlarni server odatdagidek aniqlaydi. `ATTR_EMULATE_PREPARES` tanlanmadi:
  u qiymatlarni SQL matniga qo'yadi va Laravel'ning `where('flag', true)` (→ `boolean = 1`) xato beradi (sinab ko'rildi).
  Nomli prepared statement'lar pul orqali `prepared statement "pdo_stmt_…" does not exist` beradi (8 jarayonda 2 400
  so'rovdan 1 400+ xato; o'chirilgan rejimda 0).
- Sessiya holati ishlatilmaydi: sessiya advisory qulflari (faqat `pg_advisory_xact_lock`), `LISTEN/NOTIFY`, sessiya `SET`,
  vaqtinchalik jadvallar, `WITH HOLD` kursorlar, `PDO::ATTR_PERSISTENT`. Tekshiruv (2026-11-15): kodda yo'q; Laravel'ning
  ulanishdagi `set search_path to public` hamma mijozda bir xil, shuning uchun zararsiz. `tests/Unit/TransactionPoolingSafetyTest.php`
  yangi shunday kod qo'shilsa yiqiladi. Sessiya holati kerak bo'lgan ish (masalan uzoq ma'lumot tuzatish) `queue`
  konteynerida bajariladi: `docker compose exec -u www-data queue php artisan ...`; migratsiya va `db:partitions:*` esa
  `scheduler` da (jadvallar egasining kalitlari faqat unda va `backend` da; 22-bo'lim).

**O'lchamlar (env, ildiz `.env`).** `PGBOUNCER_POOL_SIZE` (20) — Postgres'ga doimiy ulanishlar; `PGBOUNCER_RESERVE_POOL_SIZE`
(5) — navbat 3 s dan uzoq kutsa qo'shimcha; `PGBOUNCER_MAX_DB_CONNECTIONS` (30) — Postgres'ga qat'iy yuqori chegara;
`PGBOUNCER_MAX_CLIENT_CONN` (1000) — php-fpm ulanishlari; `PGBOUNCER_QUERY_WAIT_TIMEOUT` (30 s) — bo'sh ulanish kutib
turgan so'rov shundan keyin xato oladi. Staging: 15 / 5 / 20.

Hisob (production, `max_connections = 100`):
- Postgres'ga: `PGBOUNCER_MAX_DB_CONNECTIONS` (30) + to'g'ridan-to'g'ri (~18: queue 1, queue-reports 1, queue-sweep 1, queue-photos 2, scheduler va u
  ishga tushirgan buyruqlar ≤ 6, reverb 1, backup 1, migratsiya 1, qo'lda `psql`/`artisan` 3–4) + 3 superuser zaxirasi = **51 < 100**.
- php-fpm tomoni: har konteynerda `FPM_CRITICAL_CHILDREN + FPM_MARKET_CHILDREN + FPM_DEFAULT_CHILDREN + FPM_ANALYTICS_CHILDREN`
  (standart 4+4+4+2 = 14) ulanish; konteynerlar soni × 14 ≤ `PGBOUNCER_MAX_CLIENT_CONN` (1000). Ishchilarni ko'paytirish uchun `max_connections` ni
  oshirish shart emas, lekin **ishchilarni erkin qo'shib bo'lmaydi**: to'rttala php-fpm puli (beshinchisi, `geo`, bazaga ulanmaydi) PgBouncer'ning bitta pulini
  (`PGBOUNCER_POOL_SIZE` ta server ulanishi) bo'lishadi. Har ishchiga bir vaqtda ko'pi bilan bitta ulanish kerak, shuning
  uchun **konteynerlar soni × (to'rttala pul ishchilari yig'indisi) ≤ `PGBOUNCER_POOL_SIZE`** bo'lishi shart: aks holda bazada
  sekinlashgan bozor so'rovlari barcha ulanishlarni olib, kassa so'rovi bo'sh ulanish kutib qoladi (sinovda pul 4, ishchilar
  12: kassaning `/health` i 9 s kutdi; pul 12: 0,05 s). Backend konteyneri ishga tushganda buni o'zi tekshiradi
  (`backend/docker/pools.sh`; compose `PGBOUNCER_POOL_SIZE` ni backend'ga ham beradi) va shart buzilsa ishga tushmaydi. Bir
  nechta backend konteyneri bo'lsa, ko'paytmani o'zingiz hisoblang. `PGBOUNCER_POOL_SIZE` ni Postgres yadrolariga qarab
  (taxminan 2–4 × yadro) tanlang; u `PGBOUNCER_MAX_DB_CONNECTIONS` dan oshmasin (pgbouncer konteyneri ham tekshiradi).
- TLS: PgBouncer'da php-fpm tomonga TLS yo'q (xususiy compose tarmog'i), shuning uchun `DB_POOLER=pgbouncer` bilan
  `DB_SSLMODE=require`/`verify-ca`/`verify-full` ishlamaydi: backend bunday sozlama bilan darhol xato beradi. Bazaga TLS kerak
  bo'lsa (masalan boshqarilgan Postgres): `DB_SSLMODE=prefer` (PgBouncer → Postgres ulanishi alohida) yoki `DB_POOLER=direct`.
- `PGBOUNCER_MAX_DB_CONNECTIONS` ni oshirsangiz: `PGBOUNCER_MAX_DB_CONNECTIONS + 15 + 3 < max_connections` bo'lsin.

**Kuzatish.** `docker compose exec pgbouncer sh -c 'PGPASSWORD="$DB_PASSWORD" psql -h 127.0.0.1 -p 6432 -U "$DB_USERNAME" pgbouncer -c "show pools" -c "show stats"'`:
`cl_waiting` doimiy 0 dan katta yoki `maxwait` bir necha soniya bo'lsa — pul kichik yoki so'rovlar sekin (avval sekin SQL'ni
qidiring, keyin `PGBOUNCER_POOL_SIZE`). Logda `query_wait_timeout` yoki `no more connections allowed` — xuddi shu.
`docker compose logs pgbouncer` da har daqiqalik statistika bor. Postgres tomonida `select count(*) from pg_stat_activity`
`PGBOUNCER_MAX_DB_CONNECTIONS + ~15` dan oshmasligi kerak.

**O'chirish (orqaga qaytarish).** PgBouncer nosoz bo'lsa: ildiz `.env` da `DB_POOLER=direct`, so'ng
`docker compose up -d backend`. php-fpm avvalgidek to'g'ridan-to'g'ri ulanadi; bunda konteynerlar × php-fpm ishchilari +
15 < `max_connections` bo'lishi kerak. Yuk sinovi: `scripts/scale-test/pgbouncer.sh` (`DB_POOLER=pgbouncer ./server.sh start`).

## 13. So'rov va baza gigiyenasi (M1)

`docs/scale/RESULTS.md` dagi 2, 6, 7, 9–11-topilmalar. Hammasining standarti xavfsiz; env berilmasa ham ishlaydi.

**Indekslar** (`2026_11_15_300100_add_scale_hot_path_indexes`). Qo'shildi: `notification_logs (user_id, id)` (bildirishnomalar
lentasi va nishoni: 79 ms → 0,3 ms), `notification_logs (order_id)`, `payments (order_id)`, `product_variants (product_id)`,
`products (store_id, status)`, `order_items (voided_at) WHERE voided_at IS NOT NULL` (smena hisoboti). O'chirildi (faqat yozishni
sekinlatardi): `audit_logs_model_type_model_id_index` (`audit_logs_model_index` ning aynan nusxasi) va `order_items_order_id_index`
(`(order_id, client_line_id)` indeksi shu ishni qiladi). Hammasi `CONCURRENTLY` (tranzaksiyasiz): katta jadvalda ham kassa
yozuvlari to'xtamaydi. Yarim qolgan (INVALID) indeks qolsa, migratsiyani qayta ishga tushirish uni qayta quradi. Kuzatish:
`pg_stat_user_indexes.idx_scan` (yangi indekslar ishlatilyaptimi), `pg_stat_statements` da `notification_logs` so'rovlari.

**Sharhlar migratsiyasi (Q1, `2026_12_19_100000_keep_store_ratings`).** Sharhlarning tashqi kalitlarini almashtiradi
(muallif o'chsa sharh qoladi, sharhi bor do'kon qatori o'chirilmaydi) va yashirish ustunlarini qo'shadi.
- **Qulf.** Har bir tashqi kalitni almashtirish `store_ratings` ga ham, `users` yoki `stores` ga ham bir lahzalik
  `ACCESS EXCLUSIVE` qulf oladi (PostgreSQL'da `ON DELETE` ni joyida o'zgartirib bo'lmaydi). Migratsiya qulfni kutayotganda
  shu jadvaldagi boshqa so'rovlar (oddiy `SELECT` ham) uning ortida turadi: har urinishda ko'pi bilan 100 ms, so'ng
  migratsiya chekinadi va yarim soniyadan keyin qayta urinadi (jami 1 daqiqagacha). Uzoq ochiq tranzaksiya bo'lsa
  migratsiya xato bilan to'xtaydi — kassa emas; qayta ishga tushirsa bo'ladi, har qadam takrorlanishi mumkin.
- **Qachon.** Buyurtma kam paytda; **tungi zaxira (`pg_dump`) vaqtida emas** — zaxira jadvallarni butun davomida ushlab
  turadi, migratsiya qulf ololmay bir daqiqadan keyin to'xtaydi.
- **Orqaga qaytarish** (`migrate:rollback`): yashirilgan sharhlar **yana ommaga ko'rinadi** (qaysi biri yashirilgani
  faqat harakatlar jurnalida qoladi: `admin.stores.review_hidden`), `CASCADE` qaytadi (foydalanuvchi yoki do'kon qatori
  o'chirilsa sharhlari ham o'chadi). Muallifi o'chgan sharh bo'lsa `user_id` nullable bo'lib qoladi; hech bir sharh
  o'chirilmaydi. Qaytarishdan oldin yashirilganlar ro'yxatini saqlab oling:
  `select id, hidden_at, hidden_by, hidden_reason from store_ratings where hidden_at is not null`.
- `2026_12_19_100020_add_store_ratings_indexes`: uchta indeks, `CONCURRENTLY` (yozuvlar to'xtamaydi).

**Token `last_used_at`.** Har so'rovda yozilmaydi: bitta token uchun ko'pi bilan `SANCTUM_LAST_USED_AT_THROTTLE_MINUTES`
(standart 5) daqiqada bir marta (`sanctum` va `device` guard'lari). `0` = har so'rovda (avvalgidek). Admin sessiyasi o'z
1 daqiqalik qoidasida qoladi (60 daqiqalik harakatsizlik chegarasi shu ustundan hisoblanadi). Terminal "oxirgi ko'rilgan"
(`devices.last_seen_at`) avvalgidek daqiqada bir yangilanadi. Ta'siri: admin kartasidagi "oxirgi faollik" va ovqatxona
sog'lig'idagi panel faolligi 5 daqiqagacha eski bo'lishi mumkin.

**Jadval ustunlarini so'rash.** Issiq modellar (`Order`, `OrderItem`, `OrderBill`, `OrderBillItem`, `Payment`, `FiscalReceipt`,
`IdempotencyKey`, `PosShift`, `OrderStatusHistory`, `PosSyncOperation`, `CashMovement`, `PosTip`, `PosRefund`,
`OrderChargeWaiver`, `PosApproval`, `StaffWorkSession`, `PosQrPayment`) `$guarded` o'rniga `$fillable` bilan: Eloquent har
so'rovda jadval ustunlarini so'ramaydi. Bu jadvallarga ustun qo'shgan migratsiya modelning `$fillable` ro'yxatiga ham yozilishi
shart, aks holda `tests/Feature/ModelFillableTest.php` yiqiladi (yozilmasa ustun ommaviy yozishda jim tashlab ketiladi).

**Oshxona ekrani.** To'langan peshtaxta buyurtmasining **hamma taomi tayyor bo'lib**, raqami mijozga berilmay qolgan
bo'lsa, u `GET /staff/kitchen/tickets` da oxirgi taom tayyor bo'lganidan keyin `ORDERS_KDS_CLOSED_COUNTER_MINUTES`
(standart 240) daqiqa turadi (avval bir kun). Oshpaz hali tayyorlashi kerak bo'lgan taomi bor chipta (yuborilgan va
bosilmagan, qaytarilgan, keyinroqqa qoldirilgan) muddatdan qat'i nazar doskada qoladi. Ochiq buyurtmalarga ta'sir
qilmaydi. Oshxona umuman bosmasa, doska avvalgidek o'sadi (200 ta chegara, `meta.truncated`).

**Ommaviy e'lon (ovqatxona egalariga).** Xabarlar birdaniga emas, to'lqin bilan ketadi: soniyasiga ko'pi bilan
`ADMIN_BROADCAST_RATE_PER_SECOND` (standart 5; Telegram chegarasi ~30, buyurtma xabarlari ham shu bot va shu `queue`
ishchisidan o'tadi), bir to'lqinda `ADMIN_BROADCAST_WAVE_SIZE` (20) ega. 1 000 ega ≈ 3,5 daqiqa; ko'rib chiqishda taxminiy vaqt
chiqadi. Har ega bir marta oladi (`store_broadcast_recipients`), har xabar natijasi `notification_logs` da
(`admin_store_broadcast`). Ishchi o'chib qolsa, navbatdagi to'lqin navbatda saqlanadi va davom etadi. Vazifa butunlay yiqilsa
(holati `failed`): `docker compose exec -u www-data queue php artisan admin:store-broadcast-resume <uuid>` — faqat hali
olmaganlarga yuboradi.

**PIN bilan kirish chegarasi (faqat kuzatish).** `throttle:staff-session`: bir terminaldan daqiqasiga 10, bir IP'dan 60.
Bitta NAT ortidagi katta oziq-ovqat markazida smena boshida 60 dan ko'p kirish bo'lsa 429 qaytadi (bir necha soniyada qayta
urinish o'tadi). Hozircha o'zgartirilmadi; shikoyat bo'lsa IP chegarasini ovqatxona bo'yicha qilish kerak.

## 14. PHP-FPM pullari: kassa bozor yukidan ajratilgan (M1)

**Nima uchun.** Avval kassa ham, Mini App ham bitta php-fpm pulida edi: 250 mijozlik bozor to'lqini kassa so'rovlarining
p95 ini 0,16 s dan 9 s ga chiqardi (`docs/scale/RESULTS.md`, 3-topilma). Endi `backend` konteynerida beshta pul bor va nginx
(`backend/docker/nginx.conf`) so'rovni yo'liga qarab yuboradi:

| Pul | Yo'llar (`/api/v1/...`) | Ishchilar | Cheklov |
|---|---|---|---|
| `critical` | `pos/*`, `staff/*` (buyurtmalar doskasi, oshxona chiptalari), `terminal*`, `devices/pair`, `devices/{uuid}/staff-session` (PIN), `auth/refresh`, `payments/click/webhook`, `payments/payme/webhook`, `health`; `/health`, `/up`; POS ilovasining (`X-Rizqim-App` + Sanctum token) aynan kassa shaklidagi so'rovlari: `catalog?channel=pos_hall` / `pos_takeaway` (+ `branch_id`, `store_id`) va `catalog/availability?store_id=...&branch_id=...` | `FPM_CRITICAL_CHILDREN` (4), `static`: doim tayyor | hech qanday nginx cheklovi yo'q |
| `market` | Mini App mijoz ekranlarining **o'qish** (GET) so'rovlari: `stores` (ro'yxat), `stores/{id}/zones`, `catalog` (mijoz), `catalog/availability` (`branch_id` siz), `orders` (o'z buyurtmalari), `notifications`, `addresses`, `locations`, `geocode/*`, `complaints`; mijoz ilovasi: `app/config`, `checkout/attempts/{key}` | `FPM_MARKET_CHILDREN` (4), `ondemand`, `nice` 10 | ha (pastda) |
| `default` | qolgan hammasi: `owner/*` (hamkor panel), `partner/*` (hamkor ilovasi, 8-bosqich), `admin/*`, `auth/*` (Mini App kirishi `auth/telegram` ham), `user`, `me/*`, `features`, `devices`, `couriers`, `courier/*` va `fleet/*` (kuryer ilovasi), `agents/*` (RIZQIM agentlari ilovasi), `reports/*`, `promo/validate`, `store-applications`, `telegram/webhook`, `/api/broadcasting/auth`, yuqoridagi mijoz yo'llarining **yozuvlari** (POST/PUT/DELETE: buyurtma berish `POST /orders`, bekor qilish, baho, manzil, shikoyat); buyurtma berish kutadigan o'qishlar: `delivery/quote`, `stores/{id}/branches/{id}/pickup-slots`, savatning do'koni `stores?for=checkout`; `pos_*` kanal yoki `branch_id` aytilgan, lekin kassa shaklida bo'lmagan `catalog*` so'rovlari | `FPM_DEFAULT_CHILDREN` (4), `ondemand`, `nice` 5 | yo'q |
| `analytics` | Mini App statistikasi `POST analytics/events` (oxiridagi `/` bilan ham; P to'lqini, 2-qadam) va ilova xatolari `POST client-errors`, `POST pos/client-errors` (34-bo'lim; kassaniki ham shu yerda, `critical` da emas) va sayt ko'rishlari `POST landing/visits` (37-bo'lim): nginx'da har birining o'z `location`i | `FPM_ANALYTICS_CHILDREN` (2), `ondemand`, `nice` 15, navbat `FPM_ANALYTICS_BACKLOG` (8) | ha (pastda): tana ≤ 32 KB (statistika) / ≤ 128 KB (xatolar) / ≤ 2 KB (sayt ko'rishlari), umumiy limit zonalari, qisqa kutish |
| `geo` | kuryerlar joylashuvi `POST courier/locations` (7-bosqich, K3; o'z `location`i). Joylashuv yoqilmaguncha so'rov kelmaydi va ishchi ochilmaydi | `FPM_GEO_CHILDREN` (2), `ondemand`, `nice` 10, navbat `FPM_GEO_BACKLOG` (16) | ha (pastda) |

Kuryer ilovasining navbati (`POST courier/sync`, RIZQIM kuryeri uchun `POST fleet/courier/sync`) ham `default` pulida, lekin nginx'da o'z `location`i bor: tana 64 KB dan
katta bo'lsa (`chunked` ham) nginx PHP'ga yetkazmasdan **413** `payload_too_large` qaytaradi; boshqa nginx cheklovi yo'q.

Fiskal callback yo'q (cheklar tashqariga yuboriladi), shuning uchun alohida qator yo'q. Ro'yxatdagi hech bir yo'lga mos kelmagan
so'rov `default` ga tushadi; `tests/Feature/FpmPoolRoutingTest.php` esa har bir ro'yxatga olingan marshrutni nginx'dagi
xaritaga solib ko'radi: yangi yo'l prefiksi qo'shilsa, u `nginx.conf` dagi `map $rizqim_uri $rizqim_path_class` ga yozilmaguncha
test yiqiladi (kassa yo'li `critical` dan, yozuv `market` dan chiqib ketsa ham).

**Mijozning buyurtma berishi qayerda va nega.** `POST /orders` (va boshqa mijoz yozuvlari) `default` pulida, `market` da emas:
ular trafikning bir necha foizi, pulga tegadi va `Idempotency-Key` bilan qayta yuborilsa ikkinchi buyurtma yaratmaydi. `market`
pul cheklangan, ya'ni to'lqin paytida rad etishi mumkin; buyurtma berish hech qachon rad etilmasin va o'qish navbati ortida
kutmasin. Savat (`customer/miniapp/src/pages/Cart.tsx`) buyurtma tugmasini quyidagilarsiz ishlata olmaydi, shuning uchun ular
ham `default` da: yetkazib berish narxi va minimal summa (`GET /delivery/quote`; xato bo'lsa tugma yopiq), olib ketish vaqtlari
(`.../pickup-slots`), savatning do'koni — olib ketish filiallari, to'lov usullari, buyurtma qulfi (`GET /stores?for=checkout`),
promo-kod (`POST /promo/validate`), keshbek balansi (`GET /user`). Menyu narxlari/qoldiq (`catalog`, `catalog/availability`)
va geokodlash `market` da qoladi: ularsiz ham buyurtma beriladi (server narx va qoldiqni baribir qayta tekshiradi, manzilni
qo'lda yozish mumkin). `useDeliveryQuote` 503/429 da `Retry-After` ni kutib 3 martagacha qayta so'raydi (ko'pi bilan 10 s).
Shunday qilib bozor cheklovi buyurtma berishni hech qachon to'xtatmaydi. `critical` ga ham qo'yilmadi: aksiya paytidagi
buyurtmalar oqimi kassalarni sekinlatmasin. Mini App kirishi (`auth/telegram`) ham shu sababli `default` da.

**Pulni so'rovchi tanlay olmaydi.** Kassa va Mini App bo'lishadigan `catalog`/`catalog/availability` faqat POS ilovasining
so'rovi (`X-Rizqim-App: cashier|waiter|kds|customer_display` + `Bearer <id>|...`) aynan kassa shaklida bo'lsa (`channel` bitta
marta, faqat `branch_id`/`store_id` raqam bilan) `critical` ga boradi; nginx ham, PHP ham so'rov satrining aynan bir xil
baytlarini o'qiydi, shuning uchun takrorlangan `channel`, `CHANNEL` yoki kodlangan nom ularni har xil tushunishga olib kelmaydi.
POS kanali yoki filial aytilgan boshqa har qanday shakl `default` ga boradi (hech qanday cheklov yo'q, kassa yangi parametr
qo'shsa ham rad etilmaydi). Usulni almashtirish (`X-HTTP-Method-Override`, `_method`) GET/HEAD ga ruxsat etilmaydi
(`bootstrap/app.php`), shuning uchun POST hech qachon GET marshruti sifatida xizmat qilmaydi.

**Statistika puli (`analytics`) nima uchun alohida.** Avval `analytics/events` `default` pulida, buyurtma berish bilan bir
joyda edi: statistika paketlari oqimi (yoki bitta yomon niyatli mijoz) buyurtma beradigan ishchilarni egallashi mumkin edi,
nginx esa 16 MB gacha tanani o'tkazib yuborardi va Laravel JSON'ni kontrollerning 413 tekshiruvidan oldin o'qib chiqardi.
Endi bu yo'l nginx'ning alohida `location`ida va o'z kichik pulida: (1) tana 32 KB dan katta bo'lsa (`Content-Length` yoki
`chunked`) nginx PHP'ga yetkazmasdan **413** qaytaradi (tana kontrollerdagi bilan bir xil JSON: `payload_too_large`); (2) tanani
nginx o'zi to'liq o'qiydi, keyin ishchi oladi (sekin mijoz ishchini ushlab turmaydi; `client_body_timeout 5s`); (3) limitlar:
bir vaqtda `NGINX_ANALYTICS_MAX_INFLIGHT` (ishchilar × 4 = 8; bir IP yarmi, bir mijoz chorak qismi) dan ko'p bo'lsa **503**, bir
mijoz (IP + token raqami) daqiqasiga `NGINX_ANALYTICS_RATE` (30) + `NGINX_ANALYTICS_BURST` (10), bir IP daqiqasiga
`NGINX_ANALYTICS_IP_RATE` (600) + `NGINX_ANALYTICS_IP_BURST` (100) dan oshsa **429**, ikkalasida `Retry-After`; (4)
`fastcgi_connect_timeout 2s`, `fastcgi_read_timeout 10s`. Pul to'lsa statistika paketi yo'qoladi (ilova qayta yuboradi yoki
tashlaydi) — bu qabul qilingan narx; buyurtma berish sekinlashmaydi. Laravel'ning o'z limitlari (foydalanuvchi va sessiya
20/daq, IP 600/daq, kunlik byudjet; `docs/API.md`, «Analitika hodisalari») shundan keyin ishlaydi. `pools.sh` bozordagi
qoidalarni bu pulga ham qo'llaydi (bitta mijoz/IP pulni to'ldira olmaydi; in-flight ≤ ishchilar + navbat).

**Joylashuv puli (`geo`).** Yo'ldagi har telefon 30 soniyada bir to'plam yuboradi. Ishchilari PostgreSQL ochmaydi (faqat Redis),
shuning uchun PgBouncer hisobiga kirmaydi. Chegaralar: tana 16 KB (**413**); bir vaqtda `NGINX_GEO_MAX_INFLIGHT` (ishchilar × 4 = 8; bir IP
yarmi, bir telefon chorak qismi) — **503**; bir telefon (IP + tokendagi smena va kuryer raqami) daqiqasiga `NGINX_GEO_RATE` (6) + `NGINX_GEO_BURST` (6),
bir IP daqiqasiga `NGINX_GEO_IP_RATE` (300) + `NGINX_GEO_IP_BURST` (60), hammasi **soniyasiga** `NGINX_GEO_ALL_RATE` (25) + `NGINX_GEO_ALL_BURST` (50) — **429**.
Rad etilgan to'plam yo'qolmaydi: telefon nuqtalarni keyingisiga qo'shadi. O'lchangan narxi: bir to'plam ~8–10 ms protsessor vaqti. Yoqish, kuzatish, o'chirish: 49.6.
Ikki ishchi yetadi, to'plamning o'rtacha **umumiy** vaqti 80 ms dan kam ekan (2 ishchi ÷ 25 so'rov/s); logda shundan ko'p va 503 bo'lsa avval protsessorga qarang,
ishchi qo'shish band serverga yordam bermaydi. O'lchov: `docs/PHASE7_PLAN.md`, «K3-L natijasi».

**Bozor cheklovlari** (faqat `market` puliga; `critical` va `default` ga hech qachon):
- butun pul: bir vaqtda PHP'dagi bozor so'rovlari `NGINX_MARKET_MAX_INFLIGHT` dan (standart ishchilar × 4 = 16) oshsa, nginx darhol
  **503** + `Retry-After: 2` qaytaradi (soniyalab navbatda kutmaydi);
- bir mijoz (haqiqiy IP + Sanctum token raqami, ya'ni `|` dan oldingi raqamlar; token siri nginx xotirasiga yozilmaydi; IP
  `X-Forwarded-For` dan, ishonchli ichki proksilardan, Laravel'dagi kabi): soniyasiga `NGINX_MARKET_RATE` (5) so'rov +
  `NGINX_MARKET_BURST` (20) birdaniga — oshsa **429** + `Retry-After`; bir vaqtda `NGINX_MARKET_CONN_PER_CLIENT` (standart
  in-flight / 4 = 4) dan ko'p — 503;
- bir IP (bitta NAT ortidagi ko'p mijoz): soniyasiga `NGINX_MARKET_IP_RATE` (50) + `NGINX_MARKET_IP_BURST` (100) — 429; bir
  vaqtda `NGINX_MARKET_CONN_PER_IP` (in-flight / 2 = 8) — 503. Token raqamini almashtirib turgan mijoz shu chegarada qoladi.
- bitta mijoz pulni to'ldira olmaydi: `pools.sh` `NGINX_MARKET_CONN_PER_CLIENT × 2 > NGINX_MARKET_MAX_INFLIGHT`,
  `NGINX_MARKET_CONN_PER_IP ≥ NGINX_MARKET_MAX_INFLIGHT` (yoki mijoz ulushidan kam), `NGINX_MARKET_MAX_INFLIGHT >
  FPM_MARKET_CHILDREN + FPM_MARKET_BACKLOG` bo'lgan sozlamani rad etadi (konteyner ishga tushmaydi);
- sekin mijoz slotni ushlab turolmaydi: tanali (`Content-Length` > 0 yoki `Transfer-Encoding`) bozor GET so'rovi hech qanday
  limit hisoblanmasdan **400** oladi; bozor location'ida `client_body_timeout 5s`, `send_timeout 10s`,
  `fastcgi_read_timeout 60s`. Sarlavhalar slot olinishidan oldin o'qiladi, shuning uchun `client_header_timeout` standartda
  (60 s) qoldi: uni kamaytirish faqat sekin tarmoqdagi kassalarga tegardi.
- javob JSON: `{"success":false,"message":"...","error":"server_busy"}` (429 da `too_many_requests`). Mini App `message` ni ko'rsatadi,
  o'qishni o'zi qayta uradi (react-query 3 marta, so'rov bilan yangilanadigan ekranlar oraliqni ikki baravar oshiradi).
  Kassa, oshxona ekrani va hamkor panel `market` yo'llariga murojaat qilmaydi (hamkor panel `GET /user` ni `default` dan oladi).
- `FPM_MARKET_BACKLOG` (32) — market pulining `listen.backlog` i; `FPM_MARKET_PRIORITY` (10) va `FPM_DEFAULT_PRIORITY` (5) —
  ishchilarning `nice` qiymati: protsessor yetmaganda kassa ishchilari oldin oladi.

**O'lchamlarni tanlash.** Har ishchi ~30–50 MB xotira (opcache umumiy). Standart 4+4+4+2 = 14 ishchi (avval 5): ~0,5–0,7 GB; joylashuv yoqilsa yana `geo` ning 2 tasi (bazaga ulanmaydi).
`critical` ni filialdagi bir vaqtda ishlaydigan kassa+oshxona ekranlari soniga qarab (har 10–15 qurilmaga ~1 ishchi; ular
ko'pincha 50–150 ms li qisqa so'rovlar), `market` ni protsessor yadrolariga qarab (yadro × 1–2) tanlang. Bazaga ulanishlar
hisobi (konteynerlar × 14 ishchi): 12-bo'lim. `analytics` ni oshirishga odatda hojat yo'q (har paket bitta `INSERT`).

**Kuzatish.** `docker compose logs backend`:
- php-fpm kirish logi har so'rovni pul nomi bilan yozadi: `market 172.18.0.5 - ... "GET /api/v1/stores" 200 85.2 ms`;
- `[pool critical] server reached pm.max_children setting` (yoki `market`, `default`) — o'sha pul to'lgan: `critical` uchun bu ogohlantirish, ishchi
  qo'shing; `market` uchun to'lqin paytida normal;
- nginx'da `limiting connections by zone "rizqim_market_all"` — bozor 503 berdi; `"rizqim_market_client"` / `"rizqim_market_ip"` —
  bitta mijoz / IP o'z ulushidan oshdi; `limiting requests ... "rizqim_market_rate"` (`"rizqim_market_ip_rate"`) — bir mijoz (IP)
  429 oldi. Bular ko'p va doimiy bo'lsa, `FPM_MARKET_CHILDREN`/`NGINX_MARKET_MAX_INFLIGHT` ni (protsessor yetsa) oshiring.
- `"rizqim_geo_*"` zonalari — joylashuv to'plami rad etildi (telefon keyin yuboradi); `"rizqim_geo_all_rate"` doimiy bo'lsa kuryerlar bitta serverga ko'p: 49.6 dagi `courier:geo-pressure`;
- `"rizqim_analytics_*"` zonalari — statistika paketlari rad etildi (yo'qotilsa ham bo'ladi); `client intended to send too
  large body` — 32 KB dan katta statistika tanasi (413).
O'zgartirish: `backend/.env` da qiymat, so'ng `docker compose up -d backend`. Qaytarish: qatorni o'chiring (standart qaytadi).
Yuk sinovi haqiqiy konfiguratsiya bilan: `SERVER=fpm scripts/scale-test/server.sh start` (`scripts/scale-test/README.md`).

## 15. Market o'qish modeli (M2)

Mini App'ning ko'rish so'rovlari (`/stores`, `/catalog`, `/catalog/availability` filialsiz) Redis'dagi hujjatlardan
beriladi (`backend/app/Domain/Marketplace`, `config/marketplace.php`); iliq keshda `products`, `product_variants`,
`stores`, `branches` o'qilmaydi. Buyurtma har doim jonli jadvallardan narxlanadi va tekshiriladi.

- **Hujjatlar.** Hudud (geo katak 0,05° ≈ 5,6 × 4,2 km, tuman, viloyat yoki "hammasi") — do'kon kartalari va filial
  doiralari; aniq radius tekshiruvi har so'rovda. Do'kon menyusi (kanal bo'yicha) va do'kon kartasi —
  `ChangeRevision::store` tokeni bilan. Mavjudlik qatlami — 5 s yangi, eng ko'pi 15 s. Lenta puli (hudud × kategoriya,
  120 mahsulot) — 60 s yangi, eng ko'pi 120 s. Kategoriyalar, bannerlar — umumiy token. Hudud hujjatining har do'koni va
  lenta pulining har do'koni o'zi qurilgan do'kon tokenini yozib qo'yadi (ma'lumotdan oldin o'qilgan); har o'qishda
  joriy tokenlar bitta `MGET` bilan solishtiriladi: hududda faqat o'zgargan do'konlar qayta o'qiladi, pul to'liq
  qayta quriladi (bitta quruvchi, lock ostida). Eskirish jadvali: `docs/API.md` "Market o'qish modeli".
- **Yangilanish.** Menyu/stop-list/do'kon jadvaliga har yozuv (M2-1 `RevisionMap`) do'kon tokenini, `stores`/`branches`
  kartadagi ustuni yoki `categories`/`promos`/`payment_providers`/`settings` ga yozuv esa market tokenini
  (`MarketplaceWrites`, SQL matni bo'yicha) commit'dan keyin almashtiradi. Faqat qarz (`debt_balance`) o'zgarsa
  hududlar qayta qurilmaydi: kartadagi xom balans 120 s gacha eski, `is_order_locked` esa chegaradan o'tishda do'kon
  tokeni bilan darhol. Narxi: do'kon tokeni o'zgarishi (menyu tahriri, qarz qulfi) o'sha do'kon bor hudud kataklarida
  bitta kichik `whereIn` so'rov va o'sha do'konli lenta pullarini qayta quradi (sotuv tokenni o'zgartirmaydi).
- **Bosim.** `Cache::flexible` (eskisi bir marta beriladi, javobdan keyin qayta quriladi) + `Cache::lock`: sovuq
  hujjatni bitta so'rov quradi, qolganlar 3 s gacha kutadi, keyin o'zi quradi. Redis ishlamasa har so'rov bazadan
  (sekin, lekin to'g'ri).
- **Xotira (1 000 do'kon, 60 taomli menyu).** Hujjatlar siqilgan (zlib): menyu ~14 KB (siqilmagan 210 KB), do'kon
  kartasi ~1 KB (+ sharhlar), mavjudlik ~0,5 KB, hudud katagi ~130 B/do'kon (300 do'konli katak ~40 KB), lenta puli
  ~47 KB. Jami: menyular 14–28 MB (1–2 kanal), kataklar ~8 MB (200 faol), lenta pullari 10–55 MB (faol katak ×
  kategoriya), qolgani < 10 MB: **≈ 40–100 MB**. Har yangi versiya oldingisini darhol o'chiradi; hamma kalitda TTL bor
  (≤ 1 soat). Redis `maxmemory` ni shu hisobga qo'shing.
- **Redis `maxmemory`.** `docker-compose.yml` dagi `redis` `--maxmemory ${REDIS_MAXMEMORY:-1gb}` bilan ishlaydi
  (staging'da konteyner chegarasi 256 MB, shuning uchun `.env` da `REDIS_MAXMEMORY=200mb`); siyosat standart `noeviction` qolsin (yuqoridagi izoh: navbat va
  sessiya kalitlari o'chmasin). Ogohlantirish: `used_memory` > 80 % `maxmemory`. To'lib qolsa Redis yozuvni rad etadi
  (navbat va limitlar bazaga o'tadi, 53-bo'lim) — shuning uchun so'rovdagi hech narsa (masalan soxta `If-None-Match`) imzosiz Redis kaliti
  yarata olmaydi (`ConditionalGet`, review M2 R2-1).
- **Kuzatish.** Redis `used_memory`, `mkt:*` kalitlar soni (`redis-cli --scan --pattern '*mkt:*' | wc -l`), loglarda
  `Marketplace read model: cache unavailable`. nginx'da market pulining `304` ulushi.
- **Qaytarish.** `MARKETPLACE_READ_MODEL=false` (`backend/.env`, so'ng `docker compose up -d backend`): hamma ko'rish
  so'rovi M2 dan oldingidek bazadan.

**Terminal bilan aloqa qoidasi (standart O'CHIQ).** Ikkalasi kerak: `MARKETPLACE_REACHABILITY=true` va do'konda
`stores.marketplace_offline_minutes` (masalan 10). Shunda do'konning faol POS/KDS terminallaridan (mijoz ekrani
hisoblanmaydi) hech biri shuncha daqiqa server bilan bog'lanmagan bo'lsa, market uni "hozir buyurtma qabul qilmayapti"
(`accepting_orders=false`) ko'rsatadi va checkout rad etadi. Terminali yo'q do'konga hech qachon ta'sir qilmaydi.
Signal: `devices.last_seen_at` (terminal har so'rovda, daqiqada ko'pi bilan bir marta yozadi). Noto'g'ri rad etish
xavfi: buyurtmani faqat panel yoki Telegram'dan qabul qiladigan, lekin terminali o'chiq do'kon; planshet uxlab qolgan
yoki ilova yopilgan (so'rov yubormaydi); internet uzilib lokal rejimda ishlayotgan kassa; ilova versiyasi so'rov
yubormay faqat WebSocket'da turgan holat (xavfsizlik so'rovi bor, lekin oralig'i chegaradan uzun bo'lmasin).
Yoqish: `UPDATE stores SET marketplace_offline_minutes = 10 WHERE id = ...;` (o'chirish: `NULL`).

## 16. PHP so'rov narxi: OPcache, preload (M2)

O'lchov va tahlil: [scale/PHP_COST_M2.md](scale/PHP_COST_M2.md). Arzon autentifikatsiyali GET (`/pos/sync/status`) bitta
so'rovda ~12,8 ms → ~9,7 ms PHP CPU, POS yozuvlari 9–18 % kam.

- **Nima o'zgardi.** `backend/docker/php.ini`: OPcache 192 MB, interned strings 32 MB (8 MB standarti 93 % to'lgan edi:
  to'lsa har so'rov satrlarni qayta ko'chiradi), fayl vaqti tekshirilmaydi, preload (`docker/preload.php`). Entrypoint
  `event:cache` qiladi. Scramble (API hujjati) faqat `/docs/api*` va konsolda yuklanadi. Terminal tokeni o'z qurilmasini
  ikkinchi marta so'ramaydi; `GET /pos/floor` jadval borligini so'ramaydi (2 so'rov kam).
- **Kuzatish.** php-fpm ishga tushganda logda `preload: N classes preloaded, M skipped` qatori chiqadi (N ≈ 1 260).
  `M` katta bo'lsa yoki `skipped <klass>: <xato>` qatorlari bo'lsa, ro'yxat eskirgan: tezlik biroz tushadi, xato emas.
  O'lchovda 192 MB OPcache'ning ~70 MB i va 32 MB interned strings'ning ~14 MB i ishlatildi (zaxira yetarli).
- **Ro'yxatni yangilash** (katta o'zgarishlardan keyin): `scripts/scale-test/php/prof/preload-list.php` (README'da buyruqlar),
  natija `backend/docker/preload-classes.txt` commit qilinadi.
- **Qaytarish.** `PHP_PRELOAD=0` (`backend/.env`, so'ng `docker compose up -d backend`). Manba kodi mount qilingan lokal
  konteynerda: `PHP_OPCACHE_VALIDATE_TIMESTAMPS=1` (preload ham o'chadi).
- **JIT** doim o'chiq (`backend/docker/php.ini`), uni yoqadigan o'zgaruvchi yo'q. PHP 8.0–8.3 ning funksiya JIT'ida
  jarayonni o'ldiradigan (`SIGSEGV`) xato bor: [php-src#26124](https://github.com/php/php-src/issues/26124), 8.3 da
  tuzatilmaydi, 8.4 da yo'q. JIT'ning foydasi bizda ~4 % CPU edi. CI va e2e skriptlarida ham o'chiq
  (`scripts/php-no-jit/`, `ini-values`); buni `backend/tests/Feature/JitIsOffTest.php` tekshiradi.

## 17. Uzluksiz zaxira (PITR)

Dizayn va sabablar: [scale/M3_DESIGN.md](scale/M3_DESIGN.md), 6-bo'lim. Sozlamalar ro'yxati: [DEPLOY.md](DEPLOY.md), 2-bo'lim.

**Nimadan himoya qiladi.** Kunlik `pg_dump` (4-bo'lim) bazani kechasi bir marta oladi, shuning uchun u o'chib qolsa yoki buzilsa, oxirgi zaxiradan keyingi bir kungacha ma'lumot yo'qolishi mumkin. Uzluksiz zaxira (PITR) bazadagi har o'zgarishni taxminan bir daqiqada tashqariga saqlab boradi: server o'chsa ~1–2 daqiqalik ma'lumot yo'qoladi, noto'g'ri o'chirish bo'lsa bazani kerakli daqiqaga (masalan, 14:04 ga) qaytarib tiklash mumkin (18-bo'lim).

| Himoya | Yo'qotish oynasi | Qancha orqaga | Qachon kerak |
|---|---|---|---|
| Uzluksiz zaxira (PITR) | ~1–2 daqiqa | shu serverda ~14 kun (2 ta haftalik to'liq nusxa), S3 da ~28 kun (4 ta) | ma'lumot buzildi yoki xato o'chirildi; server yoki disk yo'qoldi (S3 dan) |
| Kunlik `pg_dump` (4-bo'lim) | 24 soatgacha | `BACKUP_RETENTION_DAYS` (14) kun, S3 da ham | PITR ishlamasa; jismoniy buzilish; Postgres versiyasi almashganda. **Ikkinchi himoya qatori: o'chirmang** |

**Yoqish (bir marta, kechasi, texnik yordamchi bilan).**

1. **Shifrlash parolini yarating va server tashqarisida saqlang.** Serverda: `openssl rand -base64 48`. Chiqqan qatorni parol menejeriga (yoki ikki joyga: egasining va texnik yordamchining) yozing. **Parol yo'qolsa S3 dagi PITR nusxalarini hech kim o'qiy olmaydi**; server o'chib, mahalliy nusxa ham yo'qolsa, uzluksiz zaxiradan tiklab bo'lmaydi. Parolni keyin o'zgartirmang (eski nusxalar eski parol bilan shifrlangan). Parolda `$` bo'lmasin. `.env` fayliga faqat egasi va texnik yordamchi kira olsin: `chmod 600 .env`.
2. Ildizdagi `.env` ga yozing:
   ```bash
   PITR_ENABLED=1
   PITR_CIPHER_PASS=<1-qadamdagi parol>
   ```
3. S3-mos xotira (AWS S3, Cloudflare R2, Backblaze B2, MinIO). 4-bo'limdagi `BACKUP_S3_ENDPOINT/BUCKET/ACCESS_KEY/SECRET` allaqachon to'ldirilgan bo'lsa PITR ham shu bucket'ga yozadi (`<BACKUP_S3_PREFIX>/pitr` papkasiga). Alohida bucket kerak bo'lsa `PITR_S3_ENDPOINT`, `PITR_S3_BUCKET`, `PITR_S3_ACCESS_KEY`, `PITR_S3_SECRET` (ixtiyoriy `PITR_S3_REGION`, `PITR_S3_PREFIX`) ni yozing. Manzil faqat `https://` bilan boshlansin: pgBackRest `http://` ga yozmaydi. Bucket oldindan yaratilgan bo'lsin. **Kalitda o'chirish huquqi ham bo'lishi shart** (pgBackRest eski nusxalarni o'zi o'chiradi), `pitr/` papkasiga bucket lifecycle qoidasi yoki Object Lock qo'ymang: saqlash muddatini `PITR_REPO1_RETENTION_FULL` va `PITR_S3_RETENTION_FULL` boshqaradi. Shuning uchun eng toza yo'l: PITR uchun alohida bucket va alohida kalit (`PITR_S3_*`), jurnallar arxivi uchun esa o'chirish huquqi **yo'q** boshqa kalit (`ARCHIVE_S3_*`, 20-bo'lim): bitta kalit bilan yozilsa, `backup` logida `DIQQAT: PITR (pgBackRest) va arxiv bir xil S3 kaliti bilan` chiqadi.
4. Ishga tushiring (obrazlar qayta yig'iladi):
   ```bash
   docker compose up -d --build
   ```

**Birinchi ishga tushishda nima bo'ladi.**
- `postgres` obrazi qayta yig'iladi: asosi o'sha `postgres:17-alpine`, ichiga pgBackRest qo'shilgan. Ma'lumotlar (`postgres_data` volume) o'zgarmaydi.
- **Postgres bir marta qayta ishga tushadi** (WAL arxivlashni yoqish uchun). Shu paytda ilova bazaga bir necha soniyadan 1–2 daqiqagacha ulana olmaydi (xato javoblari bo'lishi mumkin; taxmin, haqiqiy serverda o'lchanmagan), keyin o'zi tiklanadi. Shuning uchun kechasi bajaring. Keyingi deploy'larda bu qayta ishga tushish takrorlanmaydi.
- `docker-compose.yml` da `postgres` xizmatida `init: true` turadi: tegmang. Uzluksiz arxivlash yordamchi jarayon ochadi, `init` bo'lmasa Postgres uni xato deb o'ylab butun bazani o'zi qayta ishga tushirishi mumkin (CI da shunday ko'rilgan va tuzatilgan).
- `backup` xizmati ishga tushganda zaxira omborini yaratadi, tekshiradi (`check`) va to'liq nusxa hali yo'q bo'lsa **darhol birinchi to'liq nusxani oladi**. Baza hajmiga qarab bir necha daqiqadan soatgacha davom etadi, ilova shu paytda ishlayveradi (diskka va protsessorga yuk tushadi). **Birinchi to'liq nusxa tugamaguncha istalgan daqiqaga tiklab bo'lmaydi.** Tugaganini logdan ko'ring: `docker compose logs -f backup` (`PITR: zaxira tayyor`).
- Shundan keyin: har kuni `BACKUP_TIME` da (standart 21:30 UTC = Toshkent 02:30) UTC bo'yicha yakshanba kuni (Toshkentda dushanba 02:30) to'liq, boshqa kunlari farq nusxa; so'ng kunlik `pg_dump`; so'ng jurnallar arxivi (20-bo'lim).

*Tekshirilmaganlar:* bu zanjir (`backup` xizmati `postgres_data` ni faqat o'qish uchun ochib, umumiy soket orqali nusxa oladi, S3 ga yozadi) CI da kichik bazada va MinIO bilan sinalgan; haqiqiy serverda va boshqa S3 provayderlarda hali sinalmagan. Birinchi yoqishni texnik yordamchi bilan, kechasi bajaring.

**Ishlayotganini tekshirish.**
```bash
docker compose logs --tail=30 backup                                   # "PITR: zaxira tayyor" qatori
scripts/pitr-restore.sh --info                                         # nusxalar ro'yxati va tiklash mumkin bo'lgan oraliq (faqat o'qiydi)
docker compose exec backup sh /usr/local/bin/backup.sh --pitr-init     # zaxira omborini va WAL yuborilishini qayta tekshiradi
```
Bir necha soniya davom etadi; muvaffaqiyatli bo'lsa xato chiqmaydi, `--info` da `status: ok` va kamida bitta `full backup` ko'rinadi. Xato bo'lsa, matni xatoning sababini aytadi (ko'pincha S3 manzili, kalit yoki `PITR_CIPHER_PASS`).

Boshqaruv markazida: **Monitoring → Holat → «Uzluksiz zaxira (istalgan daqiqaga tiklash)»**. Normal ko'rinish: «Oxirgi nusxa: … oldin», «Oxirgi o'zgarishlar omborga … oldin yuborildi» (bir-ikki daqiqadan oshmasligi kerak), «Tashqi nusxa (S3): yoqiq». «O'chiq» chiqsa `PITR_ENABLED=1` yozilmagan; «Yoqilgan, lekin zaxira xizmati hali holatini yozmagan» chiqsa `docker compose up -d --build backup` qiling. Holatni darhol yangilash: `docker compose exec backup sh /usr/local/bin/backup.sh --markers` (aks holda har 5 daqiqada yangilanadi).

**Qo'lda nusxa olish** (masalan, katta o'zgarishdan oldin): `docker compose exec backup sh /usr/local/bin/backup.sh --pitr-backup full` (to'liq; `diff` ham mumkin). Bazaning hajmiga qarab daqiqalar; tugagach logda `PITR: zaxira tayyor`.

**S3 bo'lmasa.** Hammasi baribir ishlaydi, lekin nusxalar faqat shu serverda turadi: server yoki disk yo'qolsa, ular ham yo'qoladi. Markazda «Tashqi nusxa (S3): yo'q. Server yo'qolsa, nusxalar ham yo'qoladi» yozuvi doimiy turadi (Telegram ogohlantirishi faqat S3 sozlamasi chala, parol yo'q yoki manzil noto'g'ri bo'lsa keladi). Bazadan hech narsa o'chirilmaydi: jurnallar arxivi ham S3 siz bo'laklarni o'chirmaydi (20-bo'lim). S3 ni imkon qadar tez ulang. `PITR_CIPHER_PASS` bo'lmasa S3 ga PITR yozilmaydi (`BACKUP_S3_*` dagi kunlik dump esa yuklanaveradi).

**Disk qoidalari.**
- Mahalliy nusxalar (`pgbackrest_repo` volume'i) bazaning o'zi turgan diskda bo'ladi: 2 ta to'liq nusxa (siqilgan, har biri bazaning taxminan 0,3 qismi: taxmin, o'lchanmagan) va ~14 kunlik WAL. Pilotda (10 ta ovqatxona) WAL kuniga 100 MB dan kam bo'lishi kutiladi (taxmin); 1000 ovqatxonada kuniga bir necha GB. Haqiqiy hajmni birinchi haftada `docker system df -v` va markazdagi «Disk» kartasidan o'lchang.
- Disk 80 % to'lsa markaz «DIQQAT», 90 % da «KRITIK» ogohlantirish beradi (21-bo'lim). Tiklash mashqi (19-bo'lim) bazaning 1,2 baravari bo'sh joy talab qiladi, aks holda to'xtaydi.
- **S3 yoki tarmoq ishlamasa** hosil bo'lgan WAL fayllari navbatda kutadi. Navbat `PITR_ARCHIVE_QUEUE_MAX` (4 GiB) dan oshsa pgBackRest WAL ni **tashlaydi**: disk to'lib, baza to'xtab qolmasin deb. Bunda uzluksiz zaxira zanjirida uzilish bo'ladi (ish bazasi zarar ko'rmaydi), va Postgres arxivlash «ishlayapti» deb ko'rsatadi. Shuning uchun `backup` xizmati har 5 daqiqada zaxira omborining o'zini tekshiradi (arxivlangan WAL fayllari uzluksizmi): uzilish (10 daqiqadan eski bo'lsa: kechikib kelayotgan fayllar uzilish hisoblanmaydi) topilsa markazda PITR holati **xato** bo'ladi, matni `Zaxira zanjiri uzilgan (repo1): <vaqt> (UTC) dan keyingi daqiqalarga qaytarib bo'lmaydi`, va **darhol shu omborga yangi to'liq nusxa olinadi** (u eski nusxalarni o'chirmaydi; olinmasa 6 soatda bir qayta uriniladi). Ikkala ombor (shu server va S3) alohida tekshiriladi; S3 ro'yxati soatiga bir marta o'qiladi (28 kunlik WAL da oyiga ~30 ming ro'yxat so'rovi, bir necha sent). Shundan keyin tiklash oralig'i ikkiga bo'linadi: uzilishgacha (eski nusxalardan) va yangi to'liq nusxa tugagan vaqtdan hozirgacha; orasidagi daqiqalarga qaytarib bo'lmaydi (`scripts/pitr-restore.sh --info` ikkala oraliqni ham ko'rsatadi).

**Ogohlantirish: «WAL … arxivga yuborilmayapti» (`wal_archive`).**
1. Nima bo'lgan: bazaning o'zgarishlari zaxira omboriga ketmayapti, uzluksiz zaxira eskirib bormoqda. Ilova ishlayveradi.
2. Sababni toping: `docker compose logs --tail=100 postgres` (arxiv xatosi shu yerda) va `docker compose logs --tail=100 backup`. Odatiy sabablar: S3 ga ulanib bo'lmadi, kalit yoki bucket noto'g'ri/o'chirilgan, `PITR_CIPHER_PASS` o'zgargan, disk to'lgan.
3. Sababni tuzating (`.env` ni o'zgartirgan bo'lsangiz: `docker compose up -d`). Arxivlash o'zi davom etadi: navbatdagi WAL ketadi.
4. 5–10 daqiqadan keyin Monitoring → Holat da «Oxirgi o'zgarishlar omborga … oldin yuborildi» qayta yangilanganini ko'ring; ogohlantirish o'zi yopiladi. WAL tashlangan bo'lsa (navbat to'lib) markaz «Zaxira zanjiri uzilgan» deydi va yangi to'liq nusxa o'zi olinadi: tugaguncha kuting (`scripts/pitr-restore.sh --info` da yangi oraliq; qo'lda: `docker compose exec backup sh /usr/local/bin/backup.sh --pitr-heal`).
5. «PITR yoqilgan, lekin Postgres'da archive_mode o'chiq» chiqsa: `docker compose up -d --build postgres` (Postgres qayta ishga tushadi, kechasi).
6. Bir necha soatda tuzatib bo'lmasa texnik yordamchiga qo'ng'iroq qiling va navbat 4 GiB ga yetmasidan oldin `docker compose exec backup sh /usr/local/bin/backup.sh` (kunlik dump) olib qo'ying.

## 18. Vaqtga qaytarib tiklash

Bu bo'lim «14:05 da ma'lumot yo'qoldi yoki buzildi» holati uchun. Shartlar: uzluksiz zaxira yoqilgan (17-bo'lim) va birinchi to'liq nusxa olingan. Yoqilmagan bo'lsa: 4-bo'limdagi `pg_dump` tiklash yo'li.

**Asosiy qoida: `scripts/pitr-restore.sh` ish bazasining ustiga HECH QACHON o'zi yozmaydi.** U har doim bazaning yangi nusxasini alohida joyga tiklaydi va ish bazasining papkasiga tiklashni rad etadi. Ish bazasini almashtirish alohida, qo'lda, ongli qadam (pastda, 5-qadam).

| Qadam | Ish bazasiga ta'siri |
|---|---|
| `scripts/pitr-restore.sh --info` | Yo'q (faqat o'qiydi) |
| `scripts/pitr-restore.sh "vaqt"` (tiklash va 5499 portida ochish) | Yo'q: yangi joyga, alohida Postgres, faqat Docker tarmog'ida |
| Tiklangan nusxaga `psql` bilan qarash, kerakli qatorlarni fayl qilib olish | Yo'q (o'qiydi) |
| `--stop`, `--drop` | Faqat tiklangan nusxani to'xtatadi/o'chiradi |
| `scripts/pitr-switch.sh <nom>` | **ISH BAZASINI ALMASHTIRADI** (5-qadam; baza nomini yozib tasdiqlash so'raladi; faqat oldinga) |
| `restore.sh --allow-live` (4-bo'lim, kunlik dump) | Almashtiradi: baza nomini yozib tasdiqlash so'raladi |

**Kimga qo'ng'iroq qilish.** 1–3-qadamlarni egasi o'zi bajara oladi (hech narsa buzilmaydi). 4–5-qadamlar (qatorlarni qaytarish va ish bazasini almashtirish) texnik yordamchi bilan bajariladi: ikkalasi birga ko'rib, keyin qaror qiladi. Telefon raqamlarini shu yerga yozib qo'ying: texnik yordamchi: ______, hosting provayderi: ______.

**1. Vaqtni aniqlang va hech narsani qayta ishga tushirmang.** Buzilish aynan qachon boshlanganini yozib oling (masalan, 14:05). Tiklash nuqtasi shundan **biroz oldin** bo'lsin (14:04). Vaqt zonasi yozilmasa **Toshkent vaqti** (+05) deb olinadi; UTC kerak bo'lsa oxiriga `+00` yozing. Buzilish davom etayotgan bo'lsa (masalan, noto'g'ri skript yozyapti), avval uni to'xtating; kerak bo'lsa ilovani to'xtating: `docker compose stop backend queue queue-reports queue-sweep queue-photos scheduler reverb`.

**2. Qaysi vaqtlarga tiklash mumkinligini ko'ring** (bir necha soniya, hech narsaga tegmaydi):
```bash
scripts/pitr-restore.sh --info
```
Avval «Qisqa xulosa» chiqadi: holat, har ombor (`repo1` shu server, `repo2` S3) bo'yicha oxirgi to'liq va oxirgi nusxa, «Tiklash mumkin: <vaqt> dan oxirgi arxivlangan WAL gacha» va «Oxirgi WAL arxivga: <vaqt>» (UTC). Siz tanlagan vaqt shu oraliqda bo'lishi shart. Pastda pgBackRest'ning to'liq ro'yxati.

**3. Yangi joyga tiklang va oching** (ish bazasiga tegmaydi):
```bash
scripts/pitr-restore.sh "2026-12-01 14:04"
```
- Nima qiladi: pgBackRest eng yaqin to'liq nusxani va kerakli WAL larni olib, `pitr_restore` volume'idagi yangi papkaga (`pitr-202612011404`) tiklaydi va ikkinchi Postgres'ni `backup` konteynerida **5499** portida ochadi. Ilova bu nusxani ko'rmaydi.
- Qancha vaqt: **baza hajmiga bog'liq va hajm bilan o'sadi.** CI dagi kichik sinov bazasida 2 soniya bo'ldi; bu haqiqiy son emas. Haqiqiy serverdagi vaqtni birinchi tiklash mashqi (19-bo'lim) o'lchaydi: rejalashtirishda shu mashq hisobotidagi `Tiklash vaqti` ni oling.
- Joy: bazaning taxminan bir hajmicha bo'sh joy kerak (`pitr_restore` volume'i Docker diskida). Tekshiring: `df -h` va `docker system df`.
- Tugaganini bilish: oxirgi qatorlarda `TAYYOR. Qaytarilgan nuqta (oxirgi tranzaksiya): <vaqt>` va ulanish buyrug'i chiqadi. Xato bo'lsa `XATO:` qatori sababni aytadi (ko'pincha: vaqt eng birinchi nusxadan oldin yoki oraliqdan tashqari: `--info` bilan solishtiring; joy yetmadi).
- Faqat bitta tiklangan nusxa ochiq tura oladi (port 5499). Ikkinchisini ochishdan oldin: `scripts/pitr-restore.sh --stop <nom>`. Ochiq nusxa xotira va disk egallaydi, ishingiz tugagach o'chiring (6-qadam). Ro'yxat: `scripts/pitr-restore.sh --list`.
- S3 dagi nusxadan (shu serverdagi nusxa buzilgan bo'lsa): `--repo 2` qo'shing: `scripts/pitr-restore.sh --repo 2 "2026-12-01 14:04"`. Server yoki disk butunlay yo'qolgan holat (yangi serverda `.env`, jumladan `PITR_CIPHER_PASS` va S3 kalitlari bilan tiklash) haqiqiy serverda hali mashq qilinmagan: texnik yordamchi bilan va hosting provayderi bilan rejalashtiring.

**4. Ma'lumotni ko'ring va kerakli qismini qaytaring (xavfsiz yo'l).**
Tiklangan nusxaga ulanish:
```bash
scripts/pitr-restore.sh --psql
```
Masalan, `select count(*) from orders;` yoki `select id, name from products where store_id = 12;`: yo'qolgan ma'lumot shu yerda bormi, ko'ring. Faqat kerakli qatorlarni olish kerak bo'lsa (ish bazasi boshqa qismlarda to'g'ri bo'lib turgan paytda; **bu 90 % hollarda eng yaxshi yo'l**), ularni faylga oling (fayl serverdagi `backups/` papkasiga tushadi):
```bash
docker compose exec backup psql -h /restore/restore-socket -p 5499 -c "\copy (select * from products where store_id = 12) to '/backups/products-12.csv' csv header"
```
Faylni ish bazasiga yuklashni texnik yordamchi bajaradi: avval vaqtinchalik jadvalga, ko'rib chiqib, keyin asosiy jadvalga (id lar to'qnashmasin). Shu yo'l bilan ish bazasi to'xtamaydi va tiklash nuqtasidan keyingi yangi buyurtmalar yo'qolmaydi.

**5. Butun bazani tiklangan nusxaga almashtirish (faqat haqiqiy avariyada; ISH BAZASINI ALMASHTIRADI).** Bunda 14:04 dan keyin yozilgan HAMMA narsa (buyurtmalar, to'lovlar) yangi bazada bo'lmaydi. Eski ish bazasi o'zgarmay qoladi: orqaga qaytish mumkin. *Bu yo'l CI da kichik bazada mashq qilinadi, haqiqiy serverda hali yo'q: birinchi marta texnik yordamchi bilan va kam yuk paytida bajaring; avval staging'da sinab ko'ring.* Qaror ikki kishi tomonidan og'zaki tasdiqlansin.
```bash
# a) 3-qadamdagi nusxa (masalan pitr-202612011404) yopiq bo'lsin
scripts/pitr-restore.sh --stop pitr-202612011404
# b) Almashtirish: bitta buyruq, baza nomini yozib tasdiqlashni so'raydi
scripts/pitr-switch.sh pitr-202612011404
```
Skript nima qiladi (har qadam ekranda raqamlangan, `1/8` ... `8/8`): nusxa to'liq tiklanib (promote bo'lib) toza yopilganini va joy yetishini tekshiradi (hali ochilmagan yoki xato bilan to'xtagan nusxani rad etadi va nima qilishni aytadi: `--start <nom>`, so'ng `--stop <nom>`); qaytarish uchun kerak narsalarni yozib qo'yadi; ilovani, `backup` va `postgres` ni to'xtatadi; ildiz `.env` ga `POSTGRES_DATA_VOLUME=<nusxa papkasi>` yozadi (eski `.env` nusxasi `.env.before-pitr-switch-<vaqt>` bo'lib qoladi); Postgres'ni ko'tarib `pg_is_in_recovery = f` va asosiy jadvallar sonini ko'rsatadi; `migrate:status` va `db:restore-smoke` bilan tekshiradi; **yangi timeline'da to'liq PITR nusxa oladi** (shu serverda, repo1); shundan keyingina ilovani ko'taradi va S3 ga ham to'liq nusxa oladi. Ilova to'liq nusxa tugaguncha to'xtab turadi (baza hajmiga qarab daqiqalar). Oxirida `TAYYOR`.

Repo1 ga to'liq nusxa olinmaguncha har qanday xato, Ctrl-C yoki SSH uzilishida skript **oldingi bazani o'zi qaytaradi** (`QAYTARILDI: ...`; oldingi baza o'zgarmagan). Server yoki skript butunlay to'xtab qolgan bo'lsa (elektr, `kill -9`): `scripts/pitr-switch.sh --recover`. S3 ga nusxa olinmasa almashtirish baribir tugaydi, lekin `DIQQAT` yoziladi va markaz S3 nusxasi eskirganini ko'rsatadi.

**Almashtirish tugagach darhol (hamkor ilovasi yoqilgan do'kon bo'lsa): signal raqamlagichini suring.** Aks holda yangi buyurtma signali telefonlar eslab qolgan eski raqamni oladi va ular **chalmaydi** (4-bo'limdagi izoh):
```bash
docker compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT setval('"'"'order_alerts_id_seq'"'"', nextval('"'"'order_alerts_id_seq'"'"') + 100000)"'
```

**Almashtirish faqat oldinga.** Boshqa daqiqaga o'tish kerak bo'lsa (masalan, noto'g'ri vaqt tanlangan), xuddi shu yo'l qayta bajariladi: `scripts/pitr-restore.sh "<to'g'ri vaqt>" --into <yangi nom>`, so'ng `scripts/pitr-switch.sh <yangi nom>`. Har almashtirish yangi timeline oladi, zaxiralar odatdagidek davom etadi.

**Avvalgi ish bazasi** diskda saqlab qo'yiladi: `scripts/pitr-restore.sh --list` da «avvalgi baza (saqlab qo'yilgan)». U qayta ishga tushirilmaydi va ish bazasi qilinmaydi (skript va `postgres` buni rad etadi): bu texnik yordamchi uchun oxirgi chora, orqaga qaytish yo'li emas. O'chirish: `scripts/pitr-restore.sh --drop <nom>` (nomini yozib tasdiqlanadi). Birinchi almashtirishdan keyin avvalgi baza `postgres_data` volume'ida qoladi; uni texnik yordamchi kamida bir hafta o'tib o'chiradi.

Server o'zi yo'qolgan bo'lsa yoki nusxa boshqa diskda bo'lishi kerak bo'lsa: `scripts/pitr-restore.sh "2026-12-01 14:04" --into-dir /srv/rizqim/pgdata-20261201` (xostdagi yangi papka: tiklaydi, promote qiladi va toza yopadi), so'ng `scripts/pitr-switch.sh --dir /srv/rizqim/pgdata-20261201`. Tiklash nuqtasidan keyingi yo'qotilgan to'lovlarni Click/Payme kabinetidan solishtiring (4-bo'lim, 3-band).

**6. Tozalash.** Tiklangan nusxa kerak bo'lmagach: `scripts/pitr-restore.sh --stop pitr-202612011404`, so'ng `scripts/pitr-restore.sh --drop pitr-202612011404` (ish bazasi bo'lib turgan nusxani skript o'chirmaydi).

## 19. Tiklash mashqi

Zaxira tiklanishini faqat tiklab ko'rib bilasiz. Bitta buyruq (serverda, loyiha papkasida):
```bash
scripts/restore-drill.sh
```
Nima qiladi: ish bazasiga belgi yozadi, uning arxivga yetishini kutadi, zaxiradan shu daqiqaga **yangi joyga** tiklaydi, ikkinchi Postgres'ni 5499 portida ochib tekshiradi (belgilar, jadvallar soni, migratsiyalar, bo'linmalar, indekslar), ilova tekshiruvini (`db:restore-smoke`) bajaradi, natijani yozadi va nusxani o'chiradi. Ish bazasi va ilova to'xtamaydi; faqat disk va protsessorga vaqtincha yuk tushadi. Bazaning 1,2 baravari bo'sh joy kerak. Davomiyligi baza hajmiga qarab: kichik bazada soniyalar, kattasida daqiqalar-soatlar (haqiqiy serverda hali o'lchanmagan: birinchi mashq o'lchaydi). Tugashi: `TIKLASH MASHQI: MUVAFFAQIYATLI` va chiqish kodi 0. S3 dagi nusxani sinash: `scripts/restore-drill.sh --repo 2`.

**Qachon o'zi ishlaydi.** `backup` xizmati har oyning **birinchi yakshanbasida `PITR_DRILL_TIME` (standart 23:00 UTC = dushanba 04:00 Toshkent)** da mashq qiladi. O'chirish: `PITR_DRILL_MONTHLY=0` (ildiz `.env`). Avtomatik mashq bazani tekshiradi, lekin ilova tekshiruvini bajara olmaydi (`backup` konteynerida PHP yo'q): uning hisobotida `app_smoke: o'tkazib yuborildi` va `restore_drills.checks` da `"trigger": "auto"` turadi. To'liq tekshirilgan mashq (`app_smoke: to'g'ri`, `"trigger": "manual"`) faqat qo'lda `scripts/restore-drill.sh`: uni kamida har chorakda bajaring. **PITR ni yoqqach darhol birinchi mashqni qo'lda bajaring** (birinchi to'liq nusxa tugagandan keyin): shu mashq haqiqiy tiklash vaqtini o'lchaydi va 18-bo'limdagi vaqtlarni rejalashtirishga asos bo'ladi.

**Hisobot qatorlari** (vaqtlar UTC):

| Qator | Ma'nosi |
|---|---|
| `Tiklash vaqti: 4 daq 12 s` | Tiklash boshlanganidan nusxa ishga tayyor bo'lguncha o'tgan vaqt: haqiqiy avariyada ma'lumot shuncha vaqtda qaytadi (+ sizning qo'l bilan qadamlaringiz). Baza kattalashgani sari o'sadi |
| `Qaytarilgan nuqta: 2026-12-06 23:00:41 (UTC)` | Tiklangan nusxadagi oxirgi tranzaksiya vaqti: shu daqiqagacha ma'lumot bor |
| `Ma'lumot yo'qotish oynasi: 38 s` | Yozuv bazada paydo bo'lganidan arxivga yetgunicha o'tgan vaqt: server shu paytda o'chsa, shuncha so'nggi ma'lumot yo'qolardi. Kutilgan qiymat 1–2 daqiqadan kam |
| `tekshiruv <nom>: to'g'ri / o'tkazib yuborildi / XATO` | `probe` (belgi: T dan oldingisi bor, keyingisi yo'q), `manifest` (jadvallardagi qatorlar soni ish bazasi bilan bir xil), `migrations`, `partitions` (oylik bo'linmalar va `audit_logs_append_only` trigger), `amcheck` (indekslar butunligi), `app_smoke` (ilova tekshiruvi) |

CI dagi kichik sinov bazasida natija: tiklash 2 s, yo'qotish oynasi 61 s edi. **Bu productionning sonlari emas**; haqiqiy vaqtni birinchi mashq beradi.

**Natija qayerda.** Har mashq ish bazasidagi `restore_drills` jadvaliga yoziladi. Boshqaruv markazida: **Monitoring → Holat → «Tiklash mashqi»** (oxirgi mashq, tiklash vaqti, yo'qotish oynasi). Mashq 35 kundan beri o'tmagan bo'lsa «DIQQAT», oxirgisi muvaffaqiyatsiz bo'lsa «KRITIK» ogohlantirish keladi (21-bo'lim).

**Mashq muvaffaqiyatsiz bo'lsa.**
1. Hisobotdagi `Xatolar:` qatoriga qarang va `docker compose logs --tail=100 backup`.
2. Ko'p uchraydigan sabablar: «joy yetmaydi» (diskni bo'shating); «WAL … s ichida arxivga yetmadi» (arxivlash ishlamayapti: 17-bo'limdagi `wal_archive` ro'yxati); `pgbackrest check o'tmadi`; `pgbackrest restore xato berdi` (zaxira buzilgan yoki parol/S3 xatosi); «PITR o'chiq».
3. Sababni tuzatib, buyruqni qayta bajaring. Muvaffaqiyatli mashq chiqquncha uzluksiz zaxiraga ishonmang: qo'lda `docker compose exec backup sh /usr/local/bin/backup.sh` bilan dump oling va 4-bo'limdagi tiklash yo'lini sinab ko'ring (kunlik `pg_dump` ikkinchi himoya qatori).
4. Ochiq qolgan mashq nusxasi bo'lsa (xato tufayli to'xtagan): `docker compose exec backup sh /usr/local/bin/pitr-drill.sh cleanup`.

## 20. Jurnallar arxivi

**Nima va nima uchun.** Uchta jurnal jadvali oylar bo'yicha bo'lingan (har oy alohida bo'lak): `audit_logs` (harakatlar jurnali), `fiscal_receipts` (fiskal cheklar) va `notification_logs` (xabarnomalar). Ular tinimsiz o'sadi; eski oyni qatorma-qator o'chirish sekin va bazani shishiradi, butun oy bo'lagini ajratib olish esa bir lahzada bajariladi. Buyurtmalar, to'lovlar va hisob-kitob jadvallari bo'linmaydi va bu mexanizm ularga tegmaydi.

| Jadval | Bazada saqlanadi (joriy oy bilan) | Sozlama (`backend/.env`) | Eski oy bilan nima bo'ladi |
|---|---|---|---|
| `audit_logs` | 7 oy | `ARCHIVE_AUDIT_MONTHS` | faylga olinadi, S3 da tasdiqlangach bazadan o'chadi; arxiv fayli **hech qachon o'chirilmaydi** |
| `fiscal_receipts` | 13 oy | `ARCHIVE_FISCAL_MONTHS` | xuddi shunday (arxiv fayli hech qachon o'chirilmaydi) |
| `notification_logs` | 6 oy | `ARCHIVE_NOTIFICATION_MONTHS` | arxivlanmaydi, o'chiriladi (eski xabarnomalar kerak emas) |
| `analytics_events` (P to'lqini, 2-qadam) | 3 oy: joriy oy va undan oldingi ikkitasi | `ANALYTICS_EVENTS_MONTHS` | arxivlanmaydi, o'chiriladi: oy shu oynadan chiqqan kunning kechasi (`db:partitions:archive`, 03:40) bazadan o'chadi, ya'ni eng eski yozuv taxminan 3 oy, eng ko'pi bilan 3 oy + 1 kun turadi (Mini App harakatlari; maxfiylik siyosatidagi muddat shu sozlamaga mos bo'lishi shart). Bo'laklar faqat shu oynadan boshlab yaratiladi (`PARTITIONS_FIRST_MONTH` unga tegmaydi) |
| `client_error_reports` (P to'lqini, 6-qadam) | 2 oy: joriy oy va undan oldingisi | `CLIENT_ERRORS_MONTHS` | arxivlanmaydi, o'chiriladi (ilova xatolarining namunalari; guruhlar `client_error_groups` da qoladi, 34-bo'lim). Bo'laklar faqat shu oynadan boshlab yaratiladi |

**`analytics_events` haqida ikki ogohlantirish.** (1) Kod orqaga qaytarilsa-yu, migratsiya qaytarilmasa (`migrate:rollback`
qilinmasa), jadval bazada qoladi, lekin `config/partitions.php` dagi yozuvi yo'qoladi: **uni hech narsa o'chirmaydi** —
saqlash muddati to'xtaydi. Unda maxfiylik siyosatidagi muddatga rioya qilish uchun migratsiyani ham qaytaring
(`php artisan migrate:rollback --path=database/migrations/2026_12_08_100000_create_analytics_events_table.php`, jadvalni oylari bilan o'chiradi) yoki eski oylarni qo'lda o'chiring. (2) Scheduler
uzoq to'xtab qolgan bo'lsa, oylar ulanmagani uchun yozuvlar «zaxira» (DEFAULT) bo'lakka tushadi; keyingi
`db:partitions:ensure` ularni o'z oyiga ko'chirayotganda jadvalni qulflaydi va shu vaqt ichida **statistika yozuvi
to'xtaydi** (`POST /analytics/events` kutadi yoki nginx'ning qisqa kutish vaqtidan keyin yo'qoladi; buyurtmalarga ta'sir
qilmaydi). DEFAULT katta bo'lsa (`db:partitions:status`), `ensure` ni tinch vaqtda qo'lda ishga tushiring.

Qolgan ixtiyoriy sozlamalar (standart qiymatlar yaxshi; `backend/.env.example` da izoh sifatida turibdi, kerak bo'lsa `backend/.env` ga ko'chiring): `PARTITIONS_FIRST_MONTH` (2026-01, migratsiya yaratadigan birinchi oy), `PARTITIONS_INLINE_MAX_ROWS` (200000, undan katta jadval onlayn ko'chiriladi, pastga qarang), `PARTITIONS_LOCK_TIMEOUT` (2s), `PARTITIONS_DETACH_LOCK_TIMEOUT` (3s), `ARCHIVE_ALLOW_LOCAL_ONLY` (standart o'chiq, pastga qarang). O'zgartirgandan keyin: `docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler`.

**Har kecha nima bo'ladi** (UTC; Toshkent = +5):
1. **00:40 (05:40)** `db:partitions:ensure`: kelgusi 3 oy uchun bo'laklarni tayyorlaydi va «zaxira» (DEFAULT) bo'lakka tushib qolgan qatorlarni o'z oyiga ko'chiradi.
2. **21:30 (02:30)** `backup` xizmati kunlik `pg_dump` dan keyin `archive-partitions.sh` ni ishga tushiradi: avval ajratilgan oylarni (`detached`) `pg_dump -Fc` bilan faylga oladi (`backups/archive/<jadval>/<YYYY-MM>.dump`), `sha256` hisoblaydi, S3 ga yuklaydi (`ARCHIVE_S3_*`, bo'sh bo'lsa `BACKUP_S3_*`; `<prefiks>/archive/<jadval>/`), **faylni S3 dan qayta yuklab oladi**, `sha256` va `pg_restore --list` ni tekshiradi; shundagina holat `verified` bo'ladi.
3. **22:40 (03:40)** `db:partitions:archive`: (a) bazadagi eng eski oylar (jadvalning «bazada saqlanadi» chegarasidan eskilari) asosiy jadvaldan **ajratiladi** (o'chirilmaydi; holat `detached`); (b) tasdiqlanganiga (`verified`) 3 kundan ko'p bo'lgan oylar bazadan o'chiriladi (`dropped`).
Natijada eski oy avval ajratiladi, keyingi kecha faylga olinib S3 da tekshiriladi, kamida 3 kundan keyin o'chadi. **Tasdiqlangan tashqi nusxasiz hech narsa o'chirilmaydi.** Arxiv fayllariga bucket'da lifecycle (muddatli o'chirish) qo'ymang; imkon bo'lsa Object Lock yoki versiyalash yoqing. Arxiv uchun o'chirish huquqi **yo'q** alohida kalit bering (ildiz `.env` da `ARCHIVE_S3_ACCESS_KEY`, `ARCHIVE_S3_SECRET`, kerak bo'lsa alohida `ARCHIVE_S3_BUCKET`). Skript har kecha kichik sinov fayli bilan kalit o'chira oladimi tekshiradi: o'chira olsa logda `DIQQAT: arxiv kaliti S3 dan O'CHIRA OLADI` chiqadi (natija `monitoring_markers` dagi `archive` belgisida). `BACKUP_S3_RETENTION_DAYS` faqat prefiks ildizidagi `rizqim-*.dump` fayllarini o'chiradi, `pitr/` va `archive/` ga tegmaydi.

**S3 bo'lmasa.** Arxiv fayli faqat serverdagi `backups/archive/` da qoladi (holat `uploaded`), bazadan **hech narsa o'chirilmaydi** va jurnallar bazada o'sishda davom etadi (`notification_logs` bundan mustasno: u arxivsiz o'chiriladi). `backend/.env` da `ARCHIVE_ALLOW_LOCAL_ONLY=1` bo'lsa mahalliy nusxa yetarli hisoblanib bo'lak o'chiriladi: **tavsiya etilmaydi**, server yo'qolsa arxiv ham yo'qoladi.

**Arxivlangan oyni qayta o'qish (bitta buyruq):**
```bash
scripts/archive-restore.sh audit_logs 2026-03
```
Fayl serverda bo'lmasa S3 dan oladi, `sha256` ni katalog bilan solishtiradi va oyni **alohida** `rizqim_archive` bazasiga tiklaydi (ish bazasiga tegmaydi). Oxirida qatorlar soni va tayyor buyruq chiqadi, masalan: `docker compose exec backup psql -d rizqim_archive -c 'SELECT * FROM audit_logs_2026_03 ORDER BY id DESC LIMIT 20'`. Fayl hajmiga qarab soniyalar-daqiqalar. Fiskal cheklar uchun jadval nomi `fiscal_receipts`. Xato `XATO:` qatori bilan chiqadi (oy katalogda yo'q, fayl buzilgan, S3 ga ulanib bo'lmadi). `--attach` (bo'lakni ish bazasiga qaytarib ulash) faqat mutaxassis uchun va tasdiq uchun bo'lak nomini yozishni so'raydi.

**Ogohlantirish: oldinda oylar yetishmaydi (`partitions`).** Odatda scheduler har kuni 05:40 da kelgusi oylarni o'zi tayyorlaydi; ogohlantirish kelsa, scheduler ishlamayotgan bo'lishi mumkin (`docker compose ps scheduler`). Tuzatish — bitta buyruq:
```bash
docker compose exec -u www-data backend php artisan db:partitions:ensure
```
Bir necha soniya. Holatni ko'rish: `docker compose exec -u www-data backend php artisan db:partitions:status` (jadval; `Hammasi joyida.` chiqsa muammo yo'q, aks holda chiqish kodi 1 va nima qilish yozilgan). Ogohlantirish kelguncha ham hech narsa yo'qolmaydi: oy bo'lagi bo'lmasa qatorlar «zaxira» bo'lakka yoziladi va `ensure` ularni o'z oyiga ko'chiradi. «Arxivlashda N ta xato» yoki «N ta ajratilgan bo'lim 3 kundan beri yuklanmagan» chiqsa: `docker compose logs backup` da `XATO:` qatorini o'qing, S3 sozlamasini tuzating va `scripts/archive-partitions.sh` ni qo'lda ishga tushiring (qayta urinadi).

**Pilot paytida: bazasida ma'lumot bor o'rnatish.** Migratsiya har bir jadvalni bitta tranzaksiyada o'zi bo'ladi: shu vaqt ichida shu jadvalga **yozish to'xtaydi** (o'qish davom etadi), taxminan har 140 000 qatorga 1 soniya (o'lchangan: 190 000 qator 1,3 soniya; 5 000 000 qator taxminan 36 soniya). Nusxa asl jadval bilan qator-qator solishtiriladi; farq bo'lsa hech narsa o'zgarmaydi. Jadvalda `PARTITIONS_INLINE_MAX_ROWS` (200 000) dan ko'p qator bo'lsa migratsiya to'xtaydi va qatorlar sonini, necha soniya yozish to'xtashini va bajariladigan buyruqni aytadi; to'xtab qolgan deploy ilovani ko'tarmaydi. Unda **kechasi**, tinch vaqtda, texnik yordamchi bilan:
```bash
docker compose exec backup sh /usr/local/bin/backup.sh                                       # zaxira
docker compose exec -u www-data -e PARTITIONS_INLINE_MAX_ROWS=<xabardagi son> backend php artisan migrate --force
```
Shu soniyalarda kassalar internetsiz rejimda sotishda davom etadi, yozuvlar keyin yuboriladi. Jadval band bo'lsa (uzoq davom etayotgan tranzaksiya) migratsiya kutib turmaydi: bir necha soniyadan keyin xato beradi; birozdan keyin qayta bajaring. Boshqa yo'l (onlayn ko'chirish) yo'q.

## 21. Ogohlantirishlar

Boshqaruv markazi har daqiqada (`scheduler` ichida) 30 ta qoidani tekshiradi (11-bo'lim). Ogohlantirish **Telegram**'ga `TELEGRAM_OPS_CHAT_ID` guruhiga (bo'sh bo'lsa `TELEGRAM_SUPERADMIN_CHAT_ID` ga) keladi: botni shu guruhga qo'shing, guruhga egasi va texnik yordamchi a'zo bo'lsin. Xabar ko'rinishi:
```
[KRITIK] Baza turgan disk 91 % to'lgan, bo'sh joy 12.3 GB
Disk to'lib bormoqda
Nima qilish kerak: Keraksiz fayllarni o'chiring yoki diskni kengaytiring; pg_wal katta bo'lsa WAL yuborilishini tekshiring.
Boshlangan: 02.12.2026 14:05
<markazdagi havola>
```
Muammo hal bo'lganda ham xabar keladi. Yuborish qoidalari:
- Hali yuborilmagan ochiq ogohlantirish har daqiqada qayta taklif qilinadi: chegara, Telegram yoki Redis ishlamay turgani faqat kechiktiradi, yo'qotmaydi. KRITIK'lar birinchi ketadi.
- Bir qoidadan bir vaqtda 3 tadan ko'p ogohlantirish bo'lsa (masalan internet uzilib 100 ta kassa oflayn), ular **bitta** xabar bo'lib keladi: «Ish vaqtida aloqasi yo'q kassa: 100 ta: ... va yana 97 ta». Tiklanganda ham bitta: «30 tasi tiklandi». Qoidalar navbat bilan yuboriladi: bitta shovqinli qoida boshqalarini to'sib qo'ymaydi.
- DIQQAT darajasidagilar: soatiga ko'pi bilan 20 ta xabar (guruh xabari bitta hisoblanadi). KRITIK'lar bu songa kirmaydi (har qoida uchun soatiga 10 ta xabargacha, faqat cheksiz takrorlanishdan himoya). Chegaradan oshganlari jim qolmaydi: soatiga bitta «Yana N ta ogohlantirish ochiq: ...» xabari keladi, chegara bo'shagach hali ochiq turganlari yuboriladi.
- «HAL QILINDI» xabari har doim yuboriladi. Muammo «HAL QILINDI» dan keyin qaytsa, darhol yana yuboriladi. DIQQAT KRITIK'ka aylansa, qayta yuboriladi.
- Telegram javob bermasa xabar navbatga qo'yiladi; navbat ishchisi uni 10 daqiqada yubormasa, scheduler o'zi to'g'ridan-to'g'ri yuboradi.
- Shunday qilib soatiga ko'pi bilan: 20 ta DIQQAT xabari + har qoida uchun 10 ta KRITIK xabari + «HAL QILINDI» xabarlari (ko'p bo'lsa qoida bo'yicha bitta) + 1 ta umumiy xabar.

**Chegaralarni o'zgartirish.** Boshqaruv markazi → **Monitoring → Qoidalar**: har qoidaning chegarasi, oynasi va Telegram'ga yuborilishi shu yerda o'zgaradi (env va qayta ishga tushirish kerak emas). Quyidagi jadvaldagi chegaralar standart qiymatlar.

| Qoida (markazda) | Nimani bildiradi | Standart chegara | Daraja | Nima qilish (Telegram'dagi matn) |
|---|---|---|---|---|
| Yiqilgan vazifalar ko'payishi | Oxirgi daqiqalarda yiqilgan fon vazifalari soni oshdi | 10 ta / 15 daqiqa | DIQQAT | Monitoring → Yiqilgan vazifalar bo'limida xatoni o'qing va sababini tuzatib, vazifani qayta yuboring. |
| Navbat to'planishi | Navbatda vazifalar to'planib qoldi yoki eng eskisi uzoq kutmoqda (`sweep` va `reports` navbati bu qoidaga kirmaydi: ular pastdagi ikki alohida qoidada, faqat kutish vaqti bo'yicha; V to'lqinidan ularning soni ogohlantirish emas, 45.5) | 500 ta; eng eskisi 10 daqiqa | DIQQAT | Navbat ishchisi ishlayotganini tekshiring (`docker compose ps queue`) va kerak bo'lsa qayta ishga tushiring. |
| Ish vaqtida aloqasi yo'q kassa | Ish vaqtida kassa yoki oshxona ekrani aloqada emas | 15 daqiqa | DIQQAT | Restoranga qo'ng'iroq qilib kassaning interneti va ilovasini tekshirtiring. |
| Fiskal cheklar yiqilishi | Fiskal chek soliq tizimida ro'yxatdan o'tmadi | 1 ta / 60 daqiqa | KRITIK | Yiqilgan cheklarni Kassalar bo'limida ko'ring va xato sababini (STIR, kassa raqami, OFD) tuzating. |
| Hisob-kitob xatolari | Yetkazilgan buyurtma puli hisobga yozilmadi | 1 ta | KRITIK | Moliya bo'limida hisobga yozilmagan buyurtmalarni ko'ring; tizim ularni har 10 daqiqada qayta urinadi. |
| Zaxira nusxa eskirgan | Kunlik `pg_dump` zaxirasi eski | 26 soat | KRITIK | `backup` xizmatini tekshiring: `docker compose logs backup`; so'ng `docker compose exec backup sh /usr/local/bin/backup.sh` bilan zaxira oling. |
| Scheduler to'xtagan | Rejalashtirilgan ishlar ishlamayapti | 180 soniya | KRITIK | `scheduler` xizmatini tekshiring va qayta ishga tushiring: `docker compose restart scheduler`. |
| Bazaga ulanishlar ko'p | Postgres'ga ochiq ulanishlar ruxsat etilganning ulushidan oshdi: yangi so'rovlar ulana olmay qolishi mumkin | 80 % | KRITIK | Tafsilotlarda qaysi manzil ko'p ulanish ochganini ko'ring va o'sha xizmatni qayta ishga tushiring. |
| Uzoq davom etayotgan tranzaksiya | Bazada bitta tranzaksiya juda uzoq ochiq: tozalashni to'xtatadi, boshqalarni qulflashi mumkin | 300 soniya ishlayotgan; 60 soniya ochiq qolib turgan | DIQQAT | Tafsilotlardagi jarayon (pid) nima ekanini aniqlang; osilib qolgan bo'lsa `SELECT pg_terminate_backend(pid)` bilan to'xtating. |
| Bazada qulf kutayotgan so'rovlar | Bir nechta so'rov boshqasining qulfini uzoq kutmoqda: kassalar sekinlashadi | 3 ta so'rov, 30 soniya | DIQQAT | Qulfni ushlab turgan uzoq tranzaksiyani toping (Uzoq davom etayotgan tranzaksiya ogohlantirishi) va uni to'xtating. |
| Uzluksiz zaxira (WAL) yuborilmayapti | Bazaning o'zgarishlari zaxira omboriga ketmayapti: PITR zanjiri uzilmoqda | 10 ta fayl kutmoqda yoki 5 daqiqa xato | KRITIK | Zaxira omborini (S3) va `backup` xizmati logini tekshiring; ishlay boshlagach to'liq zaxira o'zi olinadi (17-bo'lim). |
| Uzluksiz zaxira (PITR) eskirgan | Oxirgi nusxa eski yoki zaxira xizmati holatni yozmayapti; S3 sozlamasi chala | har qanday nusxa 26 soat; to'liq 8 kun; holat 15 daqiqa | KRITIK | `backup` xizmati ishlayotganini tekshiring (`docker compose logs backup`), so'ng `docker compose exec backup sh /usr/local/bin/backup.sh --pitr-backup` bajaring. |
| Tiklash mashqi | Mashq uzoq o'tkazilmagan yoki oxirgisi muvaffaqiyatsiz | 35 kun (DIQQAT); oxirgisi xato (KRITIK) | DIQQAT / KRITIK | Serverda `scripts/restore-drill.sh` ni ishga tushiring va hisobotdagi xato qatorini o'qing (19-bo'lim). |
| Disk to'lib bormoqda | Baza yoki zaxira ombori turgan disk to'lib bormoqda | 80 % DIQQAT; 90 % KRITIK | DIQQAT / KRITIK | Keraksiz fayllarni o'chiring yoki diskni kengaytiring; `pg_wal` katta bo'lsa WAL yuborilishini tekshiring. |
| Redis xotirasi to'lib bormoqda | Redis xotirasi chegaraga yaqin: to'lsa navbatga vazifa qo'shilmaydi | 80 % DIQQAT; 90 % KRITIK | DIQQAT / KRITIK | Navbatda to'planib qolgan vazifalar bormi ko'ring (navbat ishchisi), yoki Redis `maxmemory` ni oshiring. |
| Navbat ishchisi to'xtagan | Ishchi har daqiqalik tekshiruv vazifasini bajarmadi: Telegram xabarlari va fon vazifalari ketmayapti | 180 soniya | KRITIK | `queue` xizmatini qayta ishga tushiring: `docker compose restart queue`; logida xato bo'lsa uni tuzating. |
| Real vaqt (Reverb) ishlamayapti | Real vaqt yangilanishlari ishonchsiz; ilovalar tezroq so'rov bilan ishlaydi, buyurtmalar yo'qolmaydi | 3 daqiqa | DIQQAT | `reverb` va `queue` xizmatlarini tekshiring: `docker compose ps reverb queue`; kerak bo'lsa qayta ishga tushiring (6-bo'lim). |
| Jadvallarda o'lik qatorlar ko'p | Asosiy jadvallarda o'chirilgan, lekin tozalanmagan qatorlar ko'p yoki uzoq tozalanmagan | 20 % (va 100 000 dan ko'p qator); 24 soat tozalanmagan | DIQQAT | Kechasi o'sha jadvalga `VACUUM (ANALYZE)` bajaring; takrorlansa `autovacuum` sozlamasini ko'rib chiqing. |
| Jurnallarning oylik bo'limlari | Oldindagi oylar tayyor emas, «zaxira» bo'limda qatorlar bor yoki arxivlashda xato | oldinda kamida 2 oy; zaxira bo'limda 0 qator | KRITIK (oylar yetishmasa) / DIQQAT | `php artisan db:partitions:ensure` bajaring; xabar boshqa buyruqni aytsa, o'shani bajaring (20-bo'lim). |
| Sweep navbati kechikmoqda (tannarx va ombor) (`sweep_queue_age`, S to'lqini) | Tannarx va ombor qoldig'ini hisoblaydigan fon vazifalari (har 5 daqiqada) navbatda uzoq kutmoqda: foyda hisoboti va qoldiqlar orqada. Sotuv, to'lov va cheklarga ta'sir qilmaydi | eng eski vazifa 15 daqiqa DIQQAT; 60 daqiqa KRITIK | DIQQAT / KRITIK | `queue-sweep` xizmatini tekshiring (`docker compose ps queue-sweep`; `docker compose logs --tail=100 queue-sweep`), kerak bo'lsa `docker compose up -d queue-sweep`. Navbat bo'shagach hisob o'zi yetib oladi (45-bo'lim). |
| Hisobotlar navbati kechikmoqda (`reports_queue_age`, S to'lqini) | `reports` navbatidagi vazifalar (kechki Telegram hisobotlari, CSV eksport, statistika yig'malari) uzoq kutmoqda | eng eski vazifa 30 daqiqa DIQQAT; 120 daqiqa KRITIK | DIQQAT / KRITIK | `queue-reports` xizmatini tekshiring (`docker compose ps queue-reports`; loglar), kerak bo'lsa `docker compose restart queue-reports` (45-bo'lim). |
| Buyurtma signallariga javob berilmayapti (`alerts_expired_spike`, 8-bosqich) | Yangi buyurtma signali 10 daqiqa chalindi (telefonlar, Telegram, SMS), hech kim javob bermadi | oxirgi 60 daqiqada 3 ta DIQQAT; ular 3 ta va undan ko'p ovqatxonada bo'lsa KRITIK | DIQQAT / KRITIK | Tafsilotdagi ovqatxonaga qo'ng'iroq qiling. Bir nechta ovqatxona birdan bo'lsa signalning o'zi yetmayapti: `queue` xizmati, Firebase, SMS ([PARTNER_APP.md](PARTNER_APP.md), «Signal eshitilmadi»). |
| Signal navbati kechikmoqda (`alerts_queue_age`, 8-bosqich) | Signalni telefonlarga yuboradigan vazifalar (`PARTNER_ALERTS_QUEUE` navbati) kutib qoldi: telefonlar jim. Birorta ovqatxonada ilova yoqilmagan bo'lsa tekshirilmaydi | eng eski vazifa 2 daqiqa DIQQAT; 5 daqiqa KRITIK | DIQQAT / KRITIK | `docker compose ps queue`; buyrug'ida `--queue=alerts,default,broadcasts` borligi; `docker compose logs --tail=100 queue`; `docker compose up -d queue`. Tuzalguncha pilot ovqatxonalarni telefonda ogohlantiring. |
| Rasmlar o'qilmayapti yoki kechikmoqda (`photos_queue_age`) | Restoranlar yuborgan rasmlar kutmoqda va birortasini o'qish boshlanmayapti, yoki navbat yuryapti-yu, bitta rasm juda uzoq kutmoqda. Sotuv, to'lov va cheklarga ta'sir qilmaydi | 10 daqiqadan beri birortasi boshlanmadi KRITIK; navbat yursa ham bitta rasm 40 daqiqadan beri kutmoqda DIQQAT | DIQQAT / KRITIK | KRITIK: `docker compose ps queue-photos`; `docker compose logs --tail=100 queue-photos`; `docker compose up -d queue-photos`. DIQQAT: ildizdagi `.env` da `QUEUE_PHOTOS_WORKERS` ni oshirib, shu buyruq ([MENU_PHOTO.md](MENU_PHOTO.md)). |
| Ma'lumotlar bazasi javob bermayapti (qoida emas, har doim yoqiq) | Baza ishlamayapti: ilova va qolgan ogohlantirishlar ham ishlamaydi. Scheduler bazaga murojaat qilmasdan to'g'ridan-to'g'ri Telegram'ga yozadi; baza uzilib-ulanib tursa ham 15 daqiqada bitta xabar (necha marta uzilgani bilan); baza 3 daqiqa barqaror ishlagach «yana javob bermoqda» xabari keladi. Disk to'lgan bo'lsa ham takrorlanib ketmaydi (holat xotirada saqlanadi; u ham bo'lmasa soatda bir marta) | har 15 daqiqada bir marta | KRITIK | Serverda `docker compose ps postgres`, `docker compose logs --tail=50 postgres`; disk to'lmaganini tekshiring (`df -h`). |
| Redis xotirasi to'lib bormoqda: Redis javob bermayapti | Redis ishlamayapti. Savdo davom etadi, navbat va limitlar bazada ishlaydi, hammasi sekinroq (53-bo'lim). Bu vaqtda scheduler va navbat ishchisi qoidalari «noma'lum» deydi (ular Redis'da yozadi), xabar bitta: Redis | javob yo'q | KRITIK | `docker compose ps redis`, `docker compose logs --tail=50 redis`; kerak bo'lsa `docker compose restart redis`. |
| HTTPS sertifikati muddati tugayapti | Sertifikat tugashiga oz qoldi: tugasa mijozlar ilovani ocholmaydi | 14 kun DIQQAT; 3 kun KRITIK | DIQQAT / KRITIK | Sertifikatni yangilang (masalan `certbot renew`) va proksi serverni qayta yuklang. |
| Fiskal cheklar yiqilishi: 30 kundan eski chek | Savdoning fiskal cheki qayta urinish muddati (`FISCAL_RETRY_MAX_AGE_DAYS`, 30 kun) ichida ro'yxatdan o'tmadi: savdo soliqda ko'rinmaydi va chek endi o'zi qayta yuborilmaydi. Chek `failed` holatidan chiqmaguncha (qo'lda qayta yuborilib ro'yxatdan o'tmaguncha) ogohlantirish ochiq turadi; matnda soni va eng eski sana | 1 ta | KRITIK | Kassalar bo'limida yiqilgan cheklarni ko'ring va «Qayta yuborish» bilan qo'lda qayta yuboring. |
| Fiskal cheklar yiqilishi: 30 kundan ortiq kutayotgan chek | Chek 30 kundan ortiq `pending` holatida turibdi: bunday chek bo'lmasligi kerak (qayta yuborish ishi uni o'zi `failed` qiladi), demak bu ish to'xtagan | 1 ta | KRITIK | `scheduler` ishlayotganini tekshiring (`docker compose ps scheduler`) va cheklarni Kassalar bo'limida qo'lda qayta yuboring. |
| Uzluksiz zaxira (PITR) eskirgan: tashqi nusxa yo'q | PITR yoqilgan, lekin S3 sozlanmagan: yagona nusxa baza bilan bir diskda, disk buzilsa hammasi yo'qoladi. Doimiy ogohlantirish: bir marta yuboriladi va S3 sozlanguncha markazda ochiq turadi | S3 yo'q | DIQQAT | S3 kalitlarini (`PITR_S3_*`) ildizdagi `.env` ga yozing (17-bo'lim). |
| Tiklash mashqi: ilova tekshiruvisiz | Oylik avtomatik mashq ilova tekshiruvini (`db:restore-smoke`) o'tkazmaydi: u o'tgan hisoblanadi, lekin to'liq tekshirilmagan. Ilova tekshiruvi bilan to'liq mashq uzoq bo'lmagan | 100 kun | DIQQAT | Serverda `scripts/restore-drill.sh` ni ishga tushiring (choragida bir marta, 19-bo'lim). |
| Jurnallarning oylik bo'limlari: himoya triggeri yo'q | `fiscal_receipt_keys_insert` yoki audit triggeri yo'qolgan: fiskal cheklar takrorlanishdan himoyasiz | trigger yo'q | KRITIK | `php artisan db:partitions:ensure` bajaring (triggerni tiklaydi); ogohlantirish yopilmasa texnik yordamga murojaat qiling. |
| Jurnallarning oylik bo'limlari: arxiv kaliti o'chira oladi | Jurnallar arxivi yoziladigan S3 kaliti fayllarni o'chira oladi: arxiv himoyasiz | kalit o'chira oladi | DIQQAT | O'chirish huquqi yo'q alohida kalit bering (`ARCHIVE_S3_ACCESS_KEY`, `ARCHIVE_S3_SECRET`; 20-bo'lim). |
| Jurnallarning oylik bo'limlari: arxiv faqat shu serverda | S3 yo'q: eski oylar faqat shu serverdagi faylga arxivlangan, bazadan o'chirilmaydi va disk buzilsa yo'qoladi | 1 ta oy | DIQQAT | S3 kalitlarini yozing (20-bo'lim). |
| Jurnallarning oylik bo'limlari: RLS yozuvni rad etdi (M4) | Do'kon so'rovining yozuvini PostgreSQL qator himoyasi bilan rad etdi (kassa yoki panel server xatosi oldi): yo birov boshqa do'kon nomidan yozmoqchi bo'lgan, yo qonuniy amal adashib rad etilgan. Matnda jadval, yo'l, do'kon va necha marta; oxirgisidan bir soat o'tgach o'zi yopiladi | 1 ta | KRITIK | Qonuniy amal bo'lsa darhol o'chiring: ildizdagi `.env` da `TENANT_RLS=0`, `docker compose up -d`; log qatorini dasturchiga yuboring (24-bo'lim). |
| Jurnallarning oylik bo'limlari: RLS yoqilgan, lekin ishlamayapti (M4) | `TENANT_RLS=1`, ammo `rizqim_tenant` roli yo'q, unga o'tib bo'lmaydi, u himoyani chetlab o'tadi yoki unda huquq yetishmaydi: so'rovlar himoyasiz bajariladi (huquq yetishmasa xato beradi). Har daqiqada bazaning o'zidan so'raladi, holat tuzalmaguncha ochiq turadi. Ilova rolining o'zi siyosatga tushib qolgan bo'lsa ham shu yerda chiqadi | darhol | KRITIK | `docker compose run --rm db-roles`, so'ng `app:check-production` (24-bo'lim). |
| Jurnallarning oylik bo'limlari: RLS jadvali himoyasiz (M4) | `TENANT_RLS=1`, ammo 20 ta jadvaldan birida himoya o'chirilgan yoki `tenant` siyosati kelishilgan ko'rinishda emas: do'kon tranzaksiyasi o'sha jadvalda boshqa do'konlarni ko'radi. Matnda jadval nomlari; tuzalmaguncha ochiq turadi | 1 ta jadval | KRITIK | Siyosatni tiklang (24-bo'limdagi SQL) yoki `TENANT_RLS=0`. |
| Jurnallarning oylik bo'limlari: RLS holatini tekshirib bo'lmadi (M4) | `TENANT_RLS=1`, lekin tekshiruv so'rovi ishlamadi: himoya ishlayotgani tasdiqlanmagan | 1 marta | DIQQAT | Takrorlansa `php artisan app:check-production` ni ishga tushirib xatoni o'qing (24-bo'lim). |
| Jurnallarning oylik bo'limlari: egasi roli yo'q | Rollar ajratilgan, lekin scheduler'da `DB_OWNER_USERNAME`/`DB_OWNER_PASSWORD` yo'q: har kechagi `db:partitions:ensure`/`:archive` rad etiladi, keyingi oylar tayyorlanmaydi | darhol | KRITIK | Ildizdagi `.env` ga egasi rolini yozing va `docker compose up -d scheduler` (22-bo'lim). |

Eslatma: `db:partitions:ensure` kabi `php artisan` buyruqlari `docker compose exec -u www-data backend ...` ichida bajariladi. PITR, tiklash mashqi va disk qoidalari uzluksiz zaxira **yoqilmagan** (`PITR_ENABLED` bo'sh) bo'lsa jim turadi: markazda «O'chiq» ko'rinadi.

**Server butunlay o'chsa, ichkaridan hech narsa ogohlantirmaydi.** Shuning uchun ikkita bepul tashqi kuzatuvchi kerak (har biri ~10 daqiqa; ikkalasi ham tashqi xizmat, tugma nomlari vaqt o'tishi bilan o'zgarishi mumkin: haqiqiy hisobda tekshirilmagan).

*1) UptimeRobot: «sayt javob bermayapti».*
1. uptimerobot.com da bepul hisob oching.
2. **Add New Monitor** → turi **Keyword**.
3. URL: `https://<domen>/api/v1/health`; kalit so'z: `"status":"ok"`; ogohlantirish: kalit so'z **topilmasa** (Keyword does not exist).
4. Tekshirish oralig'i: 5 daqiqa (bepul tarifda eng kami).
5. **Alert Contacts** ga egasining Telegram'i yoki e-pochtasini qo'shing (Telegram: UptimeRobot'ning Telegram integratsiyasi) va monitorga bog'lang.
6. Saqlang: bir daqiqadan keyin monitor «Up» bo'lishi kerak. «Down» bo'lib tursa, `curl -i https://<domen>/api/v1/health` ni serverda tekshiring (2-bo'lim).

*2) healthchecks.io: «server yoki scheduler jim bo'lib qoldi» (o'lik odam kalitga o'xshash).*
1. healthchecks.io da bepul hisob oching.
2. Birinchi tekshiruv: **Add Check**, nomi `rizqim-scheduler`, **Period 1 minute**, **Grace Time 5 minutes**. Ko'rsatilgan ping manzilini (`https://hc-ping.com/<uuid>`) nusxalang.
3. Ildizdagi `.env` ga yozing: `HEALTHCHECKS_PING_URL=https://hc-ping.com/<uuid>` va `docker compose up -d`. Scheduler har daqiqalik tekshiruv tugagach shu manzilga so'rov yuboradi; server, scheduler yoki baza ishlamasa so'rovlar to'xtaydi.
4. Ikkinchi tekshiruv: `rizqim-pitr`, **Period 1 day**, **Grace Time 2 hours** (26 soatdan keyin ogohlantiradi). Uning manzilini `.env` ga `PITR_PING_URL=...` deb yozing va `docker compose up -d backup`. `backup` xizmati har muvaffaqiyatli uzluksiz zaxiradan keyin shunga so'rov yuboradi (birinchisi to'liq nusxa tugagach).
5. **Integrations** bo'limida egasining Telegram'i yoki e-pochtasini ulang va ikkala tekshiruvga bog'lang.
6. Tekshirish: 1–2 daqiqadan keyin `rizqim-scheduler` yashil («Up») bo'ladi. `.env` da manzil bo'sh bo'lsa hech narsa yuborilmaydi.

## 22. Baza rollari (M4)

Ilova bazaga jadvallar egasi yoki superuser sifatida ulanmaydi: ilovadagi xato (yoki buzg'unchi) jadvalni o'chira, trigger va
himoyalarni o'chira olmaydi. Rollar:

| Rol | Kim ishlatadi | Huquqi |
|---|---|---|
| bootstrap superuser (`POSTGRES_USER`, mavjud o'rnatishda eski `DB_USERNAME`) | `postgres` konteyneri, `backup` (pg_dump, pgBackRest, tiklash mashqi, jurnallar arxivi), `db-roles` | hammasi |
| `rizqim_owner` (`DB_OWNER_USERNAME`) | migratsiyalar (`backend` konteyneri ishga tushganda, `php artisan migrate`), `db:partitions:ensure` (00:40 UTC) va `db:partitions:archive` (22:40 UTC, `scheduler`) | sxemadagi hamma obyektning egasi |
| `rizqim_app` (`DB_USERNAME`) | php-fpm (PgBouncer orqali), queue, queue-reports, scheduler, reverb | faqat SELECT/INSERT/UPDATE/DELETE, ketma-ketliklar, `pg_monitor` (Monitoring uchun); 3-bosqichdan `BYPASSRLS` va `rizqim_tenant` ga o'tish huquqi (24-bo'lim) |
| `rizqim_tenant` (`DB_TENANT_ROLE`, 3-bosqich) | hech kim ulanmaydi (parolsiz, NOLOGIN): `TENANT_RLS=1` bo'lsa ilova do'kon so'rovining tranzaksiyasi ichida shu rolga o'tadi | `rizqim_app` niki bilan bir xil o'qish-yozish; qator himoyasi (RLS) faqat shu rolga ta'sir qiladi |

`DB_OWNER_USERNAME` bo'sh bo'lsa hammasi avvalgidek bitta rol bilan ishlaydi (`app:check-production` faqat ogohlantiradi).
Egasining paroli faqat `backend` (migratsiya uchun; php-fpm ishga tushishidan oldin muhitdan o'chiriladi) va `scheduler`
konteynerlariga beriladi, `bootstrap/cache/config.php` ga hech qachon yozilmaydi (`app:check-production` tekshiradi). Uni
`backend/.env` ga yozmang: u fayl hamma konteynerga tushadi.

**`db-roles` xizmati** (`scripts/db-roles.sh`, bir martalik) har `docker compose up` da backend, queue, scheduler, reverb va
pgbouncer'dan oldin ishlaydi: yo'q rollarni yaratadi, parollarni `.env` dan qo'yadi, huquqlarni beradi (egasi keyin yaratadigan
jadval va oylar uchun ham) va egasi `rizqim_owner` bo'lmagan har obyektni unga o'tkazadi. Har obyekt alohida, 2 soniyalik
kutish chegarasi bilan; band obyektlarni 5 soniyada bir qayta urinadi, boshlanishidan 300 soniya o'tgach boshqa urinmaydi
(odatda ularni kechki `pg_dump` ushlab turadi). Ilova ishlab turganda qo'lda ishga tushirilsa, band jadvalga har urinishda
o'qish va yozish ham 2 soniyagacha kutib qoladi (o'lchangan: `orders` dagi oddiy SELECT har urinishda 1,3-1,6 s), shuning uchun
tinch paytda ishga tushiring. Shundan keyin ham band qolganlarini oxirida bitta «XATO: N ta
obyekt ... ko'chirilmadi» qatorida nomlari bilan aytadi, lekin xizmat 0 bilan tugaydi va stek ishga tushadi: ilovaning
huquqlari egalikka bog'liq emas. Biroq o'sha obyektni o'zgartiradigan keyingi migratsiya «must be owner» bilan yiqiladi va
`backend` qayta-qayta ishga tushib, veb va kassa API'si ishlamay qoladi: bunday qator ko'rinsa, deploy'dan oldin uzun
tranzaksiya yo'qligini tekshirib (pastda) `docker compose run --rm db-roles` ni qayta bajaring. Monitoring buni ham
ko'rsatadi (21-bo'lim: «N ta jadval rizqim_owner niki emas»). Qayta ishga tushirish xavfsiz: ikkinchi marta «ko'chiriladigan
obyekt yo'q» deydi.

**Mavjud o'rnatishda birinchi marta** (jadvallar soniga qarab bir necha soniya). Vaqti: 04:45-05:30 Toshkent. Kechki ishlar
(Toshkent vaqti): 02:30 dan zaxira zanjiri (pgBackRest, so'ng `pg_dump` hamma jadvalni o'qish qulfida ushlaydi, so'ng
jurnallar arxivi), 03:27 `alerts:prune` va 03:47 `courier:prune` (qisqa DELETE), 03:40 `db:partitions:archive`, 03:40 `area-demand:sweep` («Restoran ochilsa xabar bering» so'rovlarining
tungi tekshiruvi: pastda), oyning birinchi dushanbasi 04:00 tiklash mashqi (UTC bo'yicha birinchi
yakshanba 23:00), 05:00 `model:prune` va `queue:prune-failed` (qisqa DELETE: band jadvalni db-roles bir necha soniyadan keyin
qayta uradi, zararsiz), 05:40 `db:partitions:ensure`. Shuning uchun 02:30-04:30 oralig'ida va oyning birinchi dushanbasida
qilmang. `backup` konteyneri `db-roles` tugashini kutadi, shuning uchun `up -d --build` dagi ishga tushishdagi zaxira
(`BACKUP_RUN_ON_START`) rollar ko'chirilib bo'lgach boshlanadi. Boshlashdan oldin uzun
tranzaksiya (ishlab turgan zaxira) yo'qligini tekshiring: quyidagi buyruq hech narsa chiqarmasligi kerak.
```bash
docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Atc "SELECT pid, application_name, state FROM pg_stat_activity WHERE extract(epoch FROM now() - xact_start) > 5"'
docker compose exec backup sh /usr/local/bin/backup.sh        # avval zaxira (tugashini kuting)
# ildizdagi .env: eski DB_USERNAME/DB_PASSWORD -> POSTGRES_USER/POSTGRES_PASSWORD (o'zgarmaydi, superuser bo'lib qoladi);
#   DB_USERNAME=rizqim_app, DB_PASSWORD=<yangi parol>; DB_OWNER_USERNAME=rizqim_owner, DB_OWNER_PASSWORD=<yangi parol>
#   (uchala parol har xil: openssl rand -hex 24)
git pull && docker compose up -d --build                      # db-roles -> pgbouncer -> backend (migrate egasi bilan) -> ...
docker compose logs db-roles                                  # nima ko'chirilgani; «XATO: ... ko'chirilmadi» bo'lmasin
docker compose exec -u www-data backend php artisan app:check-production
docker compose exec -u www-data scheduler php artisan db:partitions:ensure   # egasi bilan ishlashini tekshirish
```
PgBouncer yangi foydalanuvchi bilan qayta ishga tushadi: shu soniyalarda kelgan so'rovlar xato oladi, kassalar oflayn navbatga
yozadi (`pos_sync`). Qaytarish: `.env` da `DB_USERNAME/DB_PASSWORD` ni yana bootstrap qiymatiga qaytaring,
`DB_OWNER_USERNAME` ni bo'sh qiling, `docker compose up -d` (egalik `rizqim_owner` da qoladi, superuser hammasini qila oladi).

**Parolni almashtirish:** ildizdagi `.env` da `DB_PASSWORD` yoki `DB_OWNER_PASSWORD` ni o'zgartiring va
`docker compose up -d db-roles pgbouncer backend queue queue-reports queue-sweep queue-photos scheduler reverb` (db-roles yangi parolni qo'yadi, qolganlari
yangi parol bilan qayta ulanadi). Bootstrap parolini (`POSTGRES_PASSWORD`) almashtirish:
`docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "\password"'` (yangi parolni so'raydi),
so'ng ildizdagi `.env` da `POSTGRES_PASSWORD` ni yangilang va `docker compose up -d --no-deps backup db-roles` (`--no-deps`:
Postgres hozir qayta ishga tushmaydi). `postgres` konteynerining muhiti o'zgargani uchun keyingi to'liq `docker compose up -d`
uni bir marta qayta yaratadi: Postgres bir necha soniya to'xtaydi va ilova uziladi, buni tinch paytda yoki deploy bilan qiling.

**Qo'lda migratsiya va `db:partitions:*`:** `docker compose exec -u www-data scheduler php artisan ...` (yoki `backend`).
`docker compose exec` konteynerning compose'dagi muhitini oladi, shuning uchun bu ikkisida `DB_OWNER_*` bor (entrypoint ularni
faqat php-fpm jarayonlaridan olib tashlaydi). `queue`, `queue-reports`, `reverb` da ular yo'q: u yerda migratsiya «must be
owner» bilan, `db:partitions:*` esa «bo'limlarga tegilmadi» bilan rad etiladi.

**Rad etishlar:** `db:partitions:*` egasi rolisiz ishga tushsa «XATO: bo'limlarga tegilmadi ... DB_OWNER_USERNAME va
DB_OWNER_PASSWORD bering» deydi va 1 bilan chiqadi (hech narsa o'zgarmaydi); Monitoring darhol KRITIK ogohlantiradi (21-bo'lim).
`app:check-production` rollar ajratilgandan keyin superuser, jadvallar egasi yoki `rizqim_owner` ga `SET ROLE` qila oladigan
`DB_USERNAME` bilan konteynerni ishga tushirmaydi. Monitoring egasi roli bilan har daqiqa ulanib tekshiradi: parol xato yoki
jadvallar unga tegishli bo'lmasa KRITIK; boshqa rolniki bo'lib qolgan jadvallar DIQQAT.

## 23. `payments.store_id` yakunlanmagan (M4)

Migratsiya `2026_11_27_100000_add_store_id_to_payments_table` har to'lovga do'konini (buyurtmaniki yoki Payme orqali hisob
to'ldirish so'rovidagi do'kon) yozadi. Do'koni topilmagan to'lov bo'lsa (amalda: buyurtmasiz Payme to'ldirish to'lovi, uning
so'rovi do'kon qo'lda butunlay o'chirilganda yo'qolgan), migratsiya ularni taxmin qilmaydi: ustun NULL ga ruxsat bilan qoladi,
deploy davom etadi, Monitoringda `partitions` tekshiruvi «payments.store_id hali NULL bo'lishi mumkin» DIQQAT ogohlantirishini
sonini ko'rsatib chiqaradi (21-bo'lim; jadval katta bo'lib sanash vaqtida tugamasa, son o'rniga «sanab bo'lmadi» deb yozadi, ogohlantirish yopilmaydi). Bunday to'lovni do'konga bog'langan kassa ko'rmaydi.

Egasi roli bilan (`rizqim_owner`, rollar ajratilmagan bo'lsa `DB_USERNAME`) tekshiring:

```sql
SELECT id, uuid, provider, amount, status, created_at, payload -> 'account' ->> 'order_id' AS reference
FROM payments WHERE store_id IS NULL ORDER BY id;
```

Har birini hal qiling: do'kon ma'lum bo'lsa `UPDATE payments SET store_id = <do'kon id> WHERE id = <id>;`, keraksiz yetim
qator bo'lsa zaxiradan keyin `DELETE FROM payments WHERE id = <id>;`. So'rov 0 qator qaytargach, NOT NULL qadamini yakunlang
(tinch paytda; har buyruq qisqa, kassalar to'xtamaydi):

```sql
SET lock_timeout = '500ms';
ALTER TABLE payments ADD CONSTRAINT payments_store_id_not_null CHECK (store_id IS NOT NULL) NOT VALID;
ALTER TABLE payments VALIDATE CONSTRAINT payments_store_id_not_null;
BEGIN;
ALTER TABLE payments ALTER COLUMN store_id SET NOT NULL;
ALTER TABLE payments DROP CONSTRAINT payments_store_id_not_null;
COMMIT;
```

`lock_timeout` xatosi chiqsa, o'sha buyruqni qayta bajaring. Shundan keyin Monitoring ogohlantirishi o'zi yopiladi.

**Do'konni qo'lda o'chirish (T5).** Pul yoki jurnal qatori bor do'konni bazadan butunlay o'chirib bo'lmaydi: PostgreSQL
`violates foreign key constraint` (23503) bilan rad etadi. Bu qo'llab-quvvatlanadigan amal emas (do'kon ilovada faqat
«yumshoq» o'chiriladi). Shunday zarurat bo'lsa, avval do'konning jurnal qatorlarini egasi roli (`rizqim_owner`) bilan, zaxiradan
keyin o'chiring (`orders`, `payments`, `audit_logs` va h.k., 24-bo'limdagi 26 jadval), so'ng do'konning o'zini.

## 24. Qator darajasidagi himoya: RLS (M4)

**Nimani himoya qiladi.** Ilovadagi xato (unutilgan do'kon filtri, yangi yo'l) bir do'kon xodimiga boshqa do'konning pul
qatorlarini ko'rsatib yoki o'zgartirtirib qo'ymasin: endi buni PostgreSQL'ning o'zi ham rad etadi. 20 ta jadvalda
`tenant` siyosati bor: `orders`, `order_bills`, `payments`, `fiscal_receipts`, `pos_shifts`, `cash_movements`, `pos_refunds`,
`pos_tips`, `pos_qr_payments`, `customer_accounts`, `customer_account_entries`, `vouchers`, `voucher_entries`,
`booking_payments`, `banquet_payments`, `banquet_payment_entries`, `staff_pay_statements`, `store_transactions`,
`store_wallet_transactions`, `audit_logs`. Siyosat faqat `rizqim_tenant` roliga ta'sir qiladi. Do'kon so'rovi (kassa,
hamkor paneli, xodim ilovasi) tranzaksiya ochganda ilova shu rolga o'tadi va do'kon raqamini `app.store_id` ga yozadi
(ikkalasi tranzaksiya bilan birga tugaydi, PgBouncer'da keyingi mijozga o'tmaydi). Shu tranzaksiya ichida boshqa
do'konning qatori o'qilmaydi, uni to'g'ridan-to'g'ri o'zgartirish yoki o'chirish 0 qatorga ta'sir qiladi, boshqa do'kon
nomidan yozish xato beradi. Siyosat **qamramaydigan** narsalar (PostgreSQL shunday ishlaydi): tashqi kalit amallari
(`ON DELETE CASCADE` / `SET NULL` jadval egasi nomidan bajariladi: siyosat ostida bo'lmagan ota qator, masalan foydalanuvchi
yoki filial o'chirilsa, unga bog'langan pul qatorlari qaysi do'konda bo'lmasin birga o'chadi yoki o'zgaradi; shuning uchun
ilova bunday ota qatorlarni o'chirmaydi), o'z do'koni nomidan yozilgan qatorning boshqa do'kon buyurtmasiga ishora qilishi
(`payments` dan tashqari: unda trigger do'konni buyurtmadan oladi) va o'zida `store_id` bo'lmagan bola jadvallar
(`order_items` va h.k.): bularni avvalgidek ilovaning o'zi qo'riqlaydi. Qolgan hammasi (navbat ishchilari, scheduler, vebhuklar, boshqaruv markazi, market, tranzaksiyadan tashqaridagi
o'qishlar) avvalgidek `rizqim_app` roli bilan ishlaydi: unda `BYPASSRLS` bor, siyosat unga tegmaydi. Jadvallar egasi
(`rizqim_owner`: migratsiyalar, `db:partitions:*`) va bootstrap superuser (zaxira, tiklash mashqi) ham chetlab o'tadi.
Bitta rolli o'rnatishda (22-bo'lim bajarilmagan) siyosatlar bor, lekin hech narsani o'zgartirmaydi: ilova jadvallar egasi.
Filial darajasidagi ajratish avvalgidek ilovada.

**Yoqish (rollar ajratilgan bo'lishi shart, 22-bo'lim).** Ikki qadam, orasida kamida bir kun kuzating:
```bash
# 1-qadam: kod. db-roles rizqim_tenant rolini yaratadi va rizqim_app ga BYPASSRLS beradi, migratsiya siyosatlarni qo'yadi
#   (20 ta jadval, har biri soniyaning ulushi; band jadvalni har urinishda 0,5 s dan ortiq kutmaydi va bir daqiqagacha
#   qayta urinadi; shundan keyin ham band bo'lsa «lock timeout» (55P03) bilan to'xtaydi va backend qayta ishga tushganda
#   qolgan jadvallardan davom etadi: qayta ishga tushirish xavfsiz. Jadvallarni uzoq ushlab turadigan yagona narsa
#   kechki zaxira (pg_dump, 21:30 UTC dan) va BACKUP_RUN_ON_START: bu relizni zaxira ketayotgan paytda joylamang). Bu qadamda hech narsa o'zgarmaydi: TENANT_RLS hali yo'q.
git pull && docker compose up -d --build
docker compose logs db-roles | tail -5                # «... rizqim_tenant (do'kon tranzaksiyasi roli, NOLOGIN)»
docker compose exec -u www-data backend php artisan app:check-production
# 2-qadam: yoqish. Ildizdagi .env ga TENANT_RLS=1 yozing
docker compose up -d                                  # backend, queue, scheduler, reverb yangi sozlama bilan qayta yaratiladi (soniyalar)
```
`app:check-production` `TENANT_RLS=1` bilan konteynerni ishga tushirmaydi, agar rol nomi noto'g'ri bo'lsa, ilova
`rizqim_tenant` roliga o'ta olmasa, o'sha rol himoyani chetlab o'tsa (superuser, `BYPASSRLS`, jadvallar egasining a'zosi)
yoki unda ilova rolidagi biror huquq yetishmasa: avval `docker compose run --rm db-roles`.
`TENANT_RLS` qanday bo'lmasin, ilova rolining o'zi siyosatga tushib qolgan bo'lsa (unda `BYPASSRLS` yo'q) ham ishga
tushirmaydi: bunda navbat va vebhuklar bu jadvallarda hech narsa ko'rmay qolar edi; migratsiya ham shu holatda siyosatlarni
qo'ymaydi va «Avval rollarni yangilang» deb to'xtaydi.

**Yoqilganini tekshirish.**
```bash
docker compose exec -u www-data backend php artisan app:check-production   # «Qator himoyasi (RLS): yoqilgan ...» qatori
docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Atc "SELECT count(*) FROM pg_class c JOIN pg_policy p ON p.polrelid = c.oid WHERE c.relrowsecurity AND p.polname = '"'"'tenant'"'"'"'   # 20
docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Atc "SELECT rolname, rolbypassrls, rolcanlogin FROM pg_roles WHERE rolname IN ('"'"'rizqim_app'"'"', '"'"'rizqim_tenant'"'"')"'   # rizqim_app|t|t va rizqim_tenant|f|f
```

**Rad etish qanday ko'rinadi.** Do'kon so'rovi boshqa do'kon (yoki hech bir do'kon) nomidan shu jadvallarga yozmoqchi
bo'lsa, PostgreSQL `new row violates row-level security policy for table "..."` (SQLSTATE 42501) deydi. Bunda:
- kassa yoki panel odatdagi server xatosini oladi (HTTP 500, `{"message": "Server Error"}`), amal bajarilmaydi;
- `laravel.log` da (va Sentry'da) KRITIK qator: `tenant_rls: PostgreSQL refused a write (row-level security)` jadval,
  yo'l (masalan `POST api/v1/pos/bills/{uuid}/payments`) va do'kon raqami bilan; qatorda mijoz ma'lumoti yo'q;
- Telegram'ga KRITIK ogohlantirish keladi («Jurnallarning oylik bo'limlari» qoidasi ostida: «Qator himoyasi (RLS) yozuvni
  rad etdi: 3 marta (oxirgisi: jadval payments, yo'l POST api/v1/pos/bills/{uuid}/payments, do'kon 12)»); oxirgi rad
  etishdan bir soat o'tgach o'zi yopiladi. Ogohlantirish Redis keshi orqali ishlaydi (`CACHE_STORE=redis`).

Bu ikki narsadan biri: kimdir boshqa do'kon nomidan yozishga uringan (himoya ishladi) yoki ilovadagi qonuniy yo'l
adashib rad etilgan (xato: kassa ishlamay qoldi). Ikkinchisida **darhol o'chiring** (pastda) va log qatoridagi jadval bilan
yo'lni dasturchiga yuboring. O'qish, o'zgartirish va o'chirishda xato chiqmaydi: begona qator shunchaki ko'rinmaydi
(0 qator), shuning uchun bunday holat logda ham, ogohlantirishda ham bo'lmaydi.

**Himoya holati har daqiqada tekshiriladi.** Ishlab turgan paytda rol yo'qolsa yoki a'zolik olib tashlansa (`TENANT_RLS=1`, ammo
ilova rolga o'ta olmaydi), so'rovlar to'xtamaydi: ular himoyasiz, `TENANT_RLS=0` dagidek bajariladi (kassa to'xtab qolgandan
ko'ra shunisi ma'qul). Buni ikki joy aytadi: o'sha so'rovning o'zi `laravel.log` ga (va Sentry'ga) darhol KRITIK qator yozadi
(`tenant_rls: cannot switch to the tenant role, this request runs WITHOUT row-level security`), Monitoring esa har daqiqada
bazaning o'zidan so'raydi va KRITIK ogohlantirishni bir daqiqa ichida Telegram'ga yuboradi: «Qator himoyasi (RLS) yoqilgan,
lekin ishlamayapti: ...». U holat tuzalmaguncha ochiq turadi (savdo bo'lmagan soatda ham), tuzalgach o'zi yopiladi. Sabablari:
rol yo'q, rolga o'tib bo'lmaydi, rol himoyani chetlab o'tadi yoki rolda ilova rolidagi biror huquq yetishmaydi (bunda do'kon
so'rovlari «permission denied» bilan yiqiladi). Hammasiga davo bitta: `docker compose run --rm db-roles`. Xuddi shu
tekshiruv konteyner ishga tushganda ham o'tadi (`app:check-production`): noto'g'ri `DB_TENANT_ROLE` yoki yetishmagan huquq
birinchi savdoda emas, ishga tushishda ushlanadi.

Shu tekshiruv jadvallarning o'zini ham ko'radi: 20 ta jadvalning har birida himoya yoqilganmi va unda aynan bitta, kelishilgan
`tenant` siyosati turibdimi. Kimdir jadvalda himoyani o'chirsa, siyosatni o'zgartirsa yoki yoniga hammasiga ruxsat beradigan
boshqa siyosat qo'shsa, hech qanday xato chiqmaydi, lekin do'kon tranzaksiyasi o'sha jadvalda boshqa do'konlarni ko'ra
boshlaydi: Monitoring «... N ta jadval himoyasiz (jadval nomlari)» deb KRITIK ogohlantiradi, `app:check-production` esa
konteynerni ishga tushirmaydi. Tiklash (egasi roli bilan, har bir nomlangan jadval uchun):
```sql
DROP POLICY IF EXISTS tenant ON <jadval>;   -- va ortiqcha siyosatlarni ham: SELECT polname FROM pg_policy WHERE polrelid = '<jadval>'::regclass;
CREATE POLICY tenant ON <jadval> USING (store_id = nullif(current_setting('app.store_id', true), '')::bigint);
ALTER TABLE <jadval> ENABLE ROW LEVEL SECURITY;
```
Tekshiruvning o'zi ishlamasa (baza javob bermadi, so'rov vaqtida tugamadi), bu «hammasi joyida» degani emas:
`TENANT_RLS=1` bo'lsa Monitoring «holatini tekshirib bo'lmadi» DIQQAT ogohlantirishini beradi, ishga tushishda esa konteyner
ishga tushmaydi. Tekshirilmaydigan yagona narsa: yuqorida aytilgan tashqi kalit amallari va `store_id` siz bola jadvallar.

**O'qishlar rejimi (T5): bor, lekin O'CHIQ.** Yuqoridagi himoya «yozuvlar rejimi»: tranzaksiyadan tashqaridagi o'qishlar
(masalan, zal yoki buyurtmalar ro'yxati) `rizqim_app` roli bilan bajariladi va ilovaning o'z filtriga tayanadi.
`TENANT_RLS_READS=1` (faqat `TENANT_RLS=1` bilan birga ma'noga ega) bo'lsa, do'kon so'rovining siyosat ostidagi jadvalni
nomlagan har bir tranzaksiyadan tashqari `SELECT`'i ham o'zining qisqa tranzaksiyasida `rizqim_tenant` roli bilan
bajariladi: boshqa do'kon qatori o'qilmaydi (xato emas, bo'sh natija). Boshqa jadvallarning o'qishlari o'zgarmaydi.
Bu so'rov matni bo'yicha aniqlanadi (tahlilchi emas), ya'ni faqat tasniflagich taniydigan so'rovlar uchun: jadval nomi
`from`, `join`, `update`, `into`, `table` yoki verguldan keyin kelsa. Tanimaydiganlari (ular avvalgidek ilova filtri bilan
qoladi): oylik bo'lim nomi bilan to'g'ridan-to'g'ri so'rov (`audit_logs_2026_01`; bo'limning o'z siyosati yo'q, siyosat
ota jadvalda), `public` dan boshqa sxema, view yoki funksiya orqali o'qish. `app:check-production` rejim yoqilganini har
ishga tushishda aytadi, `TENANT_RLS=0` bilan qo'yilgan bo'lsa ogohlantiradi.
Narxi: har shunday o'qishga yana uchta xabar (BEGIN, rol va do'kon, COMMIT), tushlik yukida tranzaksiyalar soni 5-10
barobar. **Yuk o'lchovi (`docs/scale/M4_DESIGN.md`, 4.3 «As built»; natija `docs/scale/RESULTS_M4.md` ga yoziladi)
o'tmaguncha va egasi qaror qilmaguncha yoqilmaydi.** Yoqish: ildizdagi `.env` ga `TENANT_RLS_READS=1`, so'ng
`docker compose up -d`; o'chirish: `TENANT_RLS_READS=0` (yoki qatorni o'chiring) va yana `docker compose up -d`
(`restart` yetmaydi, quyidagi «O'chirish» bandidagi sabab bilan). `TENANT_RLS=0` ikkalasini ham o'chiradi.

Harakatlar jurnali (`audit_logs`): do'kon so'rovi o'z do'koni nomidan yozadi; do'konsiz (platforma darajasidagi) yozuv
o'tkaziladi; boshqa do'kon nomidan yozuv esa rad etiladi (yuqoridagi rad etish kabi ko'rinadi).

**O'chirish (qaytarish), deploy'siz.** Ildizdagi `.env` da `TENANT_RLS=0` (yoki qatorni o'chiring), so'ng:
```bash
docker compose up -d        # konteynerlar yangi sozlama bilan qayta yaratiladi; kassalar bir necha soniya oflayn navbatga yozadi
```
`docker compose restart` yetmaydi: sozlama konteyner muhitidan va ishga tushishda yoziladigan `config:cache` dan o'qiladi,
`restart` esa eski muhitni saqlaydi. Shundan keyin ilova rolga o'tmaydi va hammasi 3-bosqichdan oldingidek ishlaydi;
siyosatlar jadvallarda qoladi, lekin hech kimga ta'sir qilmaydi. Siyosatlarning o'zini olib tashlash kerak bo'lsa (odatda
kerak emas), egasi roli bilan har jadvalga: `ALTER TABLE <jadval> DISABLE ROW LEVEL SECURITY;` (siyosat saqlanadi,
`ENABLE` bilan qaytadi).

**Bilib qo'ying.**
- Yangi oylik bo'limlar (`db:partitions:ensure`) va arxivdan qaytarilgan oylar (`scripts/archive-restore.sh`) uchun hech
  narsa qilish shart emas: `fiscal_receipts` va `audit_logs` dagi siyosat ota jadvalda turadi va u orqali o'tgan har
  so'rovga ta'sir qiladi; ilova bo'limni nomi bilan chaqirmaydi.
- `pg_dump`, tiklash mashqi va jurnallar arxivi bootstrap superuser bilan ishlaydi: siyosat ularga tegmaydi. Zaxiradan
  boshqa serverga tiklanganda siyosatlar baza bilan birga keladi, rollar esa yo'q: `docker compose up -d` dagi `db-roles`
  ularni yaratadi.
- Qo'lda `psql` bilan `rizqim_app` yoki superuser sifatida ulansangiz hamma qatorni ko'rasiz. Do'kon ko'zi bilan ko'rish:
  `BEGIN; SET LOCAL ROLE rizqim_tenant; SET LOCAL app.store_id = '<do'kon id>'; SELECT ...; ROLLBACK;`.
- **Tashqi kalitlar «rad etish»da (T5, 21.12.2026).** Siyosat ostidagi jadvallar endi 26 ta (20 emas), ularning 133 ta tashqi kaliti
  `ON DELETE NO ACTION`: ota qator (foydalanuvchi, filial, do'kon, qurilma, buyurtma, smena...) o'chirilsa, unga bog'langan
  jurnal qatori yo'qolmaydi va o'zgarmaydi, baza o'chirishni rad etadi. To'rttasi `SET NULL` bo'lib qoldi
  (`orders.address_id`, `orders.delivery_zone_id`, `audit_logs.branch_id`, `banquet_payment_entries.banquet_payment_id`).
  - *Migratsiya* `2026_12_25_100000_restrict_foreign_keys_into_tenant_tables`: har jadvalning barcha qulflarini (bola
    jadval va u bog'langan ota jadvallar) bitta buyruqda, umumiy min(0,5 s, deadlock_timeout/2) muddat ichida oladi; ulgurmasa
    hammasini qo'yib yuboradi va bir daqiqagacha qayta urinadi (55P03 yoki 57014). Oxirida katalogni tekshiradi: nostandart nomli
    kalit hali o'chirsa/bo'shatsa yoki ustunda ikkita kalit bo'lsa, «Tashqi kalitlar tekshiruvi o'tmadi: ...» bilan to'xtaydi —
    ortiqcha cheklovni qo'lda olib tashlab, qayta ishga tushiring. Har bola jadvalda bir lahzaga (millisekund) ACCESS EXCLUSIVE oladi, so'ng kalitni kassalarni
    to'xtatmay tekshiradi. Bo'limlarga bo'lingan jurnallarda (`audit_logs`, `fiscal_receipts`) kalitni tekshiruv bilan qo'shadi:
    taxminan 0,1 s har million qatorga, shu vaqt jurnal va ota jadvallar (`users`, `stores`, `devices`, `branches`) to'liq qulflanadi:
    tinch soatda joylang. Jurnallarda jami 20 mln qatordan oshsa (hech tahlil qilinmagan bo'lim hajmidan, qatoriga 50 bayt deb baholanadi), migratsiya bu kalitlarni o'zgartirmay, xabar berib to'xtaydi.
    Shunda har bir bo'limga alohida, qulfsiz tekshiriladigan kalitni qo'ying (egasi roli bilan; `<ustun>` va ota jadval xabarda yozilgan):
    ```sql
    ALTER TABLE <bo'lim> ADD CONSTRAINT <bo'lim>_<ustun>_t5 FOREIGN KEY (<ustun>) REFERENCES <ota jadval>(id) NOT VALID;
    ALTER TABLE <bo'lim> VALIDATE CONSTRAINT <bo'lim>_<ustun>_t5;
    ```
    keyin migratsiyani qayta ishga tushiring (`docker compose up -d`): u tayyor kalitlarni ko'rib, tekshiruvsiz o'tadi.
  - *Logdagi kutilgan shovqin.* Xodim yoki filialni o'chirish rad etilsa (ilova uni xodimni do'kondan chiqarishga yoki «nofaol qiling»
    xabariga aylantiradi), PostgreSQL server logiga bitta `ERROR ... violates foreign key constraint` qatori yoziladi. Uning DETAIL
    qismida boshqa do'konlarning qator raqamlari ko'rinishi mumkin; API javobiga va Laravel logiga hech narsa chiqmaydi. Bu hodisa
    emas, ogohlantirish kerak emas.
  - *Xodim.* Biriktirilgan terminali (`devices`) jurnalda qatori bor xodim hech qachon o'chirilmaydi, doim do'kondan chiqariladi
    (`devices.user_id` hali `CASCADE`, jurnallardagi `device_id` esa rad etadi): bu xavfsiz, qurilma qatori saqlanadi.

## 25. Internetsiz sotuvlarni fayldan tiklash (M5 S4)

Kassa internetsiz ishlaganda sotuv va to'lovlar uning navbatida (jurnal faylida) turadi. Kassa buzilsa, Windows qayta
o'rnatilishi kerak bo'lsa yoki uzoq vaqt internetga chiqa olmasa, navbat **faylga** saqlanadi va serverga qo'lda
yuklanadi. Server faylni tekshiradi va amallarni o'sha kassa nomidan, oddiy sinxron bilan bir xil qo'llaydi: hech
narsa ikki marta yozilmaydi, to'lov hech qachon tashlanmaydi. Texnik tafsilotlar: `docs/API.md` «Navbat faylidan
tiklash», `docs/scale/M5_DESIGN.md` 5-bo'lim.

**Qachon kerak.** Kassada «yuborilmagan amallar» bor va: kassa internetga chiqa olmaydi (2 soatdan ko'p), kassani
uzish yoki almashtirish kerak, yoki kassa ilovasi qayta o'rnatiladi. Kassa ishlab tursa va internet qaytsa, hech narsa
qilish shart emas: navbat o'zi ketadi.

**1. Faylni kassadan oling** (kassa ishga tushishi kerak: faylni faqat kassaning o'zi imzolay oladi).
- Kassa → Sozlamalar → «Zaxira» → «Navbatni faylga saqlash». Ekranda fayl joyi ko'rinadi, nomi
  `rizqim-navbat-<kassa uuid>-<birinchi>-<oxirgi>.rzq` (Windows: `Hujjatlar\RIZQIM\<kassa uuid>\`).
- Faylni fleshkaga yoki telefonga ko'chiring. **Faylni ochib saqlamang** (Bloknot va boshqa muharrirlar qator
  oxirini o'zgartiradi): bitta bayt o'zgarsa ham server faylni `file_mac_invalid` bilan rad etadi.
- Kassani **uzishdan oldin** faylni oling. Uzilgandan keyin sanalgan amallar ham yoziladi (sotuv va to'lov hech qachon
  tashlanmaydi), lekin har biri «Tekshiriladigan yozuvlar»da `device_revoked` bo'lib turadi va menejer tekshirishi kerak;
  shu paytdagi chegirma va taom o'chirish qabul qilinmaydi (schyot to'liq narxda).
- Amal ko'p bo'lsa kassa bir nechta fayl yozadi (har birida 10 000 tagacha amal): hammasini `seq` tartibida yuklang
  (fayl nomidagi birinchi raqam bo'yicha). Tartib buzilsa ham hech narsa yo'qolmaydi, lekin natijada «Fayl N-amaldan
  boshlanadi, serverda esa oldingilari yo'q» ogohlantirishi chiqadi (`earlier_numbers_missing`): qolgan faylni ham
  yuklang.

**2. Faylni yuklang** (imkon qadar **3 kun ichida**: kechroq yuklangan faylda kassir tekshiruvi o'tmaydi — sotuvlar
`staff_not_signed_in` bilan rad etiladi, to'lovlar `staff_unverified` bo'lib yoziladi).
- Egasi yoki filial menejeri: hamkor paneli → Qurilmalar → «Kassadagi yozuvlar faylini yuklash» (`devices.manage` huquqi; kassa
  PIN sessiyasidan emas). Menejer faqat o'z filiali kassasining faylini yuklay oladi.
- Ega yuklay olmasa — RIZQIM qo'llab-quvvatlash: boshqaruv markazi → POS → Qurilmalar → «Navbat faylini import
  qilish» (`stores.manage`, qayta tasdiq va sabab yoziladi). Har qanday do'kon kassasi uchun ishlaydi.
- Ekranlar tayyor bo'lmaguncha (M5 S4-c) yo'lning o'zi: `POST /api/v1/owner/pos/sync/import` (egasining panel tokeni,
  `multipart/form-data`, maydon `file`) yoki `POST /api/v1/admin/pos/sync-import` (qo'shimcha `reason`).
- Fayl 8 MB gacha (nginx 16 MB gacha o'tkazadi).

**3. Natijani o'qing.**
- «Fayl o'qildi: N ta amal yozildi, M tasi avval kelgan.» — tayyor. Faylni ikkinchi marta yuklash zararsiz: hammasi
  «avval kelgan» bo'lib qaytadi.
- «... ta amal qoldi: shu faylni yana bir marta yuklang.» (`complete: false`) — bitta so'rov ~20 soniya ishlaydi yoki
  kassaning o'zi aynan shu paytda yuborayotgan edi. **Shu faylni** yana yuklang, toki qoldiq 0 bo'lguncha.
- Rad etilgan va farq bilan qabul qilingan amallar (masalan imzosi buzuq, kassa uzilganidan keyin yozilgan —
  `device_revoked`, 12 oydan eski — `operation_too_old`) odatdagi «Tekshiriladigan yozuvlar»da turadi: menejer ularni har
  doimgidek hal qiladi. «O'tkazib yuborilgan qatorlar» (`skipped`) — o'qib bo'lmaydigan qatorlar, kassaning avvalgi
  ulanishi bo'lmagan qurilmaga (ishlab turgan kassa, boshqa filial) yozilgan qatorlar (`device_unknown`) yoki avvalgi
  ulanish kaliti bilan imzolanmagan qatorlar (`signature_invalid`); ular uchun hech narsa yozilmagan.
- Importdan keyin kassaning navbat hisoboti kamayadi: kassa smenasini yopish mumkin.

**Butun fayl rad etilsa** (hech narsa yozilmaydi):

| Sabab | Nima qilish kerak |
|---|---|
| `device_not_found` (404) | Fayl boshqa do'kon (yoki boshqa filial) kassasiniki. To'g'ri do'kon egasi yuklasin yoki boshqaruv markazidan |
| `not_export_file` | Bu `.rzq` navbat fayli emas yoki u kesilgan (to'liq ko'chirilmagan). Faylni kassadan qaytadan oling |
| `version_unsupported` | Fayl yangiroq kassa ilovasida yozilgan. Serverni yangilang yoki dasturchiga yozing |
| `file_too_large` | 8 MB yoki 10 000 amaldan ko'p. Kassa kichikroq fayllarga bo'lib yozadi: ularni yuklang |
| `not_a_till` | Fayldagi qurilma kassa emas (KDS, ekran). Dasturchiga yozing |
| `key_unavailable` | Serverda kassaning kaliti yo'q: kassa uzilganiga 30 kundan oshgan (kalit avtomatik o'chiriladi) yoki kalit ikki marta almashtirilgan. Faylni tekshirib bo'lmaydi; dasturchiga yozing (amallarni qo'lda kiritish kerak bo'ladi) |
| `file_mac_invalid` | Fayl o'zgartirilgan, to'liq emas yoki boshqa kassa kaliti bilan. Asl faylni kassadan qaytadan oling; muharrirda ochmang |

**Bilib qo'ying.**
- Uzilgan kassaning kaliti uzilgandan keyin **30 kun** saqlanadi (`pos:erase-sync-keys`, har kuni). Shu muddat ichida
  uning fayli qabul qilinadi; keyin — `key_unavailable`.
- Favqulodda o'chirgich `POS_SYNC_SIGNING=false` kassalarda «Navbatni faylga saqlash»ni yashiradi (`offline.export:
  false`), lekin allaqachon yozilgan fayllarni yuklash ishlaydi.
- Har yuklash auditda: do'kon jurnalida `pos.sync_imported` (kim, qaysi kassa, sonlar, birinchi va oxirgi `seq`;
  so'rov xato bilan uzilsa ham — shu paytgacha qilingani bilan), boshqaruv markazidan bo'lsa qo'shimcha
  `admin.pos.sync_imported` (sabab bilan). Rad etilgan urinish (`device_not_found`, `not_a_till`, `key_unavailable`,
  `file_mac_invalid`) — urinish qilgan do'kon jurnalida `pos.sync_import_refused` (sabab va fayldagi kassa uuid).
  Bir xil sabab bilan ko'p rad etish — kimdir begona yoki o'zgartirilgan fayllarni sinayapti: tekshiring. Kalit va
  amallar mazmuni auditda yo'q.
- Import kassaning «oxirgi xabari» hisoblanmaydi: jim kassa monitoringi (`sync_reported_at`) importdan keyin ham
  kassani jim deb ko'radi — bu to'g'ri, kassaning o'zi hali xabar bermagan.
- Faylni faqat **qaytib sinxronlamaydigan** kassa uchun yuklang (uzilgan, almashtirilgan, qayta o'rnatiladigan). Ishlab
  turgan kassa keyin o'zi sinxronlasa, ikki marta hech narsa yozilmaydi (`op_id`), lekin import raqamlarni qayta
  bergan bo'lsa (`renumbered_from`) kassa o'z navbatini qayta raqamlaydi va egaga bir marta yolg'on «kassa navbatidan
  amal yo'qolgan» (`chain_gap`) xabari kelishi mumkin. Amallar yo'qolmagan: menejer «Tekshiriladigan yozuvlar»ni ko'radi.
- Kassa navbatining **ko'zgu nusxasi** (mirror) kassa kompyuterida ochiq papkada turadi: Windows — `Hujjatlar\RIZQIM\<kassa
  uuid>\`, Android — ilovaning tashqi fayllar papkasi (`Android/data/.../files/RIZQIM/<uuid>`). Unda buyurtmalar, summalar
  va xodim raqamlari bor (kalit yo'q, qatorlar imzolangan: o'zgartirilsa server sezadi). Kim o'qiy olishini biling:
  Android 9 va undan eski qurilmalarda bu papkani boshqa ilovalar ham o'qiy oladi; Windows'da «Hujjatlar» OneDrive
  bilan sinxronlansa nusxa bulutga ham ketadi. Kassa kompyuterida OneDrive «Hujjatlar» zaxirasini o'chiring yoki bu
  papkani istisno qiling, kassa kompyuteriga begonalarni qo'ymang, eski Android kassalarga boshqa ilova o'rnatmang.
- Kassa umuman ishga tushmasa (disk buzilgan), fayl yozib bo'lmaydi: imzo kaliti shu kassaning himoyalangan
  xotirasida. Bu holat hozircha dasturchi orqali (M5 S4 ochiq masalasi).

## 26. POS ilovalarini chiqarish (M5 S5)

Kassa, Ofitsiant, Oshxona ekrani va Mijoz ekrani ilovalarining yangi versiyasi do'konsiz, pos.rizqim.uz orqali tarqatiladi.
Kassalar yangilanish xabarini serverdan oladi (reyestrdagi qator bo'yicha), shuning uchun fayl **va** reyestr qatori ikkalasi
bo'lishi kerak. Hech qanday xabar savdoni to'xtatmaydi.

**Bir martalik tayyorgarlik** (kassalar o'rnatilishidan oldin, keyinga qoldirib bo'lmaydi):

1. Android imzo kalitini yarating va xavfsiz joyda saqlang (parol menejeri, ikki nusxa): `keytool -genkeypair -v -keystore release.keystore -alias rizqim -keyalg RSA -keysize 4096 -validity 10000`. **Kalit yo'qolsa yoki o'zgarsa, o'rnatilgan kassalarni joyida yangilab bo'lmaydi** (ularni o'chirib qayta o'rnatish kerak, ma'lumot yo'qoladi). Debug kalit bilan chiqarilgan fayl ham yangilanmaydi.
2. GitHub repository secrets: `ANDROID_KEYSTORE_BASE64` (`base64 -w0 release.keystore`), `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`. Ular bo'lmasa Android qadami «imzo kaliti hali yo'q» deb to'xtaydi va hech narsa chiqarilmaydi.
3. Serverda `.env` ga `POS_SITE_PORT` (standart 8090) va kerak bo'lsa `POS_FILES_DIR` (standart `./pos-files`) yozing, `docker compose up -d --build pos-site`. Tashqi TLS proksi `pos.rizqim.uz` ni shu portga yo'naltiradi (boshqa saytlar kabi). Sahifa `https://pos.rizqim.uz/` da ochilishini tekshiring.

**Har yangi versiya:**

1. **Versiyani ko'taring.** Chiqariladigan ilovaning `pos/apps/<ilova>/pubspec.yaml` dagi `version:` (masalan `1.4.0+7`; build raqami har safar oshadi) va shu ilovaning `lib/src/app_config.dart` dagi `version`/`build` bir xil bo'lsin (`scripts/check-app-versions.sh` tekshiradi). O'zgarishni main ga qo'shing.
2. **Tag qo'ying.** `git tag pos-v1.4.0 && git push origin pos-v1.4.0`. Har ilovaning versiyasi o'z pubspec'idan olinadi; tag faqat ishni boshlaydi va GitHub release nomi bo'ladi.
3. **Ishning tugashini kuting** (Actions > «Release POS apps»; taxminan 30–60 daqiqa). Android uchun to'rt ilova, Windows uchun to'rt ilova va oxirida «GitHub release» qadami. Qizil bo'lsa: «imzo kaliti hali yo'q» — yuqoridagi 2-qadam; boshqa xato bo'lsa jurnalni o'qing, tuzatib yangi tag qo'ying (eski tagni o'chirmang va ustidan yozmang).
4. **Fayllarni oling va tekshiring.** GitHub release'dan hamma faylni yuklab oling. Har fayl yonida `.sha256` bor: `sha256sum -c fayl.sha256`.
5. **pos.rizqim.uz ga ko'chiring.** Serverda `POS_FILES_DIR` ichiga `<ilova>/<platforma>/` papkalar bo'yicha: `cashier/android/`, `cashier/windows/`, `waiter/...`, `kds/...`, `customer_display/...` (ilova nomlari shu to'rtta, platforma `android` yoki `windows`). Papkada `rizqim-<ilova>-<versiya>+<build>-arm64-v8a.apk` (va `-armeabi-v7a.apk`) yoki `...-windows-x64.zip` bo'ladi. Eski fayllarni o'chirmang: kerak bo'lsa orqaga qaytarish mumkin. Fayl ochilishini tekshiring: `https://pos.rizqim.uz/files/cashier/android/<fayl>`.
6. **Reyestrga qator qo'shing.** Boshqaruv markazi > POS va obunalar > **Versiyalar** > «Versiya qo'shish»: ilova, platforma, versiya, build, fayl manzili (`https://pos.rizqim.uz/files/...`), SHA-256 (`.sha256` fayldan), hajmi baytda (`stat -c %s fayl`), izoh (nima o'zgardi, qisqa). Sabab yozing va 2FA kodini tasdiqlang. Har ilova va platforma uchun alohida qator. Android uchun reyestrga asosiy `arm64-v8a` faylni yozing; 32-bitli eski kassalar (`armeabi-v7a`) uchun fayl o'sha papkada turadi, havolasini qo'lda bering. Qator qo'shilishi bilan sahifada ko'rinadi va kassalarda «yangi versiya bor» xabari chiqadi (kuniga bir marta yopiladigan xabar).
7. **Tekshiring.** https://pos.rizqim.uz da yangi versiya ko'rinadi; Boshqaruv markazi > Qurilmalar da «Eskirgan» soni o'zgarganini ko'ring.

**Minimum qachon qo'yiladi.** Oddiy yangilanishda qo'ymang: kassalar faqat xabar oladi. «Minimal versiya» (qatorni tahrirlab yoki yaratishda yoqing) faqat eski versiya haqiqiy muammo bo'lganda: xavfsizlik yoki pul xatosi, server bilan mos kelmaslik. Minimum qo'yilsa:

- undan eski versiyadagi kassalarda qizil, yopilmaydigan xabar chiqadi (savdo davom etadi, «Davom etish» doim ishlaydi) va yangi kassani ulash 426 `app_outdated` bilan to'xtaydi;
- «Qachondan» maydoni bo'sh bo'lsa 14 kun beriladi; shundan keyin ega Telegram'da xabar oladi (qaysi kassalar eskirgan). Shoshilinch bo'lsa sanani qisqartiring, lekin kassa egalariga avval xabar bering;
- kassa hech qachon to'xtatilmaydi, ya'ni minimum «majburlash» emas, faqat qat'iy eslatma.

**Versiyani qaytarib olish.** Muammoli versiyani reyestrda «Olib tashlash» (sabab bilan): u sahifadan va xabardan chiqadi, avvalgi versiya yana «eng yangi» bo'ladi; o'rnatilgan kassalar ishlashda davom etadi. «O'chirish» faqat xato qo'shilgan qator uchun. Olib tashlangan minimum o'z kuchini yo'qotadi.

**Cheklovlar.** Windows hozircha o'rnatuvchisiz zip: papkani yoyib .exe faylini ishga tushiring (`cashier.exe`, `waiter.exe`, `kds.exe`, `customer_display.exe`), `%APPDATA%` va `Documents\RIZQIM` (kassaning ulanishi va navbati) ga tegmang. Zip eski papka ustiga yoyiladi. O'rnatuvchi (Inno Setup) keyingi qadam.

## 27. rizqim.uz landing (P)

Landing va "Hamkor bo'lish" sahifasi: statik sayt `infra/landing/` (nginx, build qadamisiz), compose xizmati `landing`. Sahifalar: `/`, `/hamkor`, `/maxfiylik`, `/shartlar`, 404.

1. Serverda `.env` ga `LANDING_PORT` (standart 8091), `docker compose up -d --build landing`. Tashqi TLS proksi `rizqim.uz` (va `www`) ni shu portga yo'naltiradi. Tekshiring: `https://rizqim.uz/`, `https://rizqim.uz/hamkor`.
2. Forma `POST /api/v1/store-applications` va `GET /api/v1/locations` ni bir xil origin orqali yuboradi: `landing` ichidagi nginx faqat shu ikki yo'lni va (sahifa ko'rishlari yoqilganda) `POST /api/v1/landing/visits` ni `backend` ga uzatadi (boshqa `/api/` yopiq). IP bo'yicha limit (429) ishlashi uchun tashqi proksi `X-Forwarded-For` ni uzatsin.
3. **Egasi beradigan qiymatlar** (telefon, Telegram, manzil, bot havolasi, ijtimoiy tarmoqlar, FAQ javoblari, tariflar) hammasi bitta faylda: `infra/landing/site/site.config.js`. Matnlar: `site/i18n/uz.js` va `ru.js`. Narxlar `prices` da va `backend/config/billing.php` bilan bir xil bo'lishi shart (`check.mjs` solishtiradi; o'zgargach `--sync`); `prices: null` bo'lsa narx bloki va narx savollari yashirin. FAQ javoblari matn fayllarida (`faq.a.*`), `faq.<kalit>` ga qiymat berilsa o'shaning o'rniga chiqadi. Ilovalar ekranlari `site/img/screens` da ([README](../infra/landing/site/img/photos/README.md)). Fayl o'zgargach `docker compose up -d --build landing`. Maxfiylik siyosati va foydalanish shartlari yakuniy matn (versiya 1.0, 23.11.2026; huquqiy asoslar: [legal/README.md](legal/README.md)); kompaniya rekvizitlari `site.config.js` dagi `legal.*` dan olinadi, bo'sh bo'lsa "[egasi kiritadi]" ko'rinadi.
4. Tekshiruv: `node infra/landing/tests/check.mjs` (bog'liqliksiz; `--sync` o'zbekcha matnni `uz.js` dan HTML ga yozadi), brauzer testi `node infra/landing/tests/smoke.mjs` (partner/web dagi Playwright'dan foydalanadi), mahalliy ko'rish `node infra/landing/tests/serve.mjs`.
5. Logo: `site/img/logo.svg`, `logo-light.svg`, `logo-mark.svg`, `favicon.svg` vaqtincha (konsept asosida); dizayner SVG'si bilan shu fayllar almashtiriladi.
6. **HSTS va TLS.** `landing` ichidagi nginx oddiy HTTP (root bo'lmagan `nginx-unprivileged`, port 8080) beradi; `Strict-Transport-Security` sarlavhasini tashqi TLS proksi qo'shadi (`rizqim.uz` va `www`), landing konfigida HSTS yo'q. Maxfiylik va shartlar sahifalari indekslanadi va `sitemap.xml` da bor. Aloqa maydonlari (`phone`, `telegramHandle`, `social.*`, `address`) bo'sh yuboriladi: egasi to'ldirmaguncha sahifada ko'rinmaydi.

## 28. SMS: sms.onlinegroup.uz (P)

Kirish kodlari (hamkor paneli, xodim va kassa telefon orqali kirishi, Mini App'da raqamni tasdiqlash) va boshqa SMS'lar `sms_driver` bo'yicha ketadi: `log` (standart — hech narsa yuborilmaydi, kod faqat server jurnalida), `eskiz` yoki `onlinegroup` (egasining gateway'i). Hujjat: https://sms.onlinegroup.uz/docs.

**Yoqish (egasi):**

1. sms.onlinegroup.uz kabinetida chap menyu → **Ilovalar** → yangi ilova (masalan `RIZQIM`), ruxsati **`sms:send`** (`otp:send` kerak emas). Kalit (`sk_...`) faqat bir marta ko'rsatiladi — darhol nusxalang. Webhook manzilini hozircha bermang.
2. Boshqaruv markazi → Tizim → Tizim sozlamalari → Sozlamalar → SMS: **«Onlinegroup API kaliti»** → «Almashtirish», kalitni qo'ying, sabab yozing, 2FA. Javobda va jurnalda faqat oxirgi 4 belgi.
3. Shu yerda **«SMS yuborish usuli»** → «Onlinegroup (haqiqiy SMS)», sabab bilan saqlang. Kalit kiritilmagan bo'lsa 422 `onlinegroup_not_configured`. Ishlab turganda kalitni o'chirib bo'lmaydi (422 `in_use`) — avval «Log» ga qaytaring.
4. Sinov: hamkor panelida telefon bilan kirish → o'z raqamingizga «RIZQIM tasdiqlash kodi: NNNNNN» kelishi kerak. Kabinetdagi «Xabarlar» sahifasida xabar holati (`queued` → `sent` → `delivered`) ko'rinadi. Kelmasa: `error_code` (`BLOCKED_NOT_ALLOWED` — gateway serverida raqam ruxsat ro'yxatida yo'q; `TTL_EXPIRED` — 5 daqiqada bo'sh SIM topilmadi), server jurnalida `Onlinegroup SMS` qatorlari (raqam yashirilgan, kod va kalit yozilmaydi).

**Qanday ishlaydi.** Kodni o'zimiz yaratamiz va tekshiramiz (`PhoneOtpService`: hash, 5 daqiqa, urinish va kunlik limitlar, `otp-send`/`otp-verify` throttle, audit — avvalgidek); gateway'ga faqat `POST /v1/sms` (`X-API-Key`, `kind: transactional`, kod uchun `ttl_seconds: 300`, raqam `+998XXXXXXXXX`). Har yuborishda bitta `Idempotency-Key`: javob kelmasa yoki 5xx bo'lsa shu kalit bilan yana 2 marta uriniladi, gateway ikkinchi SMS yaratmaydi. 401/403/422/429 qayta urinilmaydi. Redirect kuzatilmaydi, timeout 10 s (ulanish 5 s). Kalitni `.env` da `ONLINEGROUP_API_KEY` bilan ham berish mumkin (boshqaruv markazidagisi ustun); manzil `ONLINEGROUP_SMS_BASE_URL` (standart `https://sms.onlinegroup.uz`).

**Maxfiy kalitlar shifrlangan (review 17).** `onlinegroup_api_key` va `eskiz_password` `settings` jadvalida `APP_KEY` bilan shifrlangan holda saqlanadi (`Crypt::encryptString`); keshda (Redis) ham faqat shifrlangan matn turadi, `.env` dagi qiymat keshlanmaydi. Mavjud ochiq qiymatlarni `2026_12_06_100000_encrypt_secret_settings` migratsiyasi shifrlaydi (qayta ishga tushirish xavfsiz: shifrlangani qayta shifrlanmaydi; `migrate:rollback` ochiq matnga qaytaradi). **`APP_KEY` almashtirilsa** eski kalitni `APP_PREVIOUS_KEYS` ga qo'ying, aks holda kalitlar o'qilmaydi («sozlanmagan» deb hisoblanadi va `sms_failures` ogohlantirishi chiqadi) — kalitni boshqaruv markazida qayta kiriting.

**Ogohlantirish `sms_failures` (review 17).** Har yuborilmagan SMS keshda sanaladi (sabab bo'yicha, daqiqalik), Monitoring → Qoidalar → «SMS yuborilmayapti» (standart: 15 daqiqa oynasi, chegara 3) navbatchi guruhiga (yoki superadmin chatiga) yozadi:
- `config` (kritik, 1 tadan): API kalit yo'q, gateway kalitni rad etdi (401/403 — kalit bekor qilingan yoki `sms:send` ruxsati yo'q), manzil https emas, noma'lum `sms_driver`. Bu holatlar Sentry'ga ham yuboriladi (`SmsGatewayException`, kalitsiz). Barcha kirish kodlari to'xtaydi — darhol kalitni tekshiring;
- `disabled` (kritik): `local`/`testing` dan boshqa muhitda (production, staging ham) `sms_driver = log` — hech kimga SMS ketmaydi (staging'da ataylab `log` bo'lsa, u yerda bu qoidani o'chirib qo'ying). Jurnalga faqat yashirilgan raqam yoziladi (kod va matn yo'q); to'liq satr faqat `local`/`testing` da;
- `budget` (kritik, chegaradan): o'zimiz qo'ygan kod chegarasi tugadi, kod so'ragan odamga SMS ketmayapti (pastda, «Kod yuborish chegaralari»);
- `delivery` (diqqat, chegaradan): gateway limiti (429), 422, javob yo'q / 5xx (3 urinishdan keyin), gateway xabari bo'lmagan javob (muvaffaqiyat faqat 200/201 + `id` + ma'lum holat).
Oyna davomida xato bo'lmasa ogohlantirish o'zi yopiladi.

**Kod yuborish chegaralari.** Uch qavat: raqam, manzil, butun platforma.

| Chegara | Standart | Sozlama (`backend/.env`) | Tugasa |
|---|---|---|---|
| Bitta raqam, kim va qayerdan so'rasa ham | daqiqasiga 1 SMS (va mijoz ilovasida 1 bot kodi), birga soatiga 5 | kodda (`OtpSendLimits`) | 429 |
| Bitta hisobga bot orqali kod (mijoz ilovasi) | soatiga 5, kuniga 10 | kodda (`config/customer_app.php`, `bot_code`) | kod SMS bilan ketadi |
| Bot orqali kodlar, butun platforma | daqiqasiga 60, kuniga 1000 | kodda (`bot_code.platform_per_minute`, `.platform_per_day`) | kod SMS bilan ketadi; jurnalda `customer_app.bot_code: ... used up`, kunlikning 80% ida ham |
| Kirgan odam | daqiqasiga 1, soatiga 5 | kodda | 429 |
| Kirmagan odam, bitta manzildan (IPv6: /64 tarmog'i) | daqiqasiga 10, soatiga 60, kuniga 200 so'rov | `SMS_OTP_ADDRESS_PER_MINUTE`, `_PER_HOUR`, `_PER_DAY` | 429; kunlik chegarada jurnalga bitta `otp-send: an address used up...` |
| Hisobi yo'q raqamlar (faqat mijoz ilovasi), bitta manzildan | kuniga 40 | `CUSTOMER_APP_UNKNOWN_SMS_PER_ADDRESS_PER_DAY` | javob o'sha 200, SMS ketmaydi |
| Hisobi yo'q bitta raqam | kuniga 5 SMS | `CUSTOMER_APP_UNKNOWN_SMS_PER_PHONE_PER_DAY` | 200, SMS ketmaydi |
| Hisobi yo'q raqamlar, butun platforma | daqiqasiga 10, kuniga 300 SMS | `CUSTOMER_APP_UNKNOWN_SMS_PER_MINUTE`, `_PER_DAY` | 200, SMS ketmaydi; `budget` ogohlantirishi, kunlikning 80% ida jurnal |
| Hamma kodlar, butun platforma | daqiqasiga 40, kuniga 1000 SMS | `SMS_OTP_GLOBAL_PER_MINUTE`, `SMS_OTP_GLOBAL_PER_DAY` | 429 hammaga; `budget` ogohlantirishi |

Manzil chegarasi ataylab keng: bitta operator manzili ortida minglab telefon, do'kon Wi-Fi'ida hamma kuryer va menejer bor. 429 matni va
`Retry-After` qachon qayta urinishni aytadi. Platforma byudjetidan faqat shlyuzga haqiqatan berilgan SMS sanaladi: noto'g'ri so'rov yoki SMS
ketmaydigan raqam uni sarflamaydi. Shlyuzning o'z 429 i `delivery` da ko'rinadi.

**Eng yomon kun (standart sozlamada).** Bitta manzil: hisobi bor raqamlarga ko'pi bilan 200 SMS (buning uchun kamida 2 ta haqiqiy raqamni
bilishi kerak, har biriga soatiga 5 ta), begona raqamlarga ko'pi bilan 40 ta. Ming manzil ham: hammasi 1000 SMS, shundan begonalarga 300
ta. Pulda: shu son × bitta SMS narxi (kod bitta segment). Pul shundan oshmaydi, lekin byudjet tugasa haqiqiy odamlar ham kira olmaydi:
begonalar byudjetini tugatishga 8 ta, umumiysini tugatishga 5 ta manzil yetadi (umumiysiga hisobi bor raqamlar ro'yxati ham kerak). `budget`
ogohlantirishi shuning uchun kritik.

**Nimaga qarash.** `budget` ogohlantirishi va jurnaldagi `otp-send` / `customer_app.unknown_sms` qatorlari. Bugungi sarf va eng ko'p so'ragan
manzillar:

```bash
docker compose exec -u www-data scheduler php artisan tinker --execute='foreach (["otp-global:day", "otp-global:minute", "otp-unknown:day"] as $k) { echo $k, " ", Illuminate\Support\Facades\RateLimiter::attempts($k), PHP_EOL; }'
docker compose logs edge --since 24h --no-log-prefix | grep send-code | grep -o '"client_ip":"[^"]*"' | sort | uniq -c | sort -rn | head
```

Bitta-ikkita manzil qolganidan o'n baravar ko'p so'rasa yoki `otp-unknown:day` oshgani bilan yangi mijozlar oshmasa, bu hujum. Ko'p manzil
ozgina-ozgina so'rasa va yangi hisoblar ochilayotgan bo'lsa, odam ko'paygan: chegarani oshiring.

**Tez qisish** (`backend/.env`, keyin `docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler`):
1. Begona raqamlarga SMS: `CUSTOMER_APP_UNKNOWN_SMS_PER_ADDRESS_PER_DAY=5`; to'liq to'xtatish: `CUSTOMER_APP_UNKNOWN_SMS_PER_DAY=0` (hisobi borlar
   kiraveradi, yangi mijoz ilovadan ro'yxatdan o'ta olmaydi, Telegram ochiq).
2. Manzillar: `SMS_OTP_ADDRESS_PER_HOUR=5`, `SMS_OTP_ADDRESS_PER_DAY=20`. Bitta operator yoki Wi-Fi ortidagilar yana bir-birini kutadi, shuning
   uchun hujum tugagach qaytaring.
3. Byudjet tugab, haqiqiy odamlar kira olmayotgan bo'lsa: avval 1 va 2, keyin `SMS_OTP_GLOBAL_PER_DAY` ni oshiring.

`PHONE_LOGIN_SMS_TO_UNKNOWN_PHONES` ni yoqmang: u yoqilsa begona raqamlar byudjetlari ishlamaydi va bitta manzil kuniga 200 ta begona raqamga
SMS jo'nata oladi. Mijoz ilovasiga u kerak emas.

**Navbat muddati.** Kod `ttl_seconds: 300` bilan ketadi (kod 5 daqiqa yashaydi); boshqa SMS (bron tasdig'i, Telegram havolasi) `ONLINEGROUP_SMS_MESSAGE_TTL` (standart 3600 s) gacha navbatda kutadi.

**Xavfsizlik.** `+` bilan yozilgan raqam faqat `+998...` bo'lsa qabul qilinadi (chet el raqami o'zbek raqamiga aylantirilmaydi). `ONLINEGROUP_SMS_BASE_URL` https bo'lishi shart (oddiy http faqat `local`/`testing` da `localhost`/`127.0.0.1` ga). Sentry filtri «kodi: 123456» kabi o'zbekcha shakllarni va `sk_...` kalitlarni, audit filtri `sk_...` kalitlarni yashiradi.

**Ma'lum cheklov.** Bitta yuborish ichidagi qayta urinishlar bir `Idempotency-Key` bilan ketadi; lekin chaqiruvchining o'zi qayta yuborsa (bron ishi qayta urinsa, foydalanuvchi kodni qayta so'rasa) bu yangi xabar, yangi kalit — gateway olib, javobi yo'qolgan xabar bo'lsa SMS ikki marta kelishi mumkin.

**Narx.** Matnda faqat oddiy `'` (U+0027) va lotin harflari: tipografik apostrof (`ʻ`, `’`) yoki kirill matnni UCS-2 ga o'tkazadi va segmentni 160 dan 70 belgiga tushiradi. Kod matni 30 belgi — bitta segment.

**Hali yo'q.** Yetkazilganlik webhook'i (`X-Signature` HMAC-SHA256) — keyingi qadam; hozir holat faqat kabinetda.

## 29. Payme kaliti dayjesti va to'lovning merchant hisobi (2026_12_09 migratsiyalari)

To'rt migratsiya (security review F5/F6, uchinchi review M1/L1/L3 va to'rtinchi review):

| Migratsiya | Nima qiladi | Qulf va vaqt |
|---|---|---|
| `2026_12_09_100000_add_payme_key_digest_to_stores_table` | `stores.payme_key_digest` — do'konning o'z Payme kassa kalitining HMAC'i (kalitning o'zi emas), indeks orqali Payme so'rovi qaysi do'konniki ekanini topish uchun | ustun: faqat metama'lumot, ACCESS EXCLUSIVE ≤ 0,5 s kutadi; indeks `CONCURRENTLY` (yozish to'xtamaydi); to'ldirish: **har bir** do'kon qatori qayta hisoblanadi (idempotent), to'g'ri bo'lganlari yozilmaydi, qolgani bitta qatorli `UPDATE` (faqat shu do'kon qatoriga qator qulfi, jadval qulfi yo'q), band qatorni ≤ 5 s kutadi. Vaqt: do'konlar soniga chiziqli (har do'konga shifrni ochish + bitta yozuv, millisekundlar); pilotda soniyalar |
| `2026_12_09_100100_scope_payment_transaction_ids_by_merchant_account` | `payments.merchant_scope` (`platform` yoki `store:<id>`), triggerlar, eski to'lovlarni to'ldirish, `(provider, provider_transaction_id, merchant_scope)` unikal indeksi, eski `(provider, provider_transaction_id)` cheklovi olib tashlanadi | ustun va triggerlar: qisqa qulf (≤ min(0,5 s, deadlock_timeout/2)); to'ldirish 20 000 talik bo'laklarda, band qatorlar o'tkazib yuborilib keyin bittadan (≤ 5 s); `VALIDATE` yozishni to'xtatmaydi; indeks `CONCURRENTLY`; eski cheklovni olib tashlash qisqa ACCESS EXCLUSIVE. Vaqt `payments` hajmiga chiziqli, `payments.store_id` migratsiyasiga (DEPLOY.md, 7-bo'lim: ~30 s / 1 mln) yaqin deb kutiladi, alohida o'lchanmagan |
| `2026_12_09_100200_inline_payments_parent_store_lookup` | `payments_store_id()` trigger funksiyasi buyurtma do'konini o'zi o'qiydi (SECURITY DEFINER); chaqirib bo'ladigan `payments_parent_store()` o'chiriladi (L1: har qanday rol istalgan buyurtmaning do'konini o'qiy olardi) | jadval qulfi yo'q |
| `2026_12_09_100300_add_payme_statement_index_to_payments` | to'rtinchi review: qisman indeks `payments_payme_statement_index` (`merchant_scope`, Payme `time`) `WHERE provider = 'payme' AND provider_transaction_id IS NOT NULL` — `GetStatement` endi barcha Payme to'lovlarini o'qimaydi (unikal indeks tartibi o'zgargach uning indeks yo'li qolmagan edi) | `CONCURRENTLY` (yozish to'xtamaydi); vaqt Payme to'lovlari soniga chiziqli |

Hammasi migratsiya paytida ishlaydi (backend so'rovlarga javob bermaydi, kassalar oflayn navbatga yozadi), keshga/Redis'ga tegmaydi, qayta ishga tushirish xavfsiz (to'xtagan joyidan davom etadi).

**Dayjest — faqat indeks yordamchisi.** Payme so'rovi hech qachon dayjest bilan tasdiqlanmaydi: topilgan har do'konning kaliti ochilib, doimiy vaqtda solishtiriladi. Dayjest eskirgan bo'lsa ham to'lov yo'qolmaydi: `CheckPerformTransaction`/`CreateTransaction` buyurtma kaliti bilan tasdiqlanadi va o'sha do'kon so'rovga qo'shiladi; tranzaksiya id'si bo'yicha usullar (`Perform`/`Cancel`/`Check`/`SetFiscalData`) shu id'ni saqlagan do'konlarni (ko'pi bilan 8 ta, indeks orqali) kalit bilan tekshiradi; shunday topilgan do'konning dayjesti o'sha zahoti tuzatiladi (logda «stores.payme_key_digest was stale and has been repaired»). Faqat `GetStatement` (na hisob, na id) eskirgan dayjestli do'kon uchun tuzatilguncha `-32504` oladi — Payme uni keyin qayta so'raydi, pul harakati yo'q. Sozlamasi ochilmaydigan do'kon (APP_KEY almashib, eskisi `APP_PREVIOUS_KEYS` da yo'q) dayjesti NULL qoladi (`none` emas): har so'rovda tekshiriladi va keyingi ishga tushishda qayta urinadi.

**`php artisan payments:payme-digests`.** Hamma do'kon dayjestini kalitdan qayta hisoblaydi (idempotent; to'g'rilariga yozmaydi). Backend entrypoint uni har deploy'da `migrate` dan keyin o'zi ishga tushiradi; qo'lda: `docker compose exec -u www-data backend php artisan payments:payme-digests`. Chiqish kodi 1 va «yozilmadi: N» — N ta do'konning sozlamasini o'qib bo'lmadi yoki qatori band edi: logdagi `store_id` larni tekshiring (kalitni egasi qayta kiritadi yoki `APP_PREVIOUS_KEYS`), so'ng qayta ishga tushiring.

**Koddan orqaga qaytish (faqat kod, baza o'zgarmaydi).** Bu migratsiyalar eski kod bilan ishlaydi: eski kod `merchant_scope` ni bilmaydi — trigger uni o'zi yozadi. Lekin:
- eski release'da `Store` modelida `payme_key_digest` yashirilmagan, shuning uchun do'kon JSON javoblarida (`payme_key_digest`) ko'rinadi. Bu kalitning HMAC'i (qat'iy yorliq bilan), kalitning o'zi emas va undan kalitni tiklab bo'lmaydi; eski kodga tegmasdan uni yashirib bo'lmaydi (ustun huquqini olib qo'ysak yangi kod ham o'qiy olmaydi);
- eski kod tranzaksiya id'sini hisobsiz qidiradi: bitta id ikki hisobda yozilgan bo'lsa birinchisini oladi (javobi «boshqa buyurtmaniki» bo'ladi, ikkinchi to'lov yaratilmaydi);
- eski kod kalit o'zgarganda dayjestni yangilamaydi. **Yangi kod qayta joylangach dayjestlarni qayta hisoblang**: entrypoint buni o'zi qiladi; deploy'siz qayta ishga tushirilgan bo'lsa yuqoridagi buyruqni qo'lda bajaring.

**`down()` ni yangi kod ishlab turganda bajarmang.** `100100` ning `down()` i `payments.merchant_scope` ni o'chiradi — yangi kod har to'lovga uni yozadi, to'lov yozuvlari xato bilan yiqiladi; bitta id ikki hisobda bo'lsa `down()` o'zi rad etadi (qaysi birini o'chirish — pul haqidagi qaror). `100000` ning `down()` i `stores.payme_key_digest` ni o'chiradi — yangi kodda har do'kon saqlash va do'konning o'z Payme kaliti bilan kelgan har so'rov yiqiladi. `100200` ning `down()` i xavfsiz, lekin L1 teshigini (`payments_parent_store()`) qaytaradi. Kerak bo'lsa avval kodni qaytaring, keyin (eski kod ishlayotganda) `migrate:rollback` qiling — DEPLOY.md, 7-bo'lim.

**Platforma kalitini o'z kaliti sifatida saqlagan do'kon.** Bu noto'g'ri sozlama: do'kon mijozlarining puli platforma kassasiga tushadi. Egasining 1-qaroridan beri kod uni saqlash paytida rad etadi (422 `platform_credential`, 30-bo'lim); undan oldin saqlanganlari o'zgartirilmaydi. Platforma kaliti bilan kelgan so'rov hech qachon shu do'konning POS QR'iga yo'naltirilmaydi (L2), va to'rtinchi review'dan beri shu do'kon QR'iga oid har bir Payme so'rovi (`CheckPerformTransaction`, `pos_qr_` hisobli `CreateTransaction` ham) darhol `-32504` oladi: QR hech qachon id ushlab qolmaydi (aks holda uning `Perform`/`Cancel` i QR'ga yetmasdi va QR 12 soat kutib qolardi). Bunday do'kon kassada Payme QR'ini ishlata olmaydi — o'z kalitini kiritishi kerak. Topish uchun: `payments:own-credentials-check` (30-bo'lim; Payme kalitidan tashqari hamma kalitlarni ham ko'radi), yoki platforma kalitining dayjestini oling — `docker compose exec -u www-data backend php artisan tinker --execute='echo App\Services\Payment\PaymeCashbox::digest(App\Models\PaymentProvider::platformCredential("payme", "secret_key"));'` — va `SELECT id, name FROM stores WHERE payme_key_digest = '<dayjest>';`.

**Dasturchi bazalari.** Shu branch'dagi `2026_12_09_100000` / `100100` migratsiyalarining oldingi versiyalarini ishga tushirgan dasturchi bazasini `php artisan migrate:fresh` bilan qayta yarating: o'sha versiyalar `main` ga hech qachon tushmagan va `migrate` ularni qayta bajarmaydi (production'ga tegishli emas).

**Vaqt farqi (qabul qilingan).** Mavjud tranzaksiya id'sini ko'rsatgan noto'g'ri kalitli so'rov noma'lum id'li so'rovdan biroz uzoqroq javob oladi (id'ni saqlagan ko'pi bilan 8 ta do'kon kaliti ochilib solishtiriladi). Bu faqat id mavjudligini taxmin qilishga imkon beradi, hech narsani tasdiqlamaydi; Payme id'lari tasodifiy — qabul qilingan.

## 30. Platforma kalitlari do'kon kaliti sifatida (egasining 1-qarori) va Paylov kabinet qaytarishi (2-qarori)

**Rad etish.** Do'kon o'z hisobi uchun RIZQIM platformasining shu to'lov tizimidagi kalitini (Tizim → To'lov tizimlari'dagi qiymat, bo'lmasa `.env`) saqlay olmaydi: Payme `merchant_id`/`secret_key`, Click `service_id`/`merchant_id`/`secret_key`, Paylov `merchant_id`/`consumer_key`/`consumer_secret`/`password`/`callback_password`, Uzum va Paynet `merchant_id`/`secret_key`. Saqlash 422 `platform_credential` oladi (maydon nomi bilan; qiymat javobda ham, logda ham yo'q). Har rad etish `warning` logiga yoziladi — faqat `store_id` va maydon nomlari.

**Past entropiyali loginlar tekshirilmaydi.** Paylov `username` va `callback_login`, Click `merchant_user_id` platformanikiga teng bo'lsa ham yolg'iz o'zi rad etish sababi emas: aks holda rad etish javobi (qaysi maydon) do'kon egasiga platformaning ochiq bo'lmagan, taxmin qilsa bo'ladigan qiymatini sinab ko'rish imkonini berardi. Ular `payments:own-credentials-check` da ham chiqmaydi.

**Rad etishlar chegarasi.** Bitta do'kon 24 soatda ko'pi bilan 5 marta `platform_credential` oladi; keyin oyna o'tguncha **kalitni o'zgartiradigan** har saqlash 429 `platform_credential_limited` (`data.retry_after` — soniya, `Retry-After` sarlavhasi) oladi, hatto to'g'ri kalit bilan ham. Kalitga tegmaydigan saqlash (switch, yetkazish narxi, bo'sh yoki yulduzchali maxfiy maydon) cheklanmaydi. Hisoblagich keshda (Laravel `RateLimiter`, `platform-credential-refusals:<do'kon id>`; production'da Redis), yangi jadval yo'q. Egasi haqiqatan o'z kalitini kiritolmay qolsa va kutib bo'lmasa: `docker compose exec -u www-data backend php artisan tinker --execute='Illuminate\Support\Facades\RateLimiter::clear("platform-credential-refusals:<id>");'`.

**Platformaning Paylov paroli va webhook paroli uzun tasodifiy bo'lishi shart.** Paylov `password` va `callback_password` (Tizim → To'lov tizimlari yoki `.env`: `PAYLOV_PASSWORD`, `PAYLOV_CALLBACK_PASSWORD`) — kamida 32 belgili tasodifiy qiymat (masalan `openssl rand -base64 32`). Rad etish chegarasi taxminlarni sekinlashtiradi, lekin qisqa yoki so'zli parolni himoya qilmaydi; login (`username`, `callback_login`) maxfiy emas deb hisoblanadi.

**Identifikatorlar kanonik solishtiriladi.** `merchant_id`, `service_id`, `terminal_id`, `consumer_key` ikkala tomonda ham har qanday Unicode bo'sh joy, nol kenglikdagi va boshqaruv belgilaridan tozalanib, katta-kichik harf farqisiz, faqat raqamli bo'lsa boshidagi nollarsiz solishtiriladi (platformaning id'si boshqa registrda, NBSP/ZWSP bilan yoki `0` bilan boshlab yozilsa ham — platformaniki). Maxfiy kalitlar aniq solishtiriladi (faqat boshi/oxiridagi bo'sh joy olib tashlanadi). Bundan tashqari `POST /owner/settings` yangi yuborilgan identifikatorda bo'sh joy, boshqaruv/ko'rinmas belgi yoki `& ; = ? # /` bo'lsa 422 (oddiy validatsiya xatosi, shu maydonda) qaytaradi — ular to'lov havolasiga to'g'ridan-to'g'ri qo'shiladi. Provayderga xos format (hex/UUID) talab qilinmaydi. Avval saqlangan va o'zgarmay qayta yuborilgan qiymat saqlashni to'xtatmaydi.

**O'qib bo'lmaydigan provayder qatori.** `payment_providers.credentials` qatorini ochib bo'lmasa (APP_KEY `APP_PREVIOUS_KEYS` siz almashtirilgan; faol bo'lmagan Uzum qatori ham), tekshiruv uni bo'sh deb oladi va `.env` qiymatlarini ishlatadi, logga `warning` (faqat `provider` slug) yozadi — do'kon saqlashlari 500 bermaydi. Kalitlarni Tizim → To'lov tizimlari'da qayta kiriting. Qoida `Store` modelining `saving` hook'ida (`App\Services\Payment\PlatformCredentialGuard`), shuning uchun hamma yozish yo'llari qamrab olingan: `POST /owner/settings` (hamkor paneli), Boshqaruv markazidagi do'kon yaratish (`StoreProvisioner`, ariza qabul qilish — boshlang'ich sozlamada kalit yo'q), seeder'lar (`PosStackSeeder`, `E2EStackSeeder`), `tinker`/import — Eloquent orqali yozadigan har narsa. Admin do'konning kalitlarini o'zi kiritadigan vosita yo'q (faqat hisob turini o'zgartiradi). Faqat xom SQL (migratsiyalar) chetlab o'tadi.

**Mavjud do'konlar.** Qoidadan oldin saqlangan qiymat o'zgartirilmaydi va boshqa saqlashlarni (egasi boshqa sozlamani o'zgartirsa, ledger yozuvi) to'xtatmaydi — faqat shu qiymatni qayta yuborish rad etiladi. Bunday do'konlarni ko'rish (faqat o'qiydi, hech narsa yozmaydi):

```
docker compose exec -u www-data backend php artisan payments:own-credentials-check
```

Chiqishda soni, har do'kon id'si va maydon nomlari (`payme.secret_key`...), qiymatlar hech qachon chiqmaydi. Chiqish kodi: **0** — hech narsa topilmadi; **1** — kamida bitta do'kon topildi; **2** — xato: biror do'kon sozlamasini yoki biror provayderning platforma kalitlari qatorini (`payment_providers`) o'qib bo'lmadi (`APP_KEY`/`APP_PREVIOUS_KEYS`; chiqishda «Xato: uzum to'lov tizimining platforma kalitlarini o'qib bo'lmadi (provider uzum credentials unreadable…)») — o'qib bo'lmagan provayder `.env` qiymatlari bilan tekshiriladi, topilgan do'konlar baribir ro'yxatda chiqadi. Xato ham, topilgan do'kon ham bo'lsa — 2. Platforma kaliti Tizim → To'lov tizimlari'da almashtirilgach ham ishga tushiring (yangi qiymat biror do'konnikiga teng bo'lib qolishi mumkin). Topilgan do'kon egasi hamkor panelida («Sozlamalar» → to'lov) o'z kabinetidagi kalitni kiritadi; shu paytgacha uning Payme QR'i ishlamaydi (29-bo'lim) va mijozlar puli platforma hisobiga tushadi — moliya jamoasi ularni qo'lda hisob-kitob qiladi.

**Paylov kabinet qaytarishi.** O'z Paylov hisobiga yig'adigan do'konning yetkazilgan buyurtmasi uchun Paylov'dan kelgan va Paylov tasdiqlagan `transaction.cancel` (RIZQIM o'zi `payment/cancel` so'ramagan bo'lsa) endi darhol qaytarilmaydi: Payme'dagidek Bugun → «Diqqat talab qiladi» → «Restoran kassasidan qaytarishlar» ga tushadi, komissiya menejer qaroriga qadar saqlanadi, buyurtma kartasida «Restoran kassasidan qaytarish» bloki (ikki xodim tasdiqlaydi yoki bittasi rad etadi). Tasdiqlashdan oldin pul haqiqatan qaytganini do'konning Paylov biznes panelida emas, RIZQIM Paylov'dan o'qigan holat (`cancel`/`refunded`) allaqachon tasdiqlagan; menejer hal qiladigani — komissiya qaytadimi (admin kartasidagi matn ham shuni aytadi: tasdiqlash — komissiya bekor qilinadi, rad etish — saqlanadi; Payme matni o'zgarmagan). Tekshiruvga webhook aytgan summa (`reported_amount_tiyin`) va Paylov'dan o'qilgan summa (`paylov_amount_tiyin`) yoziladi; ulardan biri to'lov summasidan farq qilsa `amount_mismatch: true` va kartada ogohlantirish: «Qaytarilgan summa to'lov summasidan farq qiladi — tasdiqlashdan oldin tekshiring» (qisman kabinet qaytarishi bo'lishi mumkin). Tasdiqlash avvalgidek to'lovni to'liq qaytgan deb hisoblab komissiyani to'liq bekor qiladi — farq bo'lsa, menejer Paylov bilan aniqlashtirguncha tasdiqlamasin. Bekor qilish birinchi marta buyurtma yetkazilishidan oldin xabar qilingan bo'lsa (Paylov o'shanda javob bermagan, keyin `payments:paylov-reconcile` tasdiqlagan), tekshiruvda `reported_before_delivery: true` va kartada bir qator. Ma'lumotlar to'lovning `payload.store_refund_review` ida — migratsiya yo'q, kesh/Redis'ga tegilmaydi (faqat rad etishlar hisoblagichi keshda).


## 31. Do'st taklifi bonusi faqat tasdiqlangan to'lov uchun (egasining 3-qarori) va restoran o'z hisobidan qaytaradigan pul (4-qarori)

Migratsiya yo'q, kesh/Redis'ga tegilmaydi: hamma narsa mavjud ustunlardan (`orders.payment_owner`, `payment_method`, `payment_status`, `payments.payload`, `store_transactions.type` — oddiy satr) o'qiladi va yoziladi.

### 3-qaror: taklif bonusi

**Qoida (bitta joyda: `App\Services\Auth\ReferralService::qualifiesForReferralBonus()`).** Taklif qilganga 5 000 ball
do'stning **mos** yetkazilgan buyurtmasi uchun beriladi. Buyurtma mos, agar:

1. summasi kamida **50 000** so'm (`ReferralService::MIN_ORDER`, jami summa bo'yicha); 10% stavkada 3-shart tufayli
   amalda taom summasi, ya'ni **yetkazish haqisiz**, kamida 50 000 bo'lishi kerak;
2. to'lovini **platformaning o'zi tasdiqlagan** (`paymentVerifiedByPlatform`, jadval quyida);
3. **egasining A qoidasi:** buyurtmaning yozilgan komissiyasi (`orders.commission_amount`, checkout'da olingan va
   yetkazishda yechiladigan snapshot) bonusdan (`ReferralService::BONUS` = 5 000) **kam emas** (komissiya yetkazish
   haqisiz summadan olinadi) — bonus platforma shu buyurtmadan oladigan puldan oshmaydi. 50 000 (yetkazish haqisiz) × 10% = 5 000 — beriladi; 50 000 × 9% = 4 500 — yo'q; 100 000 × 5% —
   beriladi; 0% kanal — hech qachon.

Bundan tashqari, bonus berish paytida (qulflar ostida, `LedgerService::grantReferralReward`):

4. mijozning bonusi hali turmagan bo'lishi kerak (hamma ovqatxonalar bo'yicha, qaytarib olinganlar ayirilgan —
   `LedgerService::referralRewardedNet`; o'chirilgan (soft-delete) buyurtmalar ham hisobga olinadi);
5. **egasining B qoidasi:** taklif qiluvchiga shu Toshkent oyida **berilgan** bonuslar (oylik hisobotdagi chegara bilan —
   `MonthlyRevenueReport::monthBounds`) `ReferralService::MONTHLY_CAP_PER_REFERRER` (**10**) dan kam bo'lishi kerak.
   Bu yalpi chegara (review L1): qaytarib olish faqat o'zi qaytargan bonus berilgan oydagi o'rinni bo'shatadi —
   oktyabrdagi 10 bonusdan 3 tasi noyabrda qaytarib olinsa, noyabr baribir faqat 10 ta beradi (avval −3 dan
   boshlanib 13 ta berardi); oktyabr ichida qaytarilgan oktyabr bonusi esa oktyabrda bitta o'rin bo'shatadi.

**Kim taklif qiluvchi bo'la oladi (`ReferralService::validReferrerId`).** Har qanday mavjud foydalanuvchi, xodimlar ham
(ular do'stlarini taklif qilishi mumkin) — faqat o'zi emas (bir xil telegram id) va **qabul qilinmagan xodim taklifi
qatori emas** (`telegram_id` `temp_` bilan boshlanadi): u hech qayerga kira olmaydi, unga yozilgan bonusni ishlatib
bo'lmaydi. Bunday `ref_<id>` havolasi `referred_by` ni o'rnatmaydi. Eski ma'lumotda shunday qatorni ko'rsatgan do'stlar
qolishi mumkin — u qator birlashtirilganda o'chirilmaydi, nofaol qilinadi (§32 yonidagi keshbek qoidasi, quyida).

**Mos bo'lmagan buyurtma taklifni «ishlatmaydi».** Tasdiqlanmagan to'lov, 50 000 dan kam summa, bonusdan kam komissiya,
oylik chegara to'lgan — bularning hech biri bonus bermaydi va taklif kutishda qoladi: keyingi mos buyurtma (oylik
chegara bo'lsa — keyingi oyda ham) bonus oladi. Taklif faqat **turgan bonus** bilan yopiladi. (Bu tarmoqdan oldin
birinchi yetkazilgan buyurtma 50 000 dan kam bo'lsa ham taklif yopilardi — endi yopilmaydi; deploy oldidan hisob quyida.)

| To'lov | Tasdiqlangan |
|---|---|
| Platformaning o'z merchant hisobiga onlayn (Click, Payme, Paylov, Uzum, Paynet — `payment_owner: PLATFORM`), `paid` | ha |
| Ovqatxonaning o'z Paylov hisobiga, Paylov'dan o'qib tasdiqlangan (`payload.paylov.state: confirmed`, `refused` yo'q) | ha |
| **Keshbek** | **yo'q** (keshbek faqat shu bonusdan keladi: hisobga olinsa zanjir — A → B → C, B C uchun olgan keshbek bilan to'laydi) |
| Naqd | yo'q |
| Ovqatxonaning o'z Click / Payme / Uzum / Paynet hisobiga | yo'q (ovqatxona o'z kalitini biladi va «to'landi» xabarini o'zi yuborishi mumkin) |

**Konstantalar va ularni o'zgartirish.** Hammasi `App\Services\Auth\ReferralService` da (config/.env'da emas, ataylab):
`BONUS = 5000`, `MIN_ORDER = 50000`, `MONTHLY_CAP_PER_REFERRER = 10`; A qoidasi — `commissionCoversBonus()`.
O'zgartirish — shu qiymatni o'zgartirib, testlarni (`tests/Feature/Referral/ReferralRulesTest`,
`ReferralConcurrencyTest`) yangilab deploy qilish; migratsiya kerak emas. `LedgerService::REFERRAL_REWARD` /
`REFERRAL_MIN_ORDER` shulardan olinadi.

**Qachon beriladi.** Yetkazilganda (`SettlementRecoveryService::book`, hisob-kitob bilan bir savepoint'da, qismlar catch-up'idan keyin; xato bo'lsa hisob-kitob
kabi qayta uriniladi), yoki to'lov yetkazilgandan keyin tushsa — `MarkOrderAsPaid` da (Paylov: Paylov'dan o'qib
tasdiqlangan paytda). Kechikkan to'lovda (review 3, review H1) to'lov holati va do'konga hisob-kitob **avval o'z
tranzaksiyasida yoziladi va commit qilinadi**, bonus esa shundan keyin **alohida tranzaksiyada**
(`SettlementRecoveryService::bookAfterPayment` → `book`): bonus xatosi (deadlock, lock timeout) to'lov holatini ham,
hisob-kitobni ham bekor qila olmaydi — buyurtma `settlement_failed_at` bilan belgilanadi, superadminga xabar ketadi va
`RetryFailedSettlementsJob` uni keyinroq bir marta beradi (provayder javob olgan to'lovni qayta yubormaydi, boshqa qayta
urinish yo'q edi). Muvaffaqiyatli `book` avvalgi `settlement_failed_at` ni ham shu savepoint'da tozalaydi (review L5).

**Yo'qolgan bonusni qidirish (egasining C qarori).** Jarayon ikki tranzaksiya orasida to'xtasa (to'lov va hisob-kitob
commit qilingan, bonus tranzaksiyasi boshlanmagan), belgi ham yozilmaydi (`settlement_failed_at` ni faqat ishlab,
yiqilgan yozuv yozadi) — `RetryFailedSettlementsJob` buyurtmani ko'rmaydi, provayder esa qayta yubormaydi. Shuning
uchun `App\Jobs\SweepMissedReferralBonusesJob` **har soatda** (scheduler, navbatsiz; `withoutOverlapping`) shunday
buyurtmalarga **faqat bonusni** beradi (`LedgerService::grantMissedReferralBonus`).

- **Faqat shu bo'shliq (review M1).** Nomzod — to'lovi **yetkazilgandan keyin** tushgan buyurtma (`payments.paid_at`
  `order_status_histories` dagi birinchi `delivered` qatorining `created_at` idan keyin; bunday qatori yo'q eski
  buyurtma nomzod emas) va buyurtmaning o'z bonus yozuvi yo'q. Yetkazilishdan oldin to'langan buyurtmaning bonusi
  yetkazilishda hal qilingan, rad etilgani ham (oylik chegara, mijozning bonusi allaqachon turgan): **rad etilgan buyurtma
  hech narsa olmaydi, taklif KEYINGI buyurtma uchun ochiq qoladi** — qidiruv uni hech qachon bermaydi (masalan,
  31 oktyabrda chegarada rad etilgan 11-buyurtma 1 noyabrdagi birinchi qidiruvda ham, oktyabr bonusi qaytarib olinib joy
  bo'shaganda ham berilmaydi). Kechikkan to'lovning ikkinchi tranzaksiyasi ishlab rad etgan bo'lishi ham mumkin (u hech
  narsa yozmaydi): shuning uchun qaror **to'lov paytidagi holat bo'yicha** ham tekshiriladi — o'sha paytgacha yozilgan
  bonus va qaytarib olishlar bo'yicha mijozning bonusi turmagan bo'lishi va taklif qiluvchining to'lov oyidagi chegarasida
  joy bo'lishi kerak (`referralRewardedNet` / `ReferralService::monthlyBonusesOf`, `$asOf` bilan), hozirgi qoidalar
  ham (hozirgi oy chegarasi, bonus turmagani, komissiya ≥ bonus, komissiyasi to'liq qaytarilmagan). Keyingi qaytarib olish, qayta
  ochilgan taklif yoki yangi oy rad etishni bekor qilmaydi.
- **Faqat bonus (review L1+L2).** Har nomzod alohida tranzaksiyada: avval buyurtma qatori qulflanadi (hamma joydagi
  «buyurtma → ovqatxona → users» tartibi), qulf ostida qayta tekshiriladi — hali yetkazilgan, to'langan, belgisiz,
  komissiyasi va (platforma yig'gan bo'lsa) hisob-kitobi yozilgan; keyin faqat bonus (`grantReferralReward` bilan bir xil
  qulflar: ovqatxona, mijoz va taklif qiluvchi). Komissiya yoki hisob-kitob hech qachon yozilmaydi: yetishmasa — logga
  `warning`, ular `RetryFailedSettlementsJob` yoki moliya tekshirgandan keyin `orders:retry-settlements
  --confirm-unbooked` ishi. Berish yiqilsa (lock timeout, deadlock) — faqat `error` log (`Missed referral bonus sweep of
  order <uuid> could not run…`): `settlement_failed_at` belgisi ham, «hisob-kitob yozilmadi» xabari ham yo'q; keyingi
  soatdagi ishga tushish yana urinadi.
- **Nomzodlar (review L3).** Ikki so'rov: avval faqat `payments` dan oyna (`latePaidOrderIds`: so'nggi 7 kun, kamida
  15 daqiqa oldin, yetkazilgandan keyin to'langan, naqd/keshbek emas; `payments_paid_at_index` orqali, eng yangi
  to'lovlar birinchi, ko'pi bilan `LATE_PAYMENTS_PER_RUN` = 1000), so'ng shu buyurtmalardan (id bo'yicha) ko'pi bilan
  `MAX_PER_RUN` = 200, **eng yangisi birinchi** (bitta birlashgan so'rovni statistikasiz baza `orders` dan boshlab
  rejalashtirgan edi — CI app-role ishi): yetkazilgan, hali to'langan, belgisiz, taklif bilan kelgan mijozning (`users.referred_by`)
  buyurtmasi; to'lovi so'nggi **7 kun** (`WINDOW_DAYS`) ichida, kamida 15 daqiqa oldin (listener o'zi yozishga
  ulgursin) va yetkazilgandan keyin; o'z bonus yozuvi yo'q; mijozning bonusi turmagan (sof), eski ovqatxona to'lagan
  bonusi yo'q. Hech qachon bonus olmaydigan shakllar SQL da chiqarib tashlanadi: 50 000 dan kam, komissiya bonusdan kam,
  naqd va keshbek, ovqatxonaning o'z hisobiga (o'qib tasdiqlangan Paylov to'lovidan boshqa), keshbek ulushi bor platforma
  buyurtmasi, qismlari bilan to'liq qaytarilgan buyurtma (`order_ledger_reversals.is_full`). Qolgan «abadiy rad»
  holatlari (to'lov paytidagi chegara yoki turgan bonus) berishning o'zida hal qilinadi; holat saqlanmaydi (kursor
  yo'q). Chegara: haqiqiy nomzod faqat 7 kun ichida undan **yangiroq** 1000 dan ortiq kechikkan to'lov yoki 200 dan
  ortiq rad etiladigan nomzod bo'lsa kechikadi (oyiga 10 bonusli chegara bilan bu bitta taklif qiluvchining 200 dan ortiq kechikkan to'lovli do'stini
  talab qiladi). Partiya ichida bir mijozning buyurtmalari eskisidan, bir ishga tushishda ko'pi bilan bitta bonus.
- **Faqat buyurtmani to'lagan to'lov (review: rad etilgan dublikat).** Kechikkan to'lov va «to'lov payti» faqat
  buyurtmani haqiqatan to'lagan to'lovdan olinadi (`LedgerService::wherePaidTheOrder`): holati `paid` va
  `payload.paylov.refused` bo'sh. Paylov buyurtma ololmaydigan pulni (allaqachon to'langan buyurtmaning eski checkout'i —
  `order_already_paid`, `order_not_payable`, `amount_mismatch`) `paid` to'lov qatori sifatida yozadi va qaytarishni
  so'raydi; qaytarish tugaguncha (balki hech qachon) qator `paid` bo'lib turadi, lekin u kechikkan to'lov emas
  (masalan, 31 oktyabrda chegarada rad etilgan buyurtmaning 1 noyabr 00:01 dagi rad etilgan Paylov dublikati bonus
  bermaydi). Click va Payme bunday pulni qator `paid` bo'lishidan oldin rad etadi (`already_paid` / `accountError`).
  Bir nechta haqiqiy to'lov bo'lsa — **eng birinchisi** (`min(paid_at)`); bunday to'lov yo'q bo'lsa — rad.
- **Qabul qilingan bo'shliq.** Taqqoslash qat'iy (`payments.paid_at` > birinchi `delivered` qatorining `created_at`):
  yetkazilish qatori bilan **bir soniyada** commit qilingan kechikkan to'lov nomzod emas, uning yo'qolgan bonusi
  qidiruvda topilmaydi (yetkazilishdan oldingi to'lovdan ajratib bo'lmaydi; amalda juda kam). Shunday buyurtma topilsa,
  qo'lda hal qilinadi.

Bergan har bonusi logda: `Missed referral bonus of order <uuid> booked by the sweep` (`info`) va oxirida jami
(`warning`). Monitoring topilmasi qo'shilmadi. Qidiruv chegaralangan: 7 kundan eski yo'qolgan bonus (masalan, bu
o'zgarishdan oldingisi) o'zi topilmaydi — uni ko'rib chiqib qo'lda hal qilish kerak. `ReferralMissedBonusSweepTest`.

**Kechiktirilgan qismlar va qaytarishlar.** Hisob-kitob qisman turgan paytda (masalan, kechikkan to'lovning hisob-kitobi
yozilgan, komissiya esa hali ham yozilmayapti) tasdiqlangan qisman qaytarish faqat turgan qismni qaytaradi va
`order_ledger_reversals` qatorini yozadi. Avval qayta urinish bunday so'rovni «qaytarilgan» deb o'tkazib yuborardi —
keyin yozilgan komissiyaning qaytarilgan ulushi do'konga qaytmasdi (100 000 li buyurtma, 10 000 komissiya, yarmi
qaytarilgan → do'kondan 5 000 emas, 10 000 olinardi). Endi `book` (`reverseDeferredParts` →
`LedgerService::reverseOutstandingShare`) yetkazilgandan keyin tasdiqlangan har so'rov uchun, tasdiqlangan tartibda,
hisob-kitobning har qismidan (komissiya, hisob-kitob, qarz to'lovi) **qolgan** ulushni qaytaradi: hozir yozilgandan
so'rovning jamlangan ulushi minus buyurtmaning reversal qatorlari allaqachon qaytargani. Qolgan narsa bo'lmasa hech narsa
yozilmaydi (hammasi buyurtma qulfi ostida). O'z qatori bor so'rovning qo'shimcha qatori `order_refund_request_id = null`,
`components.catch_up_for_request = <id>` bilan yoziladi; `is_full` buyurtmada bittadan ko'p bo'lmaydi. So'rovga
`execution.ledger_reversal_caught_up_at` (vaqt) va `ledger_reversal_catch_up_reason` (`retry` — belgili buyurtmaning
qayta urinishi; `late_payment` — kechikkan to'lovning hisob-kitobi; `replay` — provayderning takroriy xabari; `manual` —
belgisiz buyurtmani `orders:retry-settlements --confirm-unbooked` qo'lda yozdi) yoziladi;
eski `ledger_reversal_on_retry: true` endi yozilmaydi (eski so'rovlarda qoladi, uni hech narsa o'qimaydi).
`FinanceDeferredLedgerPartsTest`.

**Qachon ishlaydi (review M1).** Faqat sabab bo'lsa: buyurtmada `settlement_failed_at` belgisi bor edi (yozuv yiqilgan,
o'shandan beri tasdiqlangan qismlar ledger'da hech narsa topmagan bo'lishi mumkin), yoki shu yozuv komissiyani yoki
hisob-kitobni **birinchi marta** yozdi (`LedgerService::bookCommissionAndSettlement` nimani yozganini qaytaradi; kechikkan
to'lovning hisob-kitobi `SettlementRecoveryService::settleLatePayment` da xuddi shunday). To'liq yozilgan buyurtmaning
takroriy `PaymentPaid` i, ikkinchi qayta urinish hech narsani qimirlatmaydi — eski so'rov ham, qo'lda tuzatish ham (moliya
tuzatishida `order_id` yo'q) ikkinchi marta qaytarilmaydi. **Eski so'rovlar qoidasi:** P4-23 (6ce13ffb, 28.10.2026) dan
oldin tasdiqlangan qism ledger'ga tegmagan va bu haqda hech narsa yozmagan; bunday so'rov — `execution` da
`ledger_reversal` kaliti umuman yo'q **va** uni hech bir `order_ledger_reversals` qatori (`order_refund_request_id` yoki
`components.catch_up_for_request`) nomlamaydi — catch-up'da hech qachon qaytarilmaydi (P4-23 dan beri yetkazilgan
buyurtma qismining har tasdig'i bu kalitni yozadi, qiymati null bo'lsa ham). U keyingi qismlarning jamlangan ulushida
hisoblanadi — o'sha qismlar tasdiqlanganda ham shunday hisoblangan (`deliveryShareOf`).

**Referal bonusi va to'liq qaytgan qismlar (review L1).** `book` tartibi: komissiya va hisob-kitob → qismlarning
catch-up'i → referal bonusi. Qismlar jami to'langanga yetgan bo'lsa catch-up komissiyani to'liq qaytaradi va `is_full`
qatorini yozadi; bonus shundan keyin ko'riladi va `is_full` qatori bor buyurtmaga berilmaydi — bonus qatori umuman
yozilmaydi (avval yozuv paytida hech narsa turmagan bo'lsa +5 000 / −5 000 juftligi yozilardi). Taomning hammasi
qaytib, yetkazish haqi qolgan bo'lsa ham shunday: komissiya to'liq qaytgan (`LedgerService::whereCommissionGivenBack`).
Komissiyaning bir qismi qolgan bo'lsa bonus odatdagidek bir marta beriladi.

**Kechikkan to'lovning hisob-kitobi yiqilsa (review H1).** Click, Payme va Paylov to'lov commit qilingandan keyin
`PaymentPaid` ni yuboradi va tinglovchi xatosini faqat log'ga yozadi — javob baribir muvaffaqiyat (go-live review M1),
ya'ni provayder qayta yubormaydi. Avval `settlePlatformOrder` xatosi tinglovchi tranzaksiyasini butunlay qaytarardi:
`payment_status = paid` qolardi, belgi yo'q — hech qanday qayta urinish uni yozmasdi, hech narsa ogohlantirmasdi. Endi
hisob-kitob o'z savepoint'ida (`settleLatePayment`); xato tutiladi va `bookAfterPayment` → `book` uni qayta yozadi, yana
yiqilsa buyurtma `settlement_failed_at` bilan belgilanadi (superadminga xabar, `RetryFailedSettlementsJob` 10 daqiqada).
Belgining o'zi ham yozilmasa `bookAfterPayment` o'z tranzaksiyasida yana urinadi, bo'lmasa **`SettlementNotMarked`
tashlaydi** (critical log «could not be marked for a retry», superadminga «avtomatik qayta urinish bo'lmaydi» xabari —
bir marta, ikkinchi urinish natijasi ma'lum bo'lgandan keyin);
hisob-kitobdan hech narsa commit qilinmagan. Provayder javobi o'zgarmaydi (u log'ga `... PaymentPaid listener failed`
yozadi): Complete/Perform'ga xato javob provayderga to'lovni muvaffaqiyatsiz deb ko'rsatishi mumkin edi, bizda esa u
allaqachon `paid`. Bunday buyurtmani monitoring topadi: `settlement_failures` qoidasining ikkinchi topilmasi (subject
`unmarked`) va «Bugun»dagi «To'langan, lekin restoranga yozilmagan» guruhi (`UnbookedSettlementsSource`) — yetkazilgan,
`payment_owner = PLATFORM`, `payment_status = paid`, belgisiz, settlement / qarz to'lovi qatori yo'q, to'lovi
(`payments.paid_at`) 15 daqiqadan oldin va 30 kundan keyin tushgan buyurtmalar
(`SettlementRecoveryService::unbookedLatePayments`; oyna `payments_paid_at_index` orqali o'qiladi — har monitoring
yurishida barcha yetkazilgan buyurtmalar ko'rib chiqilmaydi; to'lov qatorisiz «to'langan» buyurtma bu yerda chiqmaydi).
30 kundan eskilarini quyidagi (ii) so'rov topadi. Admin paneldagi «qayta urinish» tugmasi bunday buyurtmani **yozmaydi**
(u faqat belgili buyurtmalar uchun) — ataylab: pastdagi tekshiruvsiz bir bosishda ikki marta yozish xavfi bor.

**Belgisiz buyurtmani qo'lda yozish (ikki marta yozmaslik uchun).** Moliya bunday buyurtmaning pulini do'konga
allaqachon qo'lda yozgan bo'lishi mumkin: qo'lda tuzatishda (`finance_adjustments`, uning ledger qatori) `order_id`
yo'q, buyurtma faqat erkin matnda (`reason`, `notes`) tilga olinishi mumkin — shuning uchun monitoring ularni
ajrata olmaydi va buyurtma ro'yxatda qolaveradi. Avval sababini bartaraf eting, so'ng:

1. `php artisan orders:retry-settlements <id>` — **bayroqsiz** belgisiz buyurtmani yozmaydi: buyurtmani (do'kon,
   summa, to'lov vaqti) va buyurtma berilgandan beri do'konning qo'lda tuzatishlarini (Moliya → Qo'lda tuzatish:
   rad etilmaganlari; buyurtmasiz qo'lda `adjustment` qatorlari qarz va hamyon ledger'ida; eski paneldan qo'lda
   top-up'lar) chiqaradi va 1 kodi bilan tugaydi.
2. Ularni va do'konning qarz / hamyon ledger'ini (Moliya → do'kon) shu buyurtma vaqtidan beri tekshiring: shu
   buyurtmaning puli (masalan, `wallet_credit` 90 000 «Click to'lovi yozilmagan») qo'lda yozilgan bo'lsa, buyruqni
   **ishga tushirmang** — buyurtma ro'yxatda qoladi, buni moliya bilan kelishing.
3. Faqat hech biri bu buyurtmani yozmagan bo'lsa: `php artisan orders:retry-settlements <id> --confirm-unbooked` —
   bir marta yozadi (`bookAfterPayment`, catch-up sababi `manual`), qayta ishga tushirilsa hech narsa qilmaydi.

Belgili buyurtmalar (`settlement_failed_at`) avvalgidek bayroqsiz yoziladi. Provayderning takroriy Complete/Perform'i
ham belgisiz buyurtmani yozadi. `FinanceLatePaymentSettlementFailureTest`.

**Deploydan oldin (faqat o'qish).** Shu o'zgarish bilan nimaga tegishini oldindan sanash uchun:

```sql
-- (i) tasdiqlangan, yetkazilgan buyurtma qismi, lekin uni hech bir order_ledger_reversals qatori nomlamaydi
--     (legacy: execution'da ledger_reversal kaliti ham yo'q — catch-up ularni hech qachon qaytarmaydi)
SELECT count(*) AS approved_delivered_without_reversal_row,
       count(*) FILTER (WHERE NOT (r.execution ? 'ledger_reversal')) AS of_them_legacy
FROM order_refund_requests r
WHERE r.status = 'approved'
  AND r.execution->>'order_status_before' = 'delivered'
  AND NOT EXISTS (
      SELECT 1 FROM order_ledger_reversals l
      WHERE l.order_refund_request_id = r.id
         OR l.components->>'catch_up_for_request' = r.id::text);

-- (ii) yetkazilgan, platforma yig'gan, to'langan buyurtma: hisob-kitob qatori ham, belgi ham yo'q (review H1 holati)
SELECT count(*) AS delivered_paid_platform_without_settlement_or_marker
FROM orders o
WHERE o.status = 'delivered'
  AND o.payment_owner = 'PLATFORM'
  AND o.payment_status = 'paid'
  AND o.settlement_failed_at IS NULL
  AND o.total_price > 0
  AND NOT EXISTS (SELECT 1 FROM store_wallet_transactions w WHERE w.order_id = o.id AND w.type = 'settlement')
  AND NOT EXISTS (SELECT 1 FROM store_transactions t WHERE t.order_id = o.id AND t.type = 'topup');
```

(i) dagi legacy bo'lmaganlari — yozuvi yiqilgan paytda tasdiqlangan qismlar (`ledger_reversal_deferred: true`): ular
o'sha buyurtma yozilganda qaytariladi. (ii) dagilar — to'lovi oxirgi 30 kunda tushganlarini deploydan keyin 15 daqiqada
monitoring ko'rsatadi (eskilari faqat shu so'rovda). Ularning puli moliya tomonidan qo'lda yozilgan bo'lishi mumkin
(tuzatishda `order_id` yo'q): har biri uchun **avval** do'konning moliya tuzatishlarini tekshiring —
`php artisan orders:retry-settlements <id>` (bayroqsiz) buyurtmani va do'konning o'sha vaqtdan beri qo'lda
tuzatishlarini chiqaradi, hech narsa yozmaydi; yuqoridagi «Belgisiz buyurtmani qo'lda yozish». Faqat hech biri bu
buyurtmani yozmagan bo'lsa: `php artisan orders:retry-settlements <id> --confirm-unbooked` (u yozilgandan keyin o'sha
orada tasdiqlangan qismlarning ulushini ham qaytaradi, sababi `manual`).

**Deadlock savepoint'da (review H1).** Laravel ichki (nested) tranzaksiyadagi deadlock / serialization xatosida
savepoint'ga qaytmasdan `DeadlockException` tashlardi; PostgreSQL esa butun tashqi tranzaksiyani «aborted» holatda
qoldirardi: belgi (`settlement_failed_at`) yozilmasdi, keyingi «commit» esa hech narsani saqlamay muvaffaqiyat
qaytarardi (yetkazish holati, komissiya, hisob-kitob jimgina yo'qolardi, after-commit hodisalari esa ketardi). Endi
`RevisionPostgresConnection::handleTransactionException` bunday darajani avval o'z savepoint'iga qaytaradi
(`NestedTransactionDeadlockTest`): yetkazishda faqat hisob-kitob savepoint'i (komissiya, hisob-kitob, bonus) bekor
bo'ladi, yetkazish belgi bilan commit qilinadi va qayta urinishda hammasi bir marta yoziladi. Agar tashqi tranzaksiya
baribir aborted bo'lsa (belgi yozilmasa, 25P02), `book` xatoni tashlaydi — tranzaksiya butunlay va ochiq bekor bo'ladi,
hech narsa commit qilinmaydi va hodisa ketmaydi (`ReferralLatePaymentFailureTest`: haqiqiy PostgreSQL 40P01 bilan).

**Bir marta va poyga yo'q.** Qulf tartibi boshqa ledger yo'llari kabi: avval ovqatxona qatori, keyin mijoz va taklif
qiluvchining `users` qatorlari (bitta so'rovda, id tartibida — bir-birini taklif qilgan ikki akkaunt ham deadlock
bermaydi). Shundan keyin bonus turganmi va oylik son o'qiladi — bir vaqtda ikki yetkazish (bir mijozniki) yoki bir
taklif qiluvchining ikki do'sti oxirgi (10-) o'rinni ikki marta ololmaydi (`ReferralConcurrencyTest`, ikkala holat ham
fork qilingan jarayonlarda). Hamma restoranlar bo'yicha o'qish RLS'dan login roli bilan o'tadi (`TenantRls::asApp`,
bitta chaqiriq: faqat ha/yo'q va son qaytadi). `RefundRequestService::approve` ham endi ovqatxona qatorini mijoz
balansidan (keshbek ulushi) oldin qulflaydi — avval teskari edi va bonus bilan deadlock berishi mumkin edi.

**Ovqatxona qatori `FOR NO KEY UPDATE` bilan qulflanadi (review H1).** Keshbek bilan checkout (`CreateOrderAction`)
avval mijozning `users` qatorini `FOR UPDATE` qulflaydi, keyin buyurtmani qo'shadi — uning foreign key tekshiruvi
ovqatxona qatoriga `FOR KEY SHARE` oladi. Bonus/qaytarib olish esa avval ovqatxonani, keyin `users` ni qulflaydi:
ovqatxona `FOR UPDATE` bo'lganda ikkalasi bir-birini kutib deadlock (40P01) berardi. Endi hamma pul yo'llari
(`LedgerService` ning barcha ovqatxona qulflari, `RefundRequestService::approve`, `AdjustmentService`,
`PayoutService::complete`) ovqatxona qatorini `Store::ledgerLock()` — `FOR NO KEY UPDATE` bilan oladi: u o'zi bilan va
`FOR UPDATE` bilan to'qnashadi (ledger yo'llari bir-birini avvalgidek kutadi, ovqatxonani o'chirish ham kutadi), lekin
foreign key tekshiruvini kutdirmaydi. Bu yo'llar ovqatxonaning faqat kalit bo'lmagan ustunlarini (`debt_balance`,
`wallet_balance`, holat...) yozadi; yangi buyurtma qo'shilishini to'xtatib turishga hech bir yo'l tayanmaydi.
Tekshiruv: `ReferralConcurrencyTest` (ikki ulanish: keshbek checkout va bir vaqtdagi yetkazish bonusi).

**To'liq qaytarilgan buyurtma: bonus qaytarib olinadi (review 1).** Bonus bergan buyurtma to'liq qaytarilsa — qaysi yo'l
bilan bo'lmasin (butun buyurtma uchun qaytarish so'rovi, tasdiqlangan ovqatxona kassasi qaytarishi, provayder tasdiqlagan
qaytarish, naqd/platforma buyurtmasini bitta xodim qaytarishi, yoki tasdiqlangan qismlar to'langan hammasiga yetsa),
yoxud qismlar bilan komissiyasining hammasi qaytsa (taom to'liq qaytdi, yetkazish haqi qoldi) —
`LedgerService::reverseDelivery` ning o'sha tranzaksiyasida `clawBackReferralReward`: taklif qiluvchi balansidan −5 000
va qarama-qarshi `referral_bonus` yozuvi (`amount` −5 000, ovqatxona balansiga ta'sirsiz, izohi `Referral bonus taken
back for referred user #<id>: order #<kod> refunded`). Bir marta: buyurtmaning bonus yozuvlari yig'indisi musbat
bo'lgandagina, grant bilan bir xil qulflar ostida. Oylik hisobot uni qaytarish bo'lgan oyda ayiradi (`referral_bonuses`
yig'indi, `referral_count` sof son). Shundan so'ng taklif **yana ochiq**: keyingi haqiqiy mos buyurtma bonusni bir marta
oladi; qaytarib olingan buyurtmaning o'zi esa (yoki to'lovi endi `paid` emas) hech qachon olmaydi. Komissiyaning bir
qismi qolsa bonus ham qoladi; bu qoidadan oldin qaytarilgan buyurtmalardan bonus o'z-o'zidan qaytarib olinmaydi. Eski, ovqatxona to'lagan bonus (`commission` + izoh) qaytarib olinmaydi (RIZQIM uni
to'lamagan) va taklifni yopiq saqlaydi. Raqamlar (`ReferralClawbackTest`): 50 000 / komissiya 5 000 / bonus 5 000 →
to'liq qaytarish → taklif qiluvchi 0, bitta +5 000 va bitta −5 000 yozuv, hisobot sof 0; qayta ishlash hech narsani
o'zgartirmaydi; keyingi mos buyurtma yana bir marta beradi; «buyurtma → bonus → qaytarish» aylanishi taklif qiluvchini
hech qachon 0 dan yuqorida qoldirmaydi.

**Taklif qiluvchi balansi manfiy bo'lishi mumkin (tanlov va sababi).** Bonusni ishlatib bo'lgan taklif qiluvchidan
qaytarib olinsa, `users.balance` manfiy bo'ladi (masalan −5 000). Bu xavfsiz: ustunda CHECK cheklovi yo'q; keshbek bilan
to'lash balans ≥ buyurtma summasini talab qiladi (`CreateOrderAction`: qulf ostida tekshiradi va
`where balance >= total` bilan yechadi) — manfiy balans hech narsaga to'lamaydi; akkaunt birlashtirish balans 0 bo'lmasa
rad etiladi. Qarz keyingi bonuslardan yopiladi (+5 000 avval qarzni qoplaydi). Mini App va boshqaruv markazi manfiy
keshbekni «qarz» sifatida ko'rsatadi. Shuning uchun «bor bo'lganini yechish va kamomadni yozish» varianti tanlanmadi —
u taklifni yopiq qoldirishni talab qilardi.

**Admin.** Mijoz kartasi (`GET /admin/users/{id}`, «Profil»): `profile.referral_bonus` — `{status: granted|pending,
reason, label, order, unverified_deliveries}`. `pending` sabablari (`reason`): `booking_pending` (mos buyurtmaning
hisob-kitobi qayta urinishda), `referrer_cap` («taklif qiluvchining oylik chegarasi to'lgan»), `taken_back` (bonus
qaytarib olingan, keyingi mos buyurtmada beriladi), `not_granted` (mos buyurtma taklif ochiq bo'lmagan paytda
yetkazilgan), `commission_below_bonus` («buyurtma komissiyasi bonusdan kam»), `below_minimum`, `no_qualifying_order`.
Taklif qiluvchining o'z kartasida `profile.referral_month` — `{count, cap, label: "Bu oy: N/10"}`. Keshbek tarixida
bonus «referral» qatori (plus), qaytarib olingani ham (minus, «… qaytarib olindi»).

**Naqdni ham qo'shish (egasining tanlovi).** `ReferralService::paymentVerifiedByPlatform()` ning birinchi qatoriga:

```php
if ($order->payment_method === 'cash') { return true; }
```

Shu bitta qator bonusni ham, admin kartasini ham naqd buyurtmalarga kengaytiradi (A va B qoidalari baribir amal qiladi).
Testlar (`ReferralVerifiedPaymentTest`) naqd uchun `false` kutadi — ularni ham o'zgartiring. Ovqatxona o'z Click/Payme
hisobini qo'shish ham shu joyda, lekin u soxta «to'landi» bilan bonus olish yo'lini ochadi.

**Ochiq qolgan xavflar.** O'zini o'zi taklif qilish ikkinchi Telegram akkaunti bilan (`referrerIdFromParam` faqat bir
xil telegram id'ni rad etadi) — endi oylik chegara bilan cheklangan: bitta taklif qiluvchiga oyiga ko'pi bilan
10 × 5 000 = **50 000 so'm**. Qurilma yoki telefon tekshiruvi yo'q.

### Deploy oldidan (faqat o'qiydigan SQL, mahalliy bazada sinab ko'rilgan)

(a) Yangi qoida bilan taklifi **qayta ochiladigan** mijozlar: taklif bilan kelgan, yetkazilgan (yoki qaytarilgan)
buyurtmasi bor, lekin hech qanday bonus yozuvi yo'q (eski kodda birinchi yetkazish taklifni yopardi). Maksimal
majburiyat = son × 5 000 (oylik chegara bilan bundan ham kam):

```sql
SELECT count(*) AS reopened, count(*) * 5000 AS max_liability_som
FROM users u
WHERE u.referred_by IS NOT NULL
  AND EXISTS (SELECT 1 FROM orders o WHERE o.user_id = u.id AND o.status IN ('delivered', 'refunded'))
  AND NOT EXISTS (
    SELECT 1 FROM store_transactions st JOIN orders o2 ON o2.id = st.order_id
    WHERE o2.user_id = u.id
      AND (st.type = 'referral_bonus'
        OR (st.type = 'commission' AND st.notes = 'Referral cashback reward cost for referred user #' || u.id)));
```

(b) Bonussiz taklif qilingan mijozlarning yetkazilgan, lekin hali to'lanmagan onlayn buyurtmalari (to'lov tushsa
`MarkOrderAsPaid` bonus berishi mumkin; naqd va keshbek chiqarib tashlangan — ular hech qachon bonus bermaydi):

```sql
SELECT o.payment_method, o.payment_owner, count(*) AS orders, count(DISTINCT o.user_id) AS customers
FROM orders o JOIN users u ON u.id = o.user_id
WHERE u.referred_by IS NOT NULL
  AND o.status = 'delivered' AND o.payment_status <> 'paid' AND o.payment_method NOT IN ('cash', 'keshbek')
  AND o.deleted_at IS NULL
  AND NOT EXISTS (
    SELECT 1 FROM store_transactions st JOIN orders o2 ON o2.id = st.order_id
    WHERE o2.user_id = u.id
      AND (st.type = 'referral_bonus'
        OR (st.type = 'commission' AND st.notes = 'Referral cashback reward cost for referred user #' || u.id)))
GROUP BY o.payment_method, o.payment_owner ORDER BY orders DESC;
```

(c) 2026-10-18 dan oldin yaratilgan, `STORE` deb belgilangan yetkazilgan eski Click / Payme buyurtmalari (ularning
qaytarishi endi ikki kishilik tekshiruvga tushadi va `store_own_account` belgisini oladi; qayta belgilash — egasining
qarori, kod buni qilmaydi):

```sql
SELECT payment_method, count(*) AS orders, min(created_at) AS first, max(created_at) AS last
FROM orders
WHERE payment_owner = 'STORE' AND payment_method IN ('click', 'payme') AND status = 'delivered'
  AND created_at < '2026-10-18' AND deleted_at IS NULL
GROUP BY payment_method;
```

### Bonusni platforma to'laydi (3-qarorga qo'shimcha)

**Nima o'zgardi.** 5 000 ballni RIZQIM o'z komissiya daromadidan to'laydi; ovqatxona qarzi va hamyoni bonusdan o'zgarmaydi. Har bonus — bonusni olib kelgan buyurtma ovqatxonasi ledger'ida (`store_transactions`) **bitta** `type: referral_bonus` yozuvi: `amount` — platforma to'lagan summa (5 000), `balance_before` = `balance_after` = o'sha paytdagi qarz (ta'siri yo'q), izohi `Referral bonus paid by the platform for referred user #<id>`, `order_id` — buyurtma. Shu yozuv bir martalik belgisi ham (avvalgi `commission` yozuvi o'rniga, xuddi shu qulflar ostida); to'liq qaytarishda
unga qarama-qarshi −5 000 yozuv qo'shiladi (yuqorida). Migratsiya yo'q: `type` oddiy satr ustuni, yangi qiymat `StoreTransactionType::REFERRAL_BONUS`.

Raqamlar (`ReferralVerifiedPaymentTest`): 50 000 so'mlik buyurtma, komissiya 5 000 — birinchi tasdiqlangan yetkazishdan keyin ovqatxona qarzi **5 000** (faqat komissiya, 10 000 emas), taklif qilgan balansi +5 000, platforma xarajati 5 000 bir marta yozilgan; qayta urinish, ikkinchi hisob-kitob va keyingi yetkazish hech narsani o'zgartirmaydi.

**Kim nimani ko'radi.**
- Ovqatxona: `GET /owner/finance` (`ledger_transactions`), `GET /owner/finance/ledger` (hamkor paneli, `type=referral_bonus` filtri — 422) — `referral_bonus` yozuvlari chiqmaydi. Boshqaruv markazida ovqatxona kartasi (oxirgi 10 yozuv) va Moliya → ovqatxona ledger'i (`/admin/finance/stores/{id}/ledger`) ham ularni ko'rsatmaydi (ovqatxona hisobi emas).
- Platforma: Moliya → Oylik hisobot (`GET /admin/finance/reports/monthly`, Excel ham): `totals.referral_bonuses` (oyda yozilgan `referral_bonus` summasi — qaytarib olinganlar ayirilgan), `referral_count` (sof son: bonus +1, qaytarib olish −1), `net` = `total` − `referral_bonuses`. `total` (komissiya + obuna) o'zgarmagan.
- Platforma: Moliya → Oylik hisobot → "Keshbek" (`GET /admin/finance/reports/keshbek`, Excel ham; API.md "Keshbek hisoboti"): oyda berilgan (`issued`, faqat `referral_bonus` +), qaytarib olingan (`clawed_back`), eski ovqatxona to'lagan bonuslar alohida (`legacy_store_paid`), ishlatilgan va qaytgan keshbek, hozirgi majburiyat va harakatlar bilan `SUM(users.balance)` farqi (`reconciliation.difference`; 0 bo'lmasa — yozuvsiz balans o'zgarishi, tekshirish kerak; yonida o'qib bo'lmagan to'lov payload qiymatlari soni — `unrecorded.invalid_payload_values`). Keshbegi bor (balans 0 emas yoki taklif qilgan do'sti bor) `users` qatori o'chirilmaydi (`User::holdsKeshbek`): xodim ovqatxonadan chiqariladi; birlashtirilgan taklif qatori esa avval balansini va do'stlarini uni qabul qilgan hisobga o'tkazadi, keyin o'chiriladi (pastda, «Keshbek yozuvlari», A). Ovqatxonadan chiqarishda `User::retireFromStore`: mijoz roli; ovqatxona, filial, xodim kodi, taklif tokeni, PIN yo'q; barcha sessiyalar (Sanctum, refresh, push tokenlar) bekor qilinadi — qolgan qurilma tokeni bilan mijoz sifatida kirib bo'lmaydi; balans saqlanadi. Tekshiruv va o'chirish/nofaol qilish bitta tranzaksiyada, `users` qatori(lar)i avval qulflanadi (`lockForUpdate`, id tartibida); ovqatxona qatori qulflanmaydi, shuning uchun bonus berishning «ovqatxona → users» tartibi buzilmaydi.
- Komissiya hisoblari (`CommissionStats`, 50% chegirma, qaytarishdagi komissiya qaytarish `LedgerService::reverseDelivery`, `hasCommission`) faqat `commission` turini o'qiydi — `referral_bonus` ularga kirmaydi; eski izohli `commission` yozuvlari avvalgidek chiqarib tashlanadi.
- Admin mijoz kartasi (`referral_bonus`), keshbek tarixi va «bir marta» tekshiruvi ikkala shaklni o'qiydi (`LedgerService::referralRewardedNet`, `whereReferralRewardOf` / `whereAnyReferralReward`).

**Eski yozuvlar.** O'zgartirilmaydi: ovqatxonadan haqiqatan olingan. Ular — `type = 'commission'` va izohi `Referral cashback reward cost for referred user #…`; har taklif qilingan mijozga ko'pi bilan bitta (lekin 3-qarordan oldingi kodda ham har mijozga bir marta edi). Soni — taklif bilan kelib birinchi yetkazilgan buyurtmasi 50 000 dan katta bo'lgan mijozlar soni, ko'pi bilan `SELECT count(*) FROM users WHERE referred_by IS NOT NULL`. Topish (faqat o'qiydi):

```sql
SELECT store_id, count(*) AS rows, sum(amount) AS charged
FROM store_transactions
WHERE type = 'commission' AND notes LIKE 'Referral cashback reward cost%'
GROUP BY store_id ORDER BY charged DESC;
```

Ularni ovqatxonaga qaytarish (masalan Moliya → tuzatish, ikki kishilik) — egasining qarori; kod buni o'zi qilmaydi.

**Platforma buyurtmada zarar ko'rmaydi (A qoidasi).** Komissiya = (buyurtma summasi − yetkazish haqi) × stavka (egasi qarori, 30.12.2026; undan oldingi buyurtmalarda haq ham ichida; `orders.commission_amount`, buyurtma paytida `CommissionPolicy::rateFor` bilan olingan: tarif rejasidagi kanal stavkasi — kuryer, o'z yetkazishi, olib ketish — yoki ovqatxonaning o'z `commission_rate` i; docs/BILLING.md «Komissiya»). Bonus faqat komissiya ≥ 5 000 bo'lsa beriladi: yetkazish haqisiz S summali buyurtmada stavka ≥ 5 000 / S (50 000 da ≥ 10%, 100 000 da ≥ 5%, 200 000 da ≥ 2,5%). Ya'ni 10% da taomning o'zi kamida 50 000 bo'lishi kerak: taom 45 000 + yetkazish 12 000 = 57 000 bonus bermaydi (Mini App'dagi taklif matni ham shunday: «yetkazish haqisiz kamida 50 000»); 0% kanal hech qachon bermaydi. Bunday buyurtma taklifni ishlatmaydi.

### 4-qaror: restoran o'z hisobidan qaytaradigan pul

**«Ovqatxona hisobidagi» buyurtma** (`StoreOwnRefund::isStoreOwned`): `payment_owner: STORE` va to'lov usuli naqd emas — pul ovqatxonaning o'z Click/Payme/Uzum/Paynet/Paylov hisobiga tushgan. Naqd buyurtmalar (POS buyurtmalari ham) bunga kirmaydi: naqd marketplace buyurtmasi — pastda, «Naqd pulni ovqatxona qaytaradi».

**Belgi.** RIZQIM pulni o'zi qaytara olmasa (Click/Payme/Uzum/Paynet — qaytarish faqat ovqatxona kabinetida; Paylov — RIZQIM'ning `payment/cancel` i butunlay bajarilmagan, `manual_refund_required`) yoki ovqatxona o'z kabinetida qaytargan bo'lsa (`store_refund_review`), qaytarish `refund_by: store_own_account` oladi, matni **«Pulni restoran o'z hisobidan qaytaradi»**:

| Qayerda | Maydon |
|---|---|
| Admin buyurtma kartasi | `refund_by`, `payments[].refund_by`, tarix izohida matn |
| Qaytarish so'rovi (admin) | `refund_by`, `execution.refund_by`, tasdiq xabari |
| Admin bekor qilish javobi | «Buyurtma bekor qilindi. Pulni restoran o'z hisobidan qaytaradi: ovqatxonaga xabar bering.» |
| Hamkor paneli buyurtma tafsiloti | `GET /staff/orders/{uuid}` → `refund_by` (uz/ru/en matn) |
| Mijoz (Mini App) | `GET /orders` → `refund {refund_by, returned}`; `returned: false` bo'lsa «Pulni restoran o'z hisobidan qaytaradi» |
| Mijozga Telegram / push | bekor qilish va qaytarish xabarida shu qator; push sarlavhasi «Pulni restoran qaytaradi» (pul qaytmaguncha «qaytarildi» yo'q) |

**Qaytarildi (review 5).** Har bir shunday to'lov qaytgan bo'lsa — provayderning bekor qilishi kelgan (`refunded` /
`cancelled`: Payme, Paylov) yoki xodim qo'lda belgilagan (quyida) — qaytarish **tugagan**: admin kartasida
`refund_returned: true` (`payments[].refund_returned`), hamkor paneli tafsilotida `refund_returned: true` va matn
**«Pulni restoran o'z hisobidan qaytardi»** (qaytarish ko'rsatmasi emas: qaytarib bo'lgan ovqatxonaga yana «qaytaring»
deyilmaydi — ikki marta qaytarish xavfi), Mini App'da `refund.returned: true` («Qaytarildi»).

**«Restoran pulni qaytardi» (bitta xodim).** Click, Uzum, Paynet (va `manual_refund_required` dan keyingi Paylov)
qaytarish tasdig'ini yubormaydi — mijoz abadiy «Qaytarilmoqda» ko'rardi. `POST /admin/orders/{uuid}/store-own-refund/returned`
(`orders.refund_approve`, step-up, `reason`, Idempotency-Key; jurnal `admin.orders.store_own_refund.returned`: kim,
qachon, qaysi to'lovlar): ovqatxona pulni qaytarganini (chek, kabinet) tekshirgan xodim belgilaydi. To'lovga
`payload.refunded_manually_by` / `_at` / `_covers` yoziladi (to'lovning `status` i provayder aytganicha qoladi — bu
provayder tasdig'i emas), mijozda «qaytarildi», kartadagi ko'rsatmalar tozalanadi. Ledger va komissiyaga **tegmaydi**
(ularni ikki kishilik oqim hal qilgan). Qayta bosish hech narsani o'zgartirmaydi (200). RIZQIM
hisobiga tushgan pul ham shunday belgilanadi («RIZQIM pulni qaytardi», `refund_by: null`): avval kabinetda qaytaring, keyin
belgilang. Belgilangan pul qayta so'ralmaydi va hisobni o'chirishni ushlab turmaydi. Rad etiladi: kassa (POS) buyurtmasi
(422 `not_store_own_refund`), pulini kassa olgan onlayn buyurtma (422 `till_money`: xabarda summa va ovqatxona kassada nima bosishi)
va qaytarishi hal qilinmagan buyurtma (422 `no_approved_refund`: tasdiqlangan so'rov
ulushi yoki bekor qilingan/qaytarilgan buyurtmadagi `manual_refund_required` yo'q). Ovqatxona tomonida bunday tugma
**yo'q** (ovqatxona mijozga «qaytardim» deya olmasin); naqd pul — bundan mustasno (pastda). Admin buyurtma kartasida «Restoran pulni qaytardi» tugmasi
(`actions.can_mark_store_refunded`).

**Naqd pulni ovqatxona qaytaradi (L to'lqini, egasining qarori).** Marketplace'dagi naqd buyurtma puli ovqatxona kassasida,
shuning uchun uni RIZQIM emas, ovqatxona qaytaradi: `refund_by: store_cash`, «Pulni restoran naqd qaytaradi». Tasdiqlanganda
ovqatxona (buyurtmalar chati, menejerlar, hamkor ilovasi) va mijoz xabar oladi. Pul ochiq smenadan beriladi: kassada
**Smena → «Mijozga qaytariladigan pul»** (`order_refund` toifali chiqim, buyurtma raqami bilan; X va Z da ko'rinadi).
Kassasi yo'q filial (ochiq smena yo'q va oxirgi 7 kunda smena ochilmagan) panelda **«Pul qaytarildi»** ni bosadi. Ikkalasi ham
bo'lmasa, RIZQIM xodimi kartada «Restoran pulni qaytardi» deb belgilaydi. Summa bir marta yoziladi; komissiya va hisob-kitob
tasdiqda bir marta o'zgargan. **Kassada to'langan** onlayn olib ketish buyurtmasining puli esa faqat kassadan, schyotidan qaytadi: RIZQIM
qaytarish so'rovini ochmaydi, tasdiqlamaydi va qo'lda belgilamaydi («Bu buyurtmaning puli kassada olingan: uni ovqatxona kassadan
qaytaradi.»); eski ochiq so'rovni rad eting. Bekor qilinganidan keyin u kassa qaytarguncha «Bugun» da turadi. Internetsiz kassa bu ro'yxatni ko'rmaydi, qolgan ishini davom ettiradi.

**Komissiya faqat ikki kishilik tekshiruvdan keyin qaytadi** (yetkazilgan buyurtma, 50 000 / komissiya 5 000 misolida — testlar `StoreOwnAccountRefundTest`):

| Yo'l | Bugun | Natija |
|---|---|---|
| `OrderStatusService::refund` bitta xodim (superadmin, tinker) | ilgari komissiyani darhol qaytarardi | 422 `two_person_check`, qarz 5 000 qoladi |
| Admin «holatni tuzatish» → `refunded` | 422 `use_refund_request` | o'zgarmagan |
| Admin «bekor qilish» yetkazilgan buyurtmada | 422 (holat bekor qilinmaydi) | o'zgarmagan |
| Ovqatxona/xodim (`/staff/orders/{uuid}/status`, `/orders/{uuid}/status`, Telegram tugmalari) | `refunded` qabul qilinmaydi, OrderPolicy rad etadi | o'zgarmagan |
| Qaytarish so'rovi, to'liq | ikki kishi | birinchi xodim so'raydi — qarz 5 000; o'zi tasdiqlay olmaydi (403 `four_eyes`); boshqa xodim tasdiqlaydi — 0, bitta reversal; takror tasdiq hech narsa qilmaydi |
| Qaytarish so'rovi, qisman (20 000) | ikki kishi | tasdiqdan keyin 3 000 (5 000 × 20/50 qaytdi, `deliveryShareOf`), qolgan 30 000 — 0; har so'rov bir marta |
| Restoran kassasidan qaytarish (Payme `CancelTransaction`, Paylov tasdiqlangan `transaction.cancel`) | taklif + boshqa xodim | taklifdan keyin 5 000, tasdiqdan keyin 0; rad etish — 5 000 qoladi |
| Paylov: RIZQIM so'ragan qaytarishning tasdig'i (`payment/cancel` javobi yoki webhook) | so'rov tasdiqlangandan keyin keladi | butun buyurtma uchun so'rov: buyurtma allaqachon `refunded`, yangi qaytarish yo'q. Buyurtmaning **bir qismi** uchun tasdiqlangan so'rov (`payload.paylov.refund.reason: refund_request_<id>`, `execution.mode` ≠ `order_refunded`; masalan Paylov 30 000 + Payme 20 000): faqat to'lov `refunded` bo'ladi, buyurtma `delivered` qoladi, komissiya o'zgarmaydi (o'z ulushi tasdiqda qaytgan) — review 4, `PaylovPayments::applyCancel` |
| `SettlementRecoveryService` qayta urinishi | tasdiqlangan qismlarni qaytaradi | o'zgarmagan (har biri ikki kishi tasdiqlagan) |
| Moliya tuzatishlari (`/admin/finance/adjustments`) | o'z ikki kishilik tasdig'i bor | o'zgarmagan, buyurtma komissiyasi emas |

`OrderStatusService` nomlangan tekshiruvni (`refund_request:<id>`, `store_refund_review`) qulf ostida tekshiradi: so'rov shu buyurtmaniki va kutilmoqda, so'ragan/taklif qilgan — boshqa odam. So'ragan xodimning akkaunti o'chirilgan bo'lsa (`requested_by` NULL) bu «boshqa odam» emas: 422 `requester_missing` — «… So'rovni rad eting va yangi qaytarish so'rovini yarating» (to'liq va qisman so'rov ham). Tizim (aktyorsiz) faqat provayder tasdiqlagan qaytarishni (`refunded_by_provider`) o'tkazadi: Paylov'da RIZQIM o'zi so'ragan `payment/cancel` (u esa tasdiqlangan qaytarish so'rovidan keladi); ovqatxonaning o'z kabinetidagi qaytarishlar avvalgidek tekshiruvga tushadi.

**Yetkazilmagan buyurtma.** Ovqatxona hisobiga to'langan buyurtma bekor qilinsa komissiya yozilmagan bo'ladi (yetkazishda yoziladi) — faqat belgi qo'yiladi; Paylov'ni RIZQIM o'zi qaytaradi (belgi faqat u bajarilmasa).

**O'zgarmaganlar.** Platforma yig'gan buyurtmalar (`payment_owner: PLATFORM`) qaytarishi, naqd buyurtma qaytarishi, Payme/Paylov kabinet qaytarishini ushlab turish (29–30-bo'limlar).

### Keshbek yozuvlari (egasining A, B, C qarorlari)

**A: taklif qatori birlashtirilganda balans ko'chiriladi.** Qabul qilinmagan xodim taklifi qatori (`temp_…`) uni qabul
qilgan mavjud hisobga birlashtirilganda (bot `/start invite_…` yoki Mini App `start_param`, `User::mergeInviteInto`)
qatorda keshbek bo'lsa, u endi muzlab qolmaydi: balans (qarz — manfiy — ham) hisobga o'tkaziladi, qator 0 bo'ladi va
`keshbek_transfers` jadvaliga yozuv qo'shiladi (`from_user_id` — taklif qatori, `to_user_id` — hisob, `amount`,
`reason: invite_merge`, `moved_friend_ids`). Qatorni taklif qiluvchi deb ko'rsatgan do'stlar endi hisobni ko'rsatadi
(kelgusi bonuslar kira oladigan qatorga tushadi). Istisnolar: do'stning o'zi shu hisob bo'lsa — `referred_by` NULL
(o'zini o'zi taklif qilish yo'q); review L5: hisobni o'zi taklif qilgan do'st F bo'lsa (hisobning `referred_by` = F) —
F ning `referred_by` i ham NULL (ikki kishilik aylana yo'q), hisob F ni saqlaydi.

**Hisobning o'z buyurtmasi uchun bonus (review M2).** Hisob A ning o'zini taklif qatori P taklif qilgan bo'lsa va A ning
o'z buyurtmasi P ga hali turgan bonus bergan bo'lsa, birlashtirishda avval shu bonus odatdagi qaytarib olish bilan
qaytariladi (`LedgerService::clawBackReferralReward`: P dan −5 000, o'sha buyurtmada −5 000 lik `referral_bonus` yozuvi,
izoh `Referral bonus taken back for referred user #A: order #…, its referrer's invite row merged into this customer`) —
keshbek hisoboti (`clawed_back`), oylik hisobot va oylik chegara uni boshqa qaytarib olish kabi sanaydi —, so'ng qolgan
balans ko'chiriladi. Aks holda A o'z buyurtmasi uchun bonusni olib qolardi va `referred_by` tozalangani uchun keyingi
to'liq qaytarish uni hech qachon qaytarib ololmasdi. Raqamlar (`InviteMergeKeshbekTransferTest`): A ni P taklif qilgan;
A ning 60 000 lik buyurtmasi P ga 5 000 berdi → birlashtirish: P ning 0 qoldig'i (ko'chadigan narsa yo'q, o'tkazma
yozuvi yo'q), A balansi **0** (5 000 emas), bitta +5 000 va bitta −5 000 yozuv, hisobot `difference` 0; keyin buyurtma
to'liq qaytarilsa hech narsa o'zgarmaydi, ikkinchi marta qaytarib olinmaydi. P ning boshqa do'stlari bergan bonuslar
avvalgidek A ga ko'chadi.

**Qator o'chiriladimi.** Shundan keyin qator, tarixi bo'lmasa, o'chiriladi. Tarixi bo'lsa (`User::hasHistory` — xodimni
o'chirishdagi bir xil tekshiruv: istalgan ovqatxonadagi o'z buyurtmasi — `orders.user_id` ON DELETE CASCADE, buyurtmalar
u bilan o'chib ketardi —, shikoyat, baho, audit, yetkazish, ish sessiyasi, choy puli, kassa yozuvlari yoki hali keshbek)
— o'chirilmaydi, `retireFromStore` bilan nofaol qilinadi (mijoz roli, ovqatxona, taklif tokeni, PIN, sessiyalar yo'q).

Hammasi bitta tranzaksiyada. Qulflar tartibi: avval (M2 holatida) A ning bonusli buyurtmalari ovqatxonalari
(`Store::ledgerLock`, id tartibida), so'ng o'zgaradigan har `users` qatori (ikkala qator va do'stlar) bitta so'rovda id
tartibida — bonus berish va qaytarib olishdagi «ovqatxona → mijoz va taklif qiluvchi» tartibi. Qulflar ostida hammasi
qayta o'qiladi; ovqatxonalar o'qilgandan keyin, `users` qulflaridan oldin commit qilingan bonus oldindan qulflanmagan
ovqatxonani ko'rsatsa, urinish hech narsa yozmay tugaydi va birlashtirish boshidan boshlanadi (ko'pi bilan 3 marta,
`User::mergeInviteAttempt`) — ovqatxona hech qachon `users` qatorlaridan keyin qulflanmaydi. Do'stining bonusi aynan shu paytda berilayotgan bo'lsa, u qulfni kutadi, so'ng taklif qiluvchi
o'zgarganini ko'rib bermaydi — bonusni do'stning keyingi buyurtmasi yangi taklif qiluvchiga beradi (yetkazilishdan oldin
to'langan buyurtmani C qidiruvi bermaydi). Do'stning keyin qaytarilgan buyurtmasi bonusi yangi hisobdan qaytarib olinadi
(pul ham o'sha yerda). Keshbek hisobotida `transferred` («Taklif hisobidan ko'chirilgan»): bir qatordan chiqib boshqasiga
kiradi, platforma bo'yicha 0 — `movement` ga kirmaydi, `difference` 0 qoladi. Mijoz kartasida «Taklif hisobidan
ko'chirildi» (`kind: transfer`); birlashtirishda qaytarib olingan bonus — «Taklif hisobi birlashtirilgani uchun bonus
qaytarib olindi» (buyurtma qaytarilgani deb emas); ko'chgan do'stlarning o'tkazmadan oldingi bonuslari taklif qatoriga tushgan va o'tkazma
ichida — qayta ko'rsatilmaydi, ro'yxat balansga mos keladi. `InviteMergeKeshbekTransferTest`,
`InvitePlaceholderKeshbekTest`.

**Migratsiya `2026_12_12_100000_create_keshbek_transfers_table`** (nega kerak: keshbek ledger'i yo'q;
`store_transactions` yozuvi ovqatxona va buyurtmaga bog'liq, o'tkazma esa ikkalasiga ham emas; `audit_logs` oylarga
bo'lingan va eski oylari arxivlanib o'chiriladi — 20-bo'lim —, hisobot esa barcha davr harakatlarini o'qiydi). Yangi bo'sh
jadval: mavjud jadvallarni bloklamaydi (faqat `users` ga tashqi kalit — bir lahzalik). `store_id` yo'q — RLS ostida emas;
RevisionMap: `NONE`. Faqat qo'shiladi (`KeshbekTransfer` o'zgartirish va o'chirishni rad etadi). Kesh/Redis'ga
tegilmaydi. Qaytarish: `php artisan migrate:rollback --step=1` jadvalni o'chiradi — o'tkazmalar yozuvi yo'qoladi (balanslar
joyida qoladi, `difference` 0 qoladi, faqat `transferred` va kartadagi yozuv yo'qoladi).

**B: yozuvsiz eski keshbek buyurtmasi qaytarilganda yozuv yaratiladi.** Keshbek to'lovi yozuvi **umuman yo'q** (hech
qanday holatda; review L4: `paid` bo'lmagan — masalan, allaqachon qaytarilgan — yozuvi bor buyurtmaga hech narsa
qaytarilmaydi va yozuv yaratilmaydi, ikki marta berilmaydi) eski keshbek buyurtmasi (o'sha davr kodi balansni yechib, hech narsa yozmagan) bekor qilinsa yoki qaytarilsa,
`OrderStatusService::refundKeshbek` avvalgidek to'liq summani balansga qaytaradi va shu tranzaksiyada yo'q yozuvni
yaratadi: keshbek to'lovi, `refunded`, summa = jami, `payload`: `refunded_to_balance`, `refunded_at` (offset bilan),
`backfilled_without_debit_record: true`, `debited_at` (buyurtma berilgan vaqt). Hisobot uni `spent` da `debited_at`
bo'yicha, `returned` da `refunded_at` bo'yicha sanaydi. Raqamlar (`KeshbekLiabilityReportTest`): avgustda 50 000 yozilgan
balans; 15 oktyabrda 50 000 lik eski buyurtma yozuvsiz yechildi → `live` 0, `expected_now` 50 000, farq **−50 000**,
`keshbek_orders_without_payment` 1; 10 noyabrda qaytarildi → balans 50 000, oktyabr: `spent` 1 ta / 50 000, `returned` 0,
`movement` −50 000, `after_period` +50 000, farq **0**; noyabr: `returned` 1 ta / 50 000; `keshbek_orders_without_payment`
0. Yechish o'tgan oyga tushsa, o'sha oyning hisoboti ham o'zgaradi (haqiqatda o'sha oyda yechilgan). Bu o'zgarishdan oldin
qaytarilgan bunday buyurtmalar (hech narsa yozilmagan, farqi 0) `keshbek_orders_without_payment` da qoladi. Migratsiya
kerak emas (mavjud `payments` ustunlari).

**C: yo'qolgan bonusni qidirish** — yuqorida, «Qachon beriladi» dan keyin.

## 32. Maxfiylik so'rovlari: statistikani o'chirish

Mijoz (yoki uning nomidan kimdir) Mini App'dagi foydalanish statistikasini o'chirishni so'rasa (maxfiylik siyosati,
"Huquqlaringiz"; so'rov siyosatdagi aloqa e-pochtasi yoki Telegram orqali keladi):

1. **Shaxsni tasdiqlang.** So'rov hisobga bog'langan Telegram yoki telefon raqamidan kelganini tekshiring (siyosatdagi
   tartib). Boshqa raqamdan kelsa, hisob egasidan tasdiq so'rang.
2. **Hisobni toping.** Boshqaruv markazi → Mijozlar va yordam → Foydalanuvchilar (ism yoki to'liq telefon), kartani oching.
   "Foydalanish statistikasi" blokida saqlangan yozuvlar soni ko'rinadi.
3. **O'chiring.** "Statistikasini o'chirish" (ruxsat `support.manage`, yangi 2FA kodi), sababga so'rov qanday kelganini
   yozing (masalan, "Telegram orqali so'radi, 26.11.2026"). Javobda nechta yozuv o'chgani chiqadi; jurnalda
   `admin.users.analytics_forgotten` (kim, qaysi hisob, soni, sabab). Bosish takrorlansa ikki marta bajarilmaydi
   (Idempotency-Key).
   Panelga kira olmasangiz, serverda: `docker compose exec -u www-data backend php artisan analytics:forget-user <users.id>
   --reason="..."` — xuddi shu o'chirish, sonini chiqaradi, jurnalda `cli_analytics_forgotten`.
4. **Javob bering.** Mijozga yozuvlar o'chirilganini va zaxiralar haqidagi izohni (pastda) qonunchilikdagi muddatda
   yozing.

**Nima o'chadi.** Shu hisobning `analytics_events` yozuvlari, hamma oylarda (`App\Domain\Analytics\AnalyticsErasure`); bundan
tashqari shu hisobning ilova xatolari namunalari odamdan uziladi (`client_error_reports.user_id`/`store_id` → `NULL`,
34-bo'lim; jurnalda `client_error_reports_unlinked`).
T3 (4-qadam): shu bilan birga hisobning **atributsiyasi** ham o'chadi — `user_attributions` qatori (qaysi kampaniya,
restoran havolasi yoki do'st orqali kelgani), shu Telegram id uchun botda saqlangan `pending_attributions` qatori va
keshdagi kirish belgisi (`analytics:launch:<id>`). Javobdagi va kartadagi son shu qatorlarni ham o'z ichiga oladi.
`users.referred_by` (do'st taklifi bonusi qoidasi) statistika emas va o'zgarmaydi.
T4 (13-qadam): atributsiyaning tungi jamlanmadagi **nusxasi** ham shu zahoti tozalanadi — `platform_customer_stats`
qatorida `campaign_id` va `attributed_store_id` → `NULL`, `acquisition` → 0 (organik); javobdagi va kartadagi son bu
qatorni ham sanaydi (nusxa bo'lsa). Shu qatordagi buyurtma jamlari (soni, summasi) va `store_customer_stats` qatorlari
**qoladi**: ular buyurtmalarning yig'indisi, buyurtmalar bilan bir asosda saqlanadi (o'chirilsa ham shu kecha
buyurtmalardan qayta tuziladi; 39-bo'lim). Keyingi tungi hisob bu odamni organik deb yozadi; kogorta jadvalidagi
kampaniya segmenti joriy va o'tgan oy uchun shu kecha, eski oylar uchun yakshanbadagi to'liq hisobda yangilanadi.
Buyurtmalar, to'lovlar, cheklar, keshbek, harakatlar jurnali va shaxssiz kunlik raqamlar (keyingi qadamlardagi
`analytics_funnel_daily` kabi) o'zgarmaydi — ular boshqa asos bilan saqlanadi (siyosat 6-bo'lim). O'chirish statistika
yig'ishni to'xtatmaydi: mijoz Mini App'dan foydalanishda davom etsa, yangi yozuvlar yana paydo bo'ladi (to'liq to'xtatish
uchun hisobni o'chirish so'rovi kerak).

**Zaxiralar.** O'chirilgan yozuvlar zaxira nusxalarda o'z muddati tugaguncha qoladi va ulardan alohida o'chirilmaydi:
uzluksiz zaxira (PITR, 17-bo'lim) — serverda ~14 kun, S3 da ~28 kun; kunlik `pg_dump` (4-bo'lim) — `BACKUP_RETENTION_DAYS`
(14) kun va S3 dagi saqlash muddati (statistika ma'lumotini dump'dan chiqarib tashlash maxfiylik siyosati tarmog'ida
alohida). Bazani vaqtga qaytarib tiklasangiz (18-bo'lim), tiklangan nuqtadan keyin qilingan o'chirishlar qaytib keladi:
tiklashdan keyin jurnaldan `admin.users.analytics_forgotten` va `cli_analytics_forgotten` yozuvlarini topib, shu
hisoblar uchun o'chirishni qaytadan bajaring. Mijozga javobda yozing: "zaxira nusxalarda yozuvlar ko'pi bilan 28 kun
qolishi va keyin avtomatik o'chirilishi mumkin".

**Muddat bo'yicha.** Batafsil yozuvlar baribir 3 oydan keyin o'zi o'chadi (20-bo'lim, `ANALYTICS_EVENTS_MONTHS`).


## 33. Egalarning kechki Telegram hisoboti (H to'lqini)

Dizayn: [H_DESIGN.md](H_DESIGN.md). Har do'konning egalariga (standart) har kuni 23:30 da (do'kon vaqti) kunlik hisobot boradi.
Hisobot kassa yo'lidan tashqarida quriladi va yuboriladi: u yiqilsa ham sotuv, smena yopish va chek ishlayveradi — xato faqat
`owner_report_runs` qatorida va logda qoladi.

**`reports` navbati ishchisi.** Hisobotni `reports` navbati ishchisi yuboradi — `docker compose` dagi `queue-reports` xizmati
(`--queue=reports`, vazifa vaqt chegarasi 120 s). U ishlamasa hisobotlar to'planadi (`/health` da `reports_backlog` o'sadi va `reports_oldest_age_seconds` 30 daqiqadan oshgach `degraded`; 45.5), eski
CSV hisobotlar ham shu navbatda. Yangi xizmat kerak emas; faqat `queue-reports` ishlab turishi shart. S to'lqinidan
tannarx va ombor hisobi (sweep) bu navbatda emas: u o'z navbatida (`sweep`, `queue-sweep` xizmati, 45-bo'lim), shuning
uchun kechki hisobotlar to'lqini sweep'ni kuttirmaydi. Hisobotlar avvalgidek soniyasiga 5 ta
(`REPORTS_DAILY_RATE_PER_SECOND`) tarqatiladi.

**Buyruqlar** (ikkalasi `scheduler` da, qo'lda ishga tushirish xavfsiz — takror yuborilmaydi):
- `php artisan reports:dispatch-daily` — har daqiqa: vaqti kelgan (`next_due_at <= now`) do'konlarga `owner_report_runs` qatorini
  ochadi (noyob `(store_id, business_date)`: bir kunga bitta) va `SendOwnerDailyReport` ni `reports` navbatiga, sekundiga
  `rate_per_second` tezlikda qo'yadi. Shuningdek: 2 kundan oshib o'tib ketgan kunni `missed` qiladi; `pending` bo'lib 30 daqiqadan
  ortiq turib qolgan qatorni (navbat yo'qotgan) qayta navbatga qo'yadi (ketib bo'lgan xabar qayta yuborilmaydi); ertangi
  kuni (`correction_after_minutes`) yuborilgan hisobotga kech kelgan cheklar uchun bitta tuzatish xabarini qo'yadi (`correction_due_at`).
- `php artisan reports:ensure-settings` — soatda bir: sozlamasi yo'q faol do'konlarga standart sozlama ochadi (yoqiq, 23:30,
  `owners`).
- Eski qatorlar (`owner_report_runs`) 400 kundan keyin kunlik `model:prune` bilan o'chadi (`OwnerReportRun::KEEP_DAYS`).

**`config/reports.php`** (`daily.*`):
| Kalit | Standart | Ma'nosi |
|---|---|---|
| `default_send_time` | `23:30` | Sozlamasi yo'q do'kon uchun yuborish vaqti |
| `default_recipients` | `owners` | `owners` (egalarning shaxsiy chati) yoki `store_chat` (do'kon guruhi) |
| `rate_per_second` | 5 (`REPORTS_DAILY_RATE_PER_SECOND`) | Sekundiga nechta hisobot; Telegram ~30/s, buyurtma xabarlari bilan bo'lishiladi |
| `batch`, `max_per_run` | 500, 5000 (`REPORTS_DAILY_MAX_PER_RUN`) | Bitta so'rovda va bitta ishga tushishda olinadigan do'konlar; qolgani keyingi daqiqada |
| `max_late_days` | 2 | Bundan eski kun yuborilmaydi (`missed`) |
| `requeue_pending_after_minutes` | 30 | `pending` shuncha turib qolsa qayta navbatga qo'yiladi |
| `retry_after_error_minutes` | 10 | Dispatch xato bergan do'kon shuncha keyin qayta olinadi |
| `correction_after_minutes` | 60 | Tuzatish xabari keyingi biznes kunning shuncha daqiqasida tekshiriladi |
| `statement_timeout_ms` | 10000 | Hisobot o'qish so'rovlarining chegarasi |
| `reasons_seconds` | 20 | Xabar kun sabablarini ("Kechagi kun") va ulardan oldingi tannarx hisobini jami shuncha soniya kutadi; ulgurmasa sabablarsiz ketadi (logda «The day could not be explained») |
| `profit_min_coverage_percent` | 50 | A1: foyda xabarida qamrov shundan past bo'lsa foyda raqami ko'rsatilmaydi, «qamrov past» deyiladi |

**Foyda xabari (A1, tannarx kartasi).** `owner_report_settings.include_profit` — **sukut bo'yicha o'chiq**. Egasi paneldagi
«Kunlik hisobot Telegramga» kartasida «Foyda xabarini ham yuborish» ni yoqadi (yoqish uchun `costs.view` yoki `costs.manage`
kerak, aks holda 403 `costs_permission_required`; o'zgarish `reports.daily_settings.updated` auditiga yoziladi). Yoqilganda
hisobotdan keyin alohida xabar boradi: kunning yozilgan foydasi (hamma taomning tannarxi ma'lum bo'lmasa «Taxminiy foyda» va sotuvning necha foizi bo'yicha ekani) va food cost %. U **faqat shaxsiy chatga**
boradi: egalarga va (egasi qarori, 23.12.2026) `costs.view` yoki `costs.manage` huquqi berilgan **menejerlarga** — hisobot do'kon
guruhiga (`store_chat`) yuborilsa ham guruhga hech qachon bormaydi. Menejer oladi, agar: shu do'kon menejeri bo'lsa, bloklanmagan
bo'lsa, Telegrami ulangan bo'lsa va rolida tannarx huquqi bo'lsa (sukut bo'yicha yo'q; egasi «Rollar va huquqlar» da beradi,
huquq olib qo'yilsa keyingi xabardan boshlab bormaydi). Filialga biriktirilmagan menejer egalar oladigan xabarni oladi;
**filialga biriktirilgan menejer faqat o'z filialining** raqamlarini oladi (xabarda filial nomi yoziladi; `/owner/reports/profit`
unga ko'rsatadigani bilan bir xil), hisobot filiallari (`branch_ids`) orasida uning filiali bo'lmasa yoki filialda savdo
bo'lmasa — hech narsa. Kassir, ofitsiant, oshpaz, kuryer va boshqa rollar hech qachon olmaydi (huquq yozuvi bo'lsa ham).
Kunlik hisobotning o'zi menejerlarga bormaydi; sinov yuborish (`/daily-settings/test`) ham shu qoidaga amal qiladi. Retsepti
yo'q do'kon yoki savdosiz kun uchun xabar yo'q. Yuborishdan oldin ishchi shu do'kon uchun `costing:sweep` ishini o'zi bajaradi
(kunning oxirgi sotuvlari ham tannarxlansin). Xabar qo'shimcha: u yetib bormasa hisobot holati (`sent`) o'zgarmaydi, faqat logga
yoziladi («Daily profit note not delivered»); ketgan xabar `owner_report_runs.totals.delivered.profit` da saqlanadi va qayta
yuborilmaydi. Tuzatish xabarida foyda yo'q.

**Kesh umumiy bo'lishi shart (Redis).** Har hisobot qatori uchun ishchi `Cache::lock("owner-report-run:...")` oladi: bir qator ikki
marta navbatga tushsa ham, bitta ishchi yuboradi. Bu faqat kesh barcha ishchilar uchun **umumiy** bo'lsa ishlaydi: productionda
`CACHE_STORE=redis` (`.env.example` dagidek). `file` yoki `array` keshda qulf ishchilar orasida ko'rinmaydi va ikki ishchi bir
hisobotni ikki marta yuborishi mumkin. Qulf o'lgan ishchida o'zi tugaydi (`timeout + 30` s).

**Holatlar.** `owner_report_runs.status`: `pending` (navbatda), `sent`, `failed` (Telegram rad etdi: bot bloklangan, guruh o'chgan; sozlamada
`last_error`: `chat_unreachable` — egasi qayta bog'laydi, `telegram_failed` — bizniki), `skipped_empty` / `skipped_no_chat` /
`skipped_paused` (obunasi qulflangan yoki faol bo'lmagan do'kon va egasiz chat — hisobot ketmaydi, bu xato emas), `missed`.
- **`unknown`** — ishchi javobni ko'rmay qoldi (vaqt tugadi, kutilmagan xato): hisobot yetib borgan bo'lishi mumkin, shuning
  uchun **o'zi qayta yuborilmaydi**. `error` ustunida xato matni, ishchi yo'qolgan bo'lsa `worker_lost`.
- **Qayta yuborish.** Egasi panelda (yoki API orqali) `POST /owner/reports/daily-settings/test` ni `date` bilan chaqiradi
  (ko'pi bilan 7 kun oldin): hisobot hozir yuboriladi, `owner_report_runs` ga tegmaydi. Do'kon faol emas yoki obunasi
  qulflangan bo'lsa 422 `paused`.
- Monitoring: Qoidalar → «Kunlik hisobot yuborilmayapti» (`owner_reports`): soat ichida 3 tadan ko'p `failed`/`unknown`, yoki yoqiq
  sozlamaning `next_due_at` i 15 daqiqadan ortiq kechikkan bo'lsa ogohlantiradi. Kechikish — odatda `scheduler` yoki `queue-reports`
  to'xtagan. Boshqaruv markazi do'kon kartasida `daily_report` (oxirgi hisobot vaqti va holati).

## 34. Ilova xatolari (P to'lqini, 6-qadam)

**Nima.** Hamkor paneli, boshqaruv markazi, Mini App va kassa ilovalari o'z xatolarini `POST /api/v1/client-errors` va
`POST /api/v1/pos/client-errors` ga yuboradi (docs/API.md "Ilova xatolari"). Ko'rish: boshqaruv markazi → Monitoring →
"Ilova xatolari" (`monitoring.view`; hal qilish va jim qilish — `monitoring.manage`). Sotuv, to'lov, chek va smena
yo'llariga hech qanday aloqasi yo'q: alohida jadvallar, alohida limitlar, navbat ishlatilmaydi.

**Saqlash muddatlari.**

| Nima | Qancha | Kim o'chiradi |
|---|---|---|
| Namunalar (`client_error_reports`: stack, yo'l, kontekst) | 2 oy (`CLIENT_ERRORS_MONTHS`), arxivsiz | `db:partitions:archive` (03:40), oylik bo'lak butunlay o'chadi (20-bo'lim) |
| "Hal qilindi" guruh (`client_error_groups`) | hal qilingandan 90 kun keyin | `model:prune` (har kuni) |
| Ochiq guruh, 90 kundan beri xabar kelmagan | o'chiriladi (namunalari allaqachon yo'q) | `model:prune` |
| "Jim" guruh | o'chirilmaydi (qaror saqlanadi, o'sha shovqin qayta ogohlantirmasin) | — |

Muddatlar `config/client_errors.php` da (`retention.resolved_days`, `retention.unseen_days`).

**Saqlash chegaralari** (`config/client_errors.php` → `limits`; oshgani tashlanadi, ilovaga baribir `202`): har guruhdan
soatiga 20 ta namuna (tokensiz xabarlardan alohida 3 ta), har ilovadan soatiga 500 ta namuna (tokensiz: alohida 100 ta);
yangi guruhlar soatiga: bitta foydalanuvchi 30, bitta kassa 30, bitta IP (IPv6 — /64) 10, butun toifa har ilovada 300 /
300 / 50 (kirgan / kassa / tokensiz — hisoblagichlar alohida, tokensiz shovqin boshqalarning byudjetini yemaydi); bitta
kassa kuniga 2000, bitta ovqatxona kuniga 10 000 xabar. Hisoblagichlar keshda (Redis); kesh tozalansa noldan boshlanadi.

**Server tomoni (nginx).** `POST /api/v1/client-errors` va `/api/v1/pos/client-errors` `backend/docker/nginx.conf` da o'z
`location`iga ega: tana ≤ 128 KB, `analytics` php-fpm puli va uning limitlari (14-bo'lim; zonalar statistika bilan
umumiy). Kassaning xato xabarlari `critical` pulga tushmaydi; pul band bo'lsa xabar yo'qoladi (`503`), savdoga ta'sir
qilmaydi. Log'da `"rizqim_analytics_*"` zonalari bo'yicha rad etishlar shu yo'llardan ham bo'lishi mumkin.

**Shaxsiy ma'lumot.** Har matn saqlashdan oldin tozalanadi (har qanday yozuvdagi telefon, token, Bearer, Telegram
initData/`@username`/`t.me`, `"name":"..."` juftliklari, e-mail, karta, so'rov parametrlari, jami 7+ raqamli sonlar;
`release`/`platform` faqat qat'iy ko'rinishda; `context` faqat ruxsat etilgan kalitlar — docs/API.md "Ilova xatolari");
IP va User-Agent saqlanmaydi; namunada odam faqat `user_id` bilan. Shunga qaramay xato matnida ism yoki manzil uchrasa
(server gap ichidagi ismni taniy olmaydi), guruhni "hal qilindi" qilish uni o'chirmaydi: `php artisan tinker` da
`DB::table('client_error_reports')->where('group_id', <id>)->delete()` va guruhni o'chiring, ilova jamoasiga xato
matnidan shaxsiy ma'lumotni olib tashlashni ayting.

**Maxfiylik so'rovi.** 32-bo'limdagi "statistikani o'chirish" (foydalanuvchi kartasidagi tugma va
`analytics:forget-user`) shu foydalanuvchining xato namunalarini ham **odamdan uzadi**: `client_error_reports.user_id` va
`store_id` `NULL` bo'ladi (`App\Domain\ClientErrors\ClientErrorErasure`; qatorning o'zi qoladi — matni saqlanishdan
oldin tozalangan; qisman indeks `client_error_reports_user_id_index`). Soni jurnalda: `client_error_reports_unlinked`
(`admin.users.analytics_forgotten`, `cli_analytics_forgotten`). Qo'lda `DELETE` kerak emas.

**Ogohlantirish `client_errors`** (Monitoring → Qoidalar → «Ilova xatolari ko'paydi», diqqat darajasi, har ilova alohida):
oxirgi 15 daqiqada bitta ilovadan 20 va undan ko'p xato xabari keldi **yoki** 5 va undan ko'p yangi xato paydo bo'ldi.
"Jim" guruhlar va **tokensiz yuborilgan xabarlar sanalmaydi** (ularni istalgan kishi yubora oladi): faqat kirgan
foydalanuvchi yoki kassa yuborgan xabarlar, "yangi xato" esa birinchi tokenli xabar kelgan paytdan (`confirmed_at`). Nima qilish: Monitoring → Ilova xatolari da shu ilovaning oxirgi guruhlarini oching, `last_release`
va `path` ga qarang; yangi versiyadan keyin boshlangan bo'lsa versiyani qaytaring yoki tuzatish chiqaring; ma'lum va zararsiz
xatoni "Jim" qiling. Xabarlar soni keshda (Redis) daqiqalik hisoblagichlarda turadi: Redis tozalansa oyna noldan boshlanadi.

**O'chirib qo'yish.** `CLIENT_ERRORS_ENABLED=0` (`backend/.env`, keyin `php artisan config:cache`): endpointlar `202`
qaytaradi, hech narsa yozilmaydi. Kod orqaga qaytarilsa-yu migratsiya qaytarilmasa, `client_error_reports` ni hech narsa
o'chirmaydi (`config/partitions.php` dagi yozuvi yo'qoladi): migratsiyalarni ham qaytaring
(`2026_12_21_100120_create_client_error_reports_table.php`, so'ng `2026_12_21_100110_create_client_error_groups_table.php`).

## 35. Davr akti va `statement_unbalanced` ogohlantirishi (T2)

Davr akti ([BILLING.md](BILLING.md), "Davr akti") ovqatxonaning hamyon va qarz yozuvlarini har so'rovda tekshiradi. Yozuvlar
o'zini isbotlamasa akt egaga **ko'rsatilmaydi** (409, raqamsiz), jamoaga esa:
- serverda `Log::error` (do'kon, davr, buzilgan tekshiruvlar);
- audit yozuvi `finance.statement_unbalanced` (bir do'konga soatiga ko'pi bilan bitta; ichida tekshiruv nomi va yozuv ID si,
  summa yo'q);
- Monitoring: Qoidalar → «Davr akti chiqmadi (ledger mos emas)» (`statement_unbalanced`, KRITIK): oxirgi 24 soatda (sozlanadi)
  shunday yozuv bo'lsa, har do'konga bitta ogohlantirish. **O'zi yopilishi**: oynada yangi rad etish qolmaganda ogohlantirish
  darrov yopilmaydi — avval do'kon ledger'i qayta tekshiriladi (butun tarix va rad etilgan davr; faqat o'qiydi, bir yurishda
  ko'pi bilan 20 do'kon). Hali buzilgan bo'lsa ogohlantirish ochiq qoladi (`still_broken`, `refusals: 0`); ledger o'zini
  isbotlagach yopiladi. Ya'ni aktni hech kim qayta ochmagani uchun kritik ogohlantirish yo'qolib qolmaydi.
- Audit yozuvi yozilmay qolsa (xato), soatlik "jimlik" kaliti o'chiriladi — keyingi rad etish yana yoziladi.

**Nima qilish kerak**
1. `docker compose exec app php artisan finance:statement-check --store=<ID>` — do'konni aktning o'z tekshiruvlari bilan
   o'tkazadi: (a) butun tarix bitta davr sifatida; (b) **har kalendar oy alohida**, do'kon vaqtida (`--months`, sukut bo'yicha
   yoqilgan; `--months=0` — faqat butun tarix; oxirgi yozuvdan ko'pi bilan 120 oy orqaga) — butun tarix yashiradigan, lekin
   ega oy so'raganda chiqadigan uzilishlar; (c) hech bir davr ko'rmaydigan narsalar: `balance_without_rows` (do'konda qoldiq
   bor, ledger'da birorta yozuv yo'q — hamyon va qarz alohida), `pre_ledger_balance` (birinchi yozuv noldan boshlanmagan),
   `null_created_at` (sanasiz yozuvlar), `created_at_backwards` (ID tartibida sanasi orqaga ketgan yozuvlar). Har topilma
   do'kon ID si, hisob (`wallet`/`debt`), turi (`kind`), oy va yozuv ID si bilan chiqadi. **Faqat o'qiydi**: yozuv, qoldiq,
   audit yoki ogohlantirish yozmaydi; ish vaqtida ham xavfsiz; do'konlar bittalab (200 tadan o'qib) tekshiriladi. `--store`
   siz — hamma do'konlar (o'chirilganlari ham); `--json` — skriptlar uchun. Chiqish kodi: 0 — hammasi joyida, 1 — muammo bor.
2. Boshqaruv markazi → Moliya → ovqatxona kartasi → akt: `diagnostics` da o'sha ma'lumot.
3. Tekshiruv nomiga qarab: `chain` — yozuvning `balance_before` i oldingi yozuvning `balance_after` iga teng emas (yozuv qo'lda
   o'zgartirilgan/o'chirilgan yoki ikki yozuv tartibi almashgan); `live_balance` — `stores` dagi qoldiq oxirgi yozuvnikiga teng
   emas (qoldiq ledger'siz o'zgartirilgan); `partition` — akt tanimaydigan turdagi yozuv (yangi tur kodda qo'shilgan, aktga
   qo'shilmagan — dasturchiga); `amount` — yozuv summasi qoldiq o'zgarishiga teng emas; `netting_mirror` — pul yechishda
   hamyondan ushlangan summa qarzdan kamaygan summaga teng emas; `pre_ledger_balance` — hisobning birinchi yozuvi noldan
   boshlanmagan (qoldiq ledger paydo bo'lishidan oldin qo'lda qo'yilgan); `chronology` — yozuv o'z o'rnidan 5 daqiqadan ko'p
   uzoq sanalgan yoki sanasi yo'q; `balance`, `net` — arifmetika (dasturchiga).
4. **Nima tuzaladi, nima tuzalmaydi.** `live_balance` (qoldiq oxirgi yozuvga teng emas) — Moliya → Qo'lda tuzatish bilan
   (ikki kishilik tasdiq qoidalari bilan) yopiladi: tuzatish yozuvi qoldiqni emas, farqni kiritadi, shuning uchun avval
   sababini toping. **Tarix ichidagi** uzilish (`chain`, `amount`, `pre_ledger_balance`, `chronology`, `partition`) Qo'lda
   tuzatish bilan **tuzalmaydi**: tuzatish yangi yozuv qo'shadi, eski yozuvni o'zgartirmaydi — buzilgan yozuvni o'z ichiga
   olgan davr ega uchun 409 bo'lib qolaveradi (undan keyingi davrlar ko'rsatiladi). Bu yerda ish — **tekshiruv**: yozuv qachon
   va kim tomonidan o'zgartirilgan, pul haqiqatda joyidami; natijani egaga alohida tushuntiring. Davrni qayta ochadigan
   "tan olingan uzilish" mexanizmi hali yo'q ([BILLING.md](BILLING.md), "Ochiq masalalar"). Ledger jadvallarini SQL bilan
   tahrirlamang.

**Soat farqi.** Davr yozuv ID si bo'yicha kesiladi ([BILLING.md](BILLING.md), "Davr chegarasi"), shuning uchun ikki server
soati yarim tunda bir necha soniya farq qilsa ham hech bir kunning akti buzilmaydi (yozuv qo'shni kunga o'tadi xolos). Farq
5 daqiqadan oshsa — `chronology`: serverlar soatini (NTP) tekshiring; `finance:statement-check` dagi `created_at_backwards`
shunday yozuvlarni ID si bilan ko'rsatadi.

**Ekranni yoqishdan oldin** (hamkor panelida akt sahifasi chiqishidan avval) production'da bir marta
`php artisan finance:statement-check` ni ishga tushiring: eski yozuvlari o'zini isbotlamaydigan do'konlar ro'yxati chiqadi —
ularni oldindan tuzating, aks holda egalari 409 ko'radi. Migratsiya `2026_12_22_100000` ikki indeksni `CONCURRENTLY` yaratadi
(jadval qulflanmaydi).

## 36. Restoran mavjudligi jurnali (T3, 5-qadam)

`store_availability_events` — do'kon yoki filial buyurtma qabul qilishdan to'xtagan / qayta boshlagan har bir paytning
jurnali. Uch mustaqil iz (`track`): 1 — egasining «ochiq/yopiq» tugmasi (`stores.is_open`: `closed` / `opened`), 2 — do'kon
holati (`status = active` va `is_active`: to'xtatish, qarz bloki, moderatsiya; `paused` / `resumed`), 3 — filial
(`branches.status = active` va `is_active`; `branch_id` bilan). `source`: `owner`, `admin`, `credit_lock` (qarz bloki:
`payment_required` ga kirish/chiqish), `system` (hech kim imzolamagan o'zgarish va kunlik solishtirish tuzatmasi), `baseline`
(jurnal boshlangan yoki do'kon / filial yaratilgan paytdagi holat), `onboarding` (do'kon hali bir marta ham ishlamagan:
moderatsiyada yaratilgan yoki jurnal boshlanganda `pending` / `under_review` / `rejected` bo'lgan — bu hech kimning
to'xtab turishi emas; hisobot bunday do'konni birinchi `resumed` qatoridan sanaydi, ungacha `closed_minutes` `null`). Ish vaqti jurnalga yozilmaydi (jadval bo'yicha hech narsa almashmaydi). Mijoz ma'lumoti
yo'q. `ANALYTICS_ENABLED` ga bog'liq emas — har doim yoziladi (o'tgan vaqtni keyin tiklab bo'lmaydi).

**Qayerda yoziladi.** Faqat `Store` va `Branch` modellarining `updated` / `created` hook'larida
(`App\Domain\Stores\AvailabilityJournal`), shuning uchun holatni kim o'zgartirmasin (admin, `LedgerService` qarz bloki,
tuzatishlar, netting, tarif ko'chirish, egasining sozlamalari, filial tahriri) qator yoziladi. Faqat mavjudlik haqiqatan
almashganda (`suspended` → `finance_hold` — yozilmaydi). **Jurnal hech qachon sotuvni, daftar yozuvini yoki sozlamani
to'xtatmaydi:** hook'ning butun ishi (kim qildi, holat almashdimi) `rescue()` ichida, yozuvning o'zi bitta INSERT, savepoint
ichida; xato bo'lsa `report()` qilinadi (Sentry / log) va asosiy amal davom etadi — bunday xato ko'rinsa, o'sha payt
jurnalga tushmagan; uni keyingi kunlik solishtirish tuzatadi (pastda).

**Kunlik solishtirish: `php artisan stores:availability-reconcile`** (har kuni 04:23 UTC, `withoutOverlapping`). Yo'qolgan
qator (muvaffaqiyatsiz INSERT yoki model hook'laridan chetlab yozilgan o'zgarish — query builder, qo'lda SQL) o'zi
tuzalmaydi, shuning uchun buyruq har do'kon va filialning hozirgi holatini har izning eng oxirgi qatori bilan solishtiradi
va farq qilsa `system` manbali tuzatish qatorini yozadi (vaqti — buyruq ishlagan payt; yo'qolgan qator bilan shu payt
orasida nima bo'lgani noma'lum va taxmin qilinmaydi). Izda qator yo'q = «mavjud» deb o'qiladi. Holat izida umuman qatori
yo'q va `pending` / `under_review` / `rejected` do'konga `onboarding` qatori yoziladi — solishtirish moderatsiyadagi
do'konning hisobini hech qachon boshlab yubormaydi. O'qish qulfsiz, 500 tadan; faqat farq topilgan do'kon / filial qatori
`FOR SHARE` bilan qayta o'qiladi (shu orada commit bo'lgan o'zgarishni «tuzatib» qo'ymaslik uchun; 500 ms dan ortiq kutmaydi,
band bo'lsa keyingi ishga qoldiradi — chiqishdagi «left to the next run»). Chiqish: nechta tuzatish yozilgani. Har kuni
noldan katta son chiqsa — jurnalni chetlab yozayotgan kod bor, yoki INSERT xato beryapti (Sentry'da `store_availability_events`).
**Joriy etgandan so'ng darhol bir marta qo'lda ishga tushiring** (migratsiya bilan yangi kod ishga tushishi orasidagi
o'zgarishlar jurnalga tushmagan bo'lishi mumkin).

**RLS.** Jadval `tenant` siyosati ostida (`TenantRls::TABLES`, jami 26 jadval — CI `tests-app-role` shu sonni tekshiradi).
Yozuv login roli bilan ketadi (`TenantRls::asApp`, `TenantRlsInventoryTest` dagi ro'yxatda): qarz bloki boshqa so'rovning
tranzaksiyasi ichida ham yozilishi kerak. O'qish — faqat `GET /owner/reports/quality` (`closed_minutes`, docs/API.md).

**Saqlash.** 13 oy (`StoreAvailabilityEvent::KEEP_MONTHS`). Kunlik `model:prune` eskilarini o'chiradi, lekin har
(do'kon, filial, iz) uchun 13 oydan eski qatorlarning **eng oxirgisi qoladi** — hisobot eng eski kunidagi holatni
tiklay olishi uchun. Shu sabab uzoq vaqt o'zgarmagan do'konda bir necha juda eski qator turishi normal. Bo'laklanmagan
(do'konga oyiga bir necha qator). Arxivlanmaydi.

**Joriy etish.** Migratsiya `2026_12_23_100110_create_store_availability_events_table` jadvalni yaratadi va boshlang'ich
qatorlarni yozadi: har do'konga holat izi — `resumed` yoki `paused`, manbasi `baseline` (jurnal do'konni shu paytdan biladi;
shu payt to'xtatilgan yoki qarz blokidagi do'kon shu paytdan platformaning to'xtab turishi sifatida sanaladi), `pending` /
`under_review` / `rejected` do'konga esa `paused` + `onboarding` (hisob birinchi faollashuvdan boshlanadi); tugmasi o'chiq
do'konlar va faol bo'lmagan filiallarga o'z izining qatori. Bundan oldingi tarix yo'q va taxmin qilinmaydi: hisobot shu
kundan sanaydi va `closed_minutes_from` da aytadi. Migratsiyadan keyin `php artisan stores:availability-reconcile` ni bir marta
ishga tushiring (yuqorida).

Qulflar: boshlang'ich qatorlar do'kon `id` si bo'yicha 1000 tadan, har bo'lak o'zining qisqa tranzaksiyasida yoziladi. Har
qator tashqi kalit orqali o'z `stores` qatoriga `FOR KEY SHARE` qulf oladi va uni **shu bo'lak commit bo'lguncha** ushlaydi.
Bu qulf faqat `FOR UPDATE` bilan to'qnashadi: daftarning `FOR NO KEY UPDATE` qulflari (sotuv, qaytarish, to'lov —
`Store::ledgerLock`) va do'kon qatorining oddiy UPDATE'lari kutmaydi ham, kuttirmaydi ham. Do'kon qatorini `FOR UPDATE` bilan
oladigan amallar (admin harakatlari `StoreActions`, tarif ko'chirish, obuna, qurilma ulash) o'sha do'kon tushgan bo'lak commit
bo'lguncha kutadi (bir bo'lak — millisekundlar), bo'lak esa o'zidan oldin kelgan shunday tranzaksiyani kutadi
(`lock_timeout` ≤ 500 ms, bir daqiqagacha qayta urinadi, so'ng migratsiya xato bilan to'xtaydi). Qayta ishga tushirish
xavfsiz: jadval bor bo'lsa yaratilmaydi, boshlang'ich qatorlar **har do'kon uchun alohida** hal qilinadi — holat izida qatori
bor do'kon (oldingi urinishda yozilgan bo'lak yoki yangi kod yaratgan do'kon) o'tkazib yuboriladi.
Orqaga qaytarish: `down()` jadvalni o'chiradi; kod qaytarilsa-yu jadval qolsa, hech narsa unga yozmaydi va o'qimaydi.
Rollar ajratilgan o'rnatmada yangi jadval huquqlarni standart huquqlardan oladi (db-roles, `ALTER DEFAULT PRIVILEGES`);
yetishmasa `app:check-production` aytadi.

**Qo'lda tekshirish.** `SELECT track, kind, source, at FROM store_availability_events WHERE store_id = <id> ORDER BY at, id;`

## 37. Sayt sahifa ko'rishlari (P to'lqini, 5-qadam)

`rizqim.uz` har sahifa ochilganda bitta `POST /api/v1/landing/visits` yuboradi; server faqat kunlik sonni oshiradi
(`landing_daily_visits`; cookie, identifikator, IP, User-Agent saqlanmaydi). docs/API.md "Sayt sahifa ko'rishlari".

- **Yoqish (ikki joyda, ikkalasi ham kerak).** Serverda `ANALYTICS_LANDING_ENABLED=1` (yoki umumiy `ANALYTICS_ENABLED=1` —
  standart shunga teng; `backend/.env`, keyin `php artisan config:cache`) va saytda `infra/landing/site/site.config.js` da
  `visits: true` (deploy bilan). **Maxfiylik siyosati yangilanib tasdiqlanmaguncha yoqmang** (docs/ANALYTICS_PLAN.md 9-bo'lim).
  Bayroq o'chiq: endpoint baribir `204` qaytaradi va hech narsa yozmaydi; ariza formasi `utm_*` ni tashlab yuboradi.
  `visits: false` bo'lsa sahifa umuman so'rov yubormaydi. Kampaniya kodi bor havolada ("Telegram'da ochish" → `?start=c_<kod>`)
  bayroqlarga bog'liq emas.
- **nginx (ikki qatlam).** `infra/landing/nginx.conf`: `location = /api/v1/landing/visits` — faqat `POST`, tana ≤ 2 KB,
  `backend` ga uzatadi. `backend/docker/nginx.conf`: `analytics` yo'l sinfi va o'z `location`i (tana ≤ 2 KB, `analytics`
  php-fpm puli va uning umumiy limit zonalari): sayt oqimi `default` puldagi buyurtma ishchilarini olmaydi; pul band bo'lsa
  ko'rish yo'qoladi (`503`/`429`), sahifaga ta'sir qilmaydi. `FpmPoolRoutingTest` ikkala konfig va regex'ni tekshiradi.
- **Limit.** `landing-visits`: IP bo'yicha 120/daq (kalit — IP'ning HMAC'i; Redis'dan IP'ni tiklab bo'lmaydi; operator NAT ortidagi ko'p tashrif sanalmay qolmasin). nginx'da ham o'z zonasi: IP bo'yicha `NGINX_LANDING_RATE` (120/daq) + `NGINX_LANDING_BURST` (20), client-errors bilan umumiy emas. Kuniga ko'pi bilan
  2 000 ta yangi utm/referrer qatori (`analytics.landing.max_new_dimension_rows_per_day`), shundan bitta IP ko'pi bilan 20 ta (`..._per_day_per_ip`, kalit `landing-new:<sana>:<HMAC>`); undan keyin `other`. Hisoblagich
  keshda (Redis): kesh tozalansa chegara kun ichida qayta boshlanishi mumkin (jadval baribir cheksiz o'smaydi).
- **Saqlash.** `landing_daily_visits` qatorlari 25 oydan keyin oyning 1-kuni 04:40 da `php artisan landing:prune-visits`
  bilan o'chadi (`analytics.landing.retention_months`). Shaxsiy ma'lumot yo'q, maxfiylik so'rovida o'chiriladigan narsa yo'q.
- **Arizadagi `utm_*`.** `store_applications.utm_source|utm_medium|utm_campaign` (varchar 32, ixtiyoriy); bayroq o'chiq bo'lsa
  yozilmaydi. Migratsiyalar: `2026_12_23_100200_create_landing_daily_visits_table`, `2026_12_23_100210_add_utm_to_store_applications_table`.


## 38. Kampaniyalar va atributsiya (T3, 4- va 21-qadam; agent B1)

**Nima bu.** Kampaniya havolasi (`c_<kod>`) yoki restoranning o'z havolasi (`s_<uuid>`) bilan kelgan **yangi** mijoz
hisobiga bir marta "birinchi tegish" yoziladi (`user_attributions`). Boshqaruv markazi → Marketing → Kampaniyalar;
hamkor paneli → Marketing (restoran havolasi, QR, o'z kampaniyalari). API: [API.md](API.md) "Kampaniyalar".

**Yoqish.** Standart o'chiq. `ANALYTICS_ATTRIBUTION_ENABLED` yozilmasa `ANALYTICS_ENABLED` ga ergashadi (maxfiylik
siyosatining yangi matni e'lon qilingandan keyin yoqiladi); alohida boshqarish uchun `ANALYTICS_ATTRIBUTION_ENABLED=1`
yoki `0`, keyin `docker compose up -d backend` (config keshi). O'chiq paytda: kirish va bot `/start` hech narsa
yozmaydi va o'qimaydi (`user_attributions`, `pending_attributions`, kesh), kampaniyalarni yaratish, havolalar va QR
ishlaydi, `s_<uuid>` va restoran kampaniyasi mijozni restoran sahifasiga olib boradi, ekranlarda "statistika hali
yoqilmagan" (`collecting: false`). **O'chiq paytda kelgan mijozlar keyin sanalmaydi** (orqaga to'ldirib bo'lmaydi);
oldin chop etilgan havolalar yoqilgandan boshlab sanay boshlaydi.

**Telegram havolalari — egasi bajaradigan ish (Q7).** Mini App'ni to'g'ridan-to'g'ri ochadigan havola
(`https://t.me/<bot>?startapp=...`) ishlashi uchun ikkitadan biri kerak:
1. (tavsiya) @BotFather → botni tanlang → **Bot Settings → Configure Mini App → Main Mini App** ni yoqing va Mini App
   manzilini (`TELEGRAM_WEBAPP_URL`) kiriting. `.env` o'zgarmaydi;
2. yoki @BotFather → `/newapp` bilan qisqa nom yarating (masalan `app`) va `backend/.env` ga
   `TELEGRAM_MINIAPP_SHORT_NAME=app` yozing: havolalar `https://t.me/<bot>/app?startapp=...` bo'ladi. Qiymat 3–64 ta
   lotin harfi, raqam yoki `_` bo'lishi kerak; boshqacha yozilsa (bo'sh joy, tire, to'liq havola) u **e'tiborga
   olinmaydi** — havolalar qisqa nomsiz quriladi va logga bir marta `TELEGRAM_MINIAPP_SHORT_NAME is not a valid Mini
   App short name` ogohlantirishi tushadi (har jarayonda bir marta). Havolada qisqa nom ko'rinmasa shu logni qidiring.
**Bittasi ham qilinmaguncha** `miniapp` havolasi va uning QR kodi Mini App'ni ochmaydi; faqat **bot havolasi**
(`https://t.me/<bot>?start=c_<kod>`) ishlaydi va sanaydi: odam botda `/start` bosadi, havola 30 kun saqlanadi
(`pending_attributions`), telefonini yuborganda hisob bilan birga atributsiya yoziladi. Bot tugmasi (`web_app`) bilan
ochilgan Mini App'ga Telegram `start_param` bermaydi — shu sababli bot yo'li alohida saqlanadi. Tekshirish: havolani
telefonda oching; Mini App ochilib, restoran havolasida restoran sahifasi chiqsa, sozlama to'g'ri.

**Ishonch.** Faqat Telegram imzolagan `initData` ichidagi `start_param` (kirishda server tekshiradi) va bot `/start`
yuki hisobga olinadi; so'rov tanasidagi qiymat — yo'q. Mini App hodisasidagi (`app_open`) "kampaniyadan keldim"
da'vosi faqat shu kirish tasdiqlagan bo'lsa saqlanadi (keshdagi belgi, 12 soat), aks holda `unknown`. Belgi bir
martalik: birinchi mos `app_open` uni oladi, takroriy da'vo `unknown`.

**Saqlash muddati.** `user_attributions` — hisob mavjud ekan saqlanadi (egasi qarori Q3: 30 kunlik tushum oynasi,
kogortalar va kampaniya bo'yicha LTV uchun kerak). Siyosatning 1.1-bo'limiga yurist shu haqda bir gap qo'shishi kerak
(`docs/legal/README.md`, "Noaniq joylar"). `pending_attributions` — 30 kun, kunlik `model:prune` o'chiradi (alohida
cron kerak emas). Maxfiylik so'rovida ikkalasi ham o'chadi (32-bo'lim). Kampaniyalar o'chirilmaydi.

**Nosozlik.** Atributsiya yozuvi xato bersa kirish va bot javobi to'xtamaydi: xato Sentry/logga tushadi
(`AttributionRecorder`), mijoz kiraveradi, faqat o'sha hisob sanalmay qoladi. Kampaniya kodi 60 soniya keshlanadi
(`analytics:campaign:<kod>`); admin yoki egasi kampaniyani o'zgartirganda, shuningdek restoran o'chirilganda,
to'xtatilganda yoki qayta yoqilganda (uning hamma kampaniyalari uchun) shu kesh o'zgarish saqlangach darhol
tozalanadi. Faol bo'lmagan restoranning havolasi va kampaniyalari hech narsa sanamaydi. Baza xatosi logga faqat
SQLSTATE kodi bilan tushadi (`Attribution storage failed (SQLSTATE ...)`): so'rov matni va undagi Telegram id yozilmaydi.

## 39. Mijozlar va kogorta jamlanmalari (T4, 13-qadam; agent B1)

Restoran va RIZQIM uchun "yangi / qaytgan mijoz", kogorta va LTV hisobotlari buyurtmalarni so'rov paytida sanamaydi:
tunda `reports` navbatida to'rtta jadval yangilanadi (`App\Domain\Analytics\Customers`).

| Jadval | Nima | RLS |
|---|---|---|
| `store_customer_stats` | restoran × mijoz: birinchi / ikkinchi / oxirgi yetkazilgan buyurtma, soni, tushumi, bekor qilinganlar | ha (`tenant`) |
| `store_cohort_stats` | restoran × birinchi buyurtma oyi × oy farqi: mijozlar, buyurtmalar, tushum (oy — restoranning vaqt zonasida) | ha |
| `platform_customer_stats` | mijoz: platformadagi jamlar, 30 kunlik GMV va komissiya (ledgerdan), atributsiya nusxasi | yo'q |
| `platform_cohort_stats` | oy × oy farqi × segment (`all`, `organic`, `referral`, `campaign:<id>`, `store_link`): mijozlar, buyurtmalar, GMV, komissiya (oy — Asia/Tashkent) | yo'q |

**Kim mijoz.** Faqat mijoz o'zi bergan buyurtma sanaladi: `orders.channel` = `telegram` yoki `mobile`. Kassa
buyurtmasida (`pos_hall`, `pos_takeaway`) `orders.user_id` — buyurtmani ochgan kassir yoki ofitsiant, agregator
buyurtmasida mijoz noma'lum: ular hisobotda "Anonim (kassa)" qatoriga tushadi va jadvallarga yozilmaydi. Buyurtma hozir
`delivered` bo'lsa sanaladi (qaytarilgan birinchi buyurtma birinchi emas), sana — `created_at`.

**Kalit.** `ANALYTICS_CUSTOMERS_ENABLED` (berilmasa `ANALYTICS_ENABLED` ga ergashadi; standart o'chiq — maxfiylik
siyosati 1.1 tasdiqlanguncha). O'chiq bo'lsa buyruqlar va ishlar birinchi qatorda qaytadi: bazaga bitta ham so'rov
yo'q, navbatga hech narsa tushmaydi. O'chiq turgan vaqtda hech narsa yo'qolmaydi — yoqilgan kuni hammasi mavjud
buyurtmalardan tuziladi (pastda).

**Jadval (Asia/Tashkent).**

| Vaqt | Buyruq | Nima qiladi |
|---|---|---|
| dushanba–shanba 01:13 | `analytics:customers-refresh` | oxirgi 35 kunda (yoki o'tgan oy boshidan) buyurtmasi bor restoranlar; shu davrda buyurtma bergan mijozlar **hamma** buyurtmalaridan qayta tuziladi; kogortaning joriy va o'tgan oy kataklari (mijozning kogortasi ko'chgan bo'lsa — restoranning hamma kataklari) |
| yakshanba 02:17 | `analytics:customers-refresh --full` | hamma restoran, hamma qator (eski buyurtmaning kech qaytarilishi, buyurtmasi qolmagan qatorlar) |
| dushanba–shanba 01:43 | `analytics:platform-customers-refresh` | shu oynadagi mijozlar va oxirgi 7 kunda atributsiyasi yozilganlar (5 000 tadan), keyin kogortaning joriy va o'tgan oyi (kogortasi ko'chgan mijoz bo'lsa — o'sha oydan boshlab hamma oylar) |
| yakshanba 02:47 | `analytics:platform-customers-refresh --full` | hamma foydalanuvchi (id oralig'i bo'yicha), foydalanuvchisi yo'q qatorlar tozalanadi, kogortaning hamma oylari |

Yakshanba kuni tungi (qisman) hisob rejalashtirilmagan: to'liq hisob uning ishini ham qiladi.

Buyruqlar faqat navbatga ish qo'yadi va qaytadi; `withoutOverlapping` faqat buyruqning o'zini qo'riqlaydi, ishlarni
emas — ishlarning yonma-yon ishlashi (cho'zilgan shanba tuni + yakshanba hisobi, backfill) advisory lock bilan xavfsiz.

- `RefreshCustomerStatsJob` — tunda 50 tadan, `--full` da 10 tadan restoran. Ish 90 soniya ishlagach boshlanmagan
  restoranlarni yangi ish qilib navbatga qaytaradi (logda `time budget spent`), shuning uchun 140 soniyalik chegarada
  restoranlar tushib qolmaydi. Bitta restoranning o'zi 140 soniyadan oshsa ish `failed_jobs` ga tushadi va logda
  `these stores were not finished` — tugallanmagan do'kon id'lari; ularni `analytics:customers-backfill --store=<id>`
  bilan (vaqt chegarasisiz) tuzing.
- `RefreshPlatformCustomerStatsJob` — zanjir: har ish keyingisini o'zi qo'yadi, avval mijozlar, keyin har oy alohida
  ish. Har qadam 3 marta uriniladi (30 va 120 soniyadan keyin; qadamlar idempotent). Zanjir oxiriga yetsa logda
  `Platform customer rollup finished` (info) chiqadi — **ertalab shu qator yo'q bo'lsa, zanjir uzilgan**: ogohlantirishni
  shunga qo'ying. Uzilgan joy: `Platform customer rollup stopped: a step failed`.
- Loglarda xato matni yozilmaydi (unda mijoz id'si bo'lishi mumkin) — faqat xato sinfi va SQLSTATE; to'liq matn
  `failed_jobs.exception` da.

`queue-reports` ishchisi ishlayotgan bo'lishi kerak. Har yozish bitta tranzaksiyada, `pg_advisory_xact_lock` ostida
(`store_customer_stats:<do'kon>` yoki `platform_customer_stats`): o'chirish + `INSERT ... SELECT`; ikki marta ishga
tushsa natija bir xil, tungi ish, qo'lda backfill va maxfiylik so'rovi bir-birini kutadi. Yozuvchi — ilova roli
(navbat, konsol); RLS ostidagi ikki jadvalni restoran so'rovi faqat o'z qatorlari bilan ko'radi. Komissiya har
buyurtma uchun ledgerlarning `(order_id, type)` indeksidan o'qiladi (ledgerlar to'liq o'qilmaydi): 5 000 mijozlik
to'plam ~0,3–0,5 s, bir oyning kataklari ~0,5 s (1,5 mln buyurtmali sinov bazasida).

**Birinchi yoqish (bir marta, shu tartibda).** `.env` da `ANALYTICS_CUSTOMERS_ENABLED=1` (yoki `ANALYTICS_ENABLED=1`),
konteynerni qayta ishga tushiring, so'ng:

```
docker compose exec -u www-data backend php artisan analytics:customers-backfill --dry-run
docker compose exec -u www-data backend php artisan analytics:customers-backfill
docker compose exec -u www-data backend php artisan analytics:platform-customers-backfill --dry-run
docker compose exec -u www-data backend php artisan analytics:platform-customers-backfill
```

Tartib: mijozlar → platforma mijozlari → kampaniyalar → keshbek (keyingi ikkitasi o'z bo'limlarida). Backfill yakshanba
hisobining o'zi, faqat shu jarayonda: faqat DML, har restoran / har 5 000 foydalanuvchi / har oy alohida tranzaksiya,
savdoni to'xtatmaydi. `--dry-run` nechta qator yozilishini chiqaradi va hech narsa yozmaydi. To'xtab qolsa qayta
ishga tushiring: `--after=<oxirgi chiqqan do'kon id>` (birinchisi) yoki `--after=<oxirgi chiqqan foydalanuvchi id>`
(ikkinchisi); bitta restoran uchun `--store=<id>`. Qayta ishga tushirish xavfsiz.

**Nosozlik.**
- Hisobotda "statistika hali yoqilmagan" — kalit o'chiq.
- Raqamlar kechagi — `computed_at` ga qarang; `failed_jobs` da `RefreshCustomerStatsJob` (xabarida qaysi do'kon(lar)
  yiqilgani yozilgan; qolganlari yozilgan bo'ladi) yoki `RefreshPlatformCustomerStatsJob` bormi tekshiring. Sababni
  tuzatib `php artisan queue:retry <id>` (platforma zanjiri shu qadamdan davom etadi) yoki tegishli backfill'ni
  ishga tushiring.
- Tungi hisob ko'rmaydigan o'zgarishlar (yakshanbadagi to'liq hisob ko'radi; kutmaslik uchun
  `analytics:customers-backfill --store=<id>` va `analytics:platform-customers-backfill`):
  - oynada (35 kun / o'tgan oy boshi) buyurtmasi **yo'q** mijozning eski buyurtmasi qaytarilgan, kech yetkazilgan yoki
    o'chirilgan;
  - oynadagi mijozning eski, lekin **birinchi bo'lmagan** buyurtmasi o'zgargan: mijoz qatori to'g'ri, o'sha eski oyning
    kogorta katagi yakshanbada yangilanadi;
  - atributsiya birinchi buyurtmadan keyin kelgan yoki maxfiylik so'rovi bilan o'chirilgan: mijoz qatori darhol,
    joriy va o'tgan oy kataklari shu tunda, **eski oylarning `campaign:<id>` / segment kataklari yakshanbada** ko'chadi;
  - 7 kundan eski atributsiya qatori (hisob bir hafta ishlamagan bo'lsa).
- Oynadagi mijozning **eski birinchi buyurtmasi** qaytarilsa (yoki eski buyurtmasi kech yetkazilsa, akkauntlar
  birlashtirilsa) kogortasi ko'chadi — buni tungi hisob o'zi sezadi: restoranning hamma kataklarini, platformada esa
  o'sha oydan boshlab hamma oylarni qayta yozadi (o'sha tunda bir necha qo'shimcha "oy" ishi — normal holat).
- Komissiya ustunlari ledgerdan (`App\Domain\Analytics\Customers\OrderCommission`, `CommissionStats` qoidalari):
  hisobot uchun kesh, pul hisobiga kirmaydi; farq ko'rinsa manba — ledger, jamlanmani qayta tuzing.
  - **Bitta buyurtma** bo'yicha komissiya `CommissionStats` niki bilan aynan bir xil. **Oy jami** esa ta'rifga ko'ra
    farq qiladi (xato emas): jamlanma pulni buyurtmaning `created_at` oyiga va faqat yetkazilgan `telegram` / `mobile`
    buyurtmalarga yozadi; billing (`CommissionStats::inMonth`) — ledger qatorining `created_at` oyiga va hamma
    kanallarga (31-kuni berilib 1-kuni hisoblangan buyurtma, keyingi oyda yozilgan qaytarish, kassa buyurtmalari).
    Hisob-kitob va aktlar uchun faqat billing raqami ishlatiladi.
  - **GMV / tushum / LTV — yalpi**: hozir `delivered` bo'lgan buyurtmalarning `total_price` yig'indisi; qisman
    qaytarish ayirilmaydi (to'liq qaytarilgan buyurtma hisobdan chiqadi). **Komissiya — sof** (qaytarilgan ulushi
    ayirilgan). Shuning uchun qisman qaytarilgan buyurtmalarda komissiya / GMV nisbati stavkadan past chiqadi.

**Maxfiylik.** Jadvallarda shaxsiy ma'lumotdan faqat `user_id` bor (ism, telefon, manzil yo'q). Statistikani o'chirish
so'rovi (32-bo'lim) atributsiya qatorini o'chirish va `platform_customer_stats` dagi nusxasini tozalashni **bitta
tranzaksiyada, jamlanmaning advisory lock'i ostida** bajaradi (ishlayotgan to'plam tugashini bir-ikki soniya kutadi;
aks holda to'plam nusxani qayta yozib qo'yishi mumkin edi). Shu paytdan mijoz qatori va unga tayanadigan hisobotlar
uni kampaniya / havola ostida sanamaydi. Kogorta kataklari (`platform_cohort_stats` — shaxssiz sonlar): joriy va
o'tgan oy shu tunda, **eski oylarning kampaniya kataklari yakshanbadagi to'liq hisobda** yangilanadi; shu kunning
o'zida kerak bo'lsa `analytics:platform-customers-backfill`. Buyurtma jamlari buyurtmalar bilan birga saqlanadi
(`AnalyticsErasure::COVERED` / `::KEPT`).

## 40. Mini App voronkasi jamlanmasi (T4, 16-qadam; agent B4)

**Nima.** `analytics_events` dan ikki jamlanma: `analytics_funnel_daily` (platforma qatorlari `store_id` 0 — kun; restoran
qatorlari — faqat **tugagan ISO hafta**, kun qatori yozilmaydi: uni hech kim o'qimaydi) va `analytics_product_daily`
(taom × kun). Faqat sonlar, shaxsiy ma'lumot yo'q; ikkalasi `tenant` siyosati ostida (24-bo'lim). O'qiydi:
`GET /admin/metrics/mini-app-funnel`, `GET /owner/reports/funnel`, `/menu-conversion`. So'rov hech qachon xom hodisani
o'qimaydi va ish boshlamaydi.

**Kalit.** `ANALYTICS_ENABLED` (hodisalar yig'ilishi bilan bitta). O'chiq: buyruq navbatga hech narsa qo'ymaydi, ish birinchi
qatorda qaytadi (so'rovsiz), endpointlar `collecting: false`. O'chiq paytdagi kunlar keyin tiklanmaydi (hodisa
saqlanmagan) — **backfill yo'q**.

**Jadval** (`reports` navbati, `App\Jobs\AggregateFunnelJob`, Asia/Tashkent):

| Qachon | Buyruq | Nima |
|---|---|---|
| har soat :07, :22, :37, :52 | `analytics:funnel-aggregate` | bugungi kun: platforma qatorlari va taom qatorlari |
| har kuni 00:37 | `analytics:funnel-aggregate --night` | D-1 va D-2 qayta (kundan keyin tasdiqlangan, yetkazilgan, bekor bo'lgan buyurtmalar); **dushanba va seshanba tunida** — hozirgina tugagan ISO haftaning restoran qatorlari (alohida ishda). Chorshanbadan yakshanbagacha hafta ishi yo'q: davom etayotgan hafta hisoblanmaydi |

Har ishga tushish bitta tranzaksiya: `pg_advisory_xact_lock`, shu kun (hafta) qatorlari o'chiriladi va `INSERT ... SELECT`
bilan qayta yoziladi — takrorlash xavfsiz, ikki ish bir kunni ketma-ket bajaradi. Ish **yagona** (`ShouldBeUnique`, kalit
`sana:day` / `dushanba:week`): bir kun (hafta) uchun navbatda yoki ishda bittadan ortiq turmaydi; qulf ish tugaganda
qaytariladi, o'lgan worker'dan keyin ko'pi bilan 10 daqiqa ushlab turadi. Kun — do'konning o'z vaqt zonasidagi kuni
(platforma qatori — Toshkent kuni). Kun o'tishi hodisalar bo'lagini ikki marta o'qiydi (platforma qatorlari — hamma
hodisa; taom qatorlari — faqat taom hodisalari), hafta o'tishi — vaqt zonasiga bir marta. Vaqtinchalik jadval
ishlatilmaydi (ilova roli DDL qilmaydi). O'lchov (sinov bazasi, kuniga 942 ming hodisa, 150 ming sessiya, 500 do'kon, issiq kesh): kun o'tishi ≈ 1,8 s
(platforma ≈ 1,3 s + taomlar ≈ 0,5 s; restoran kun qatori bilan uch o'qish ≈ 2,9 s edi), hafta o'tishi ≈ 9 s (haftada ikki
marta); ish vaqti chegarasi 120 s. Vaqtinchalik jadval bilan variant o'lchangan: ≈ 1,6–1,9 s — foyda bermaydi.

**Qadamlar.** Jamlanuvchi: keyingi qadamni qilgan sessiya oldingilarini ham qilgan deb sanaladi (kechagi savat, yarim
tundan o'tgan sessiya, `store_view` yubormaydigan eski klient) — hech bir qadam oldingisidan katta emas. `confirmed`:
onlayn to'lovda — to'langan; boshqa usulda — restoran qabul qilgan; yetkazilgan buyurtma har doim tasdiqlangan.
`orders_without_session` — hodisasi kelmagan Mini App **va mobil ilova** mijoz buyurtmalari (kanal `telegram` / `mobile`);
hodisasi umuman saqlanmaydigan hisoblar (xodim, do'konga biriktirilgan, platforma, bloklangan —
`EventIngestor::excluded` qoidasi) buyurtmalari bu songa kirmaydi.

**Restoranga nima ko'rinadi.** Faqat butun, **tugagan** haftalar, va faqat haftada kamida `analytics.min_group` (5) xil
mijoz kirgan bo'lsa; qolgan haftalar yashiriladi (yaxlitlanmaydi). 5 — kod ichida, env emas: o'zgartirish maxfiylik qarori.
- Hafta ikki shart bilan ko'rinadi: do'kon zonasida tugagan (`week_start` + 7 kun ≤ bugun) **va** qatorining
  `computed_at` i hafta tugagan lahzadan keyin. Davom etayotgan hafta hech qachon ko'rinmaydi (jadvalda qatori bo'lsa
  ham) — aks holda seshanba va chorshanba javoblarini ayirib bitta kunni (bir-ikki mijozni) topish mumkin edi. Ish ham
  davom etayotgan hafta uchun qator yozmaydi (`skipped: not_ended`).
- Dushanba 00:00–00:37 oralig'ida o'tgan hafta hali "kam tashrif" ko'rinadi; 00:37 dagi ishdan keyin chiqadi.
- **Yakuniy hafta o'zgarmaydi.** Hafta (kun) tugaganidan keyin hisoblangan va tugaganiga 2 kun (`FINAL_AFTER_DAYS`)
  o'tgan bo'lsa — yakuniy: ish uni qayta yozmaydi (`skipped: final`, log: "Mini App funnel count skipped"). Demak
  dushanba va seshanba tunidagi ikki hisobdan keyin restoran ko'rgan son o'zgarmaydi; mijoz statistikasini o'chirtirsa
  (32-bo'lim) hodisalari o'chadi, lekin yakuniy hafta va kunlar **o'sha-o'sha qoladi** — "o'tgan hafta bitta sessiya
  kamaydi" deb o'chirilgan odamning harakatini bilib bo'lmaydi. Jamlanma — son, shaxs emas (siyosat 6-bo'lim).
  O'chirish haftaning dastlabki ikki tuni ichida bo'lsa, keyingi hisob o'sha hodisalarsiz yoziladi.
- Bir mijoz restoranning hafta qatoridagi har songa ko'pi bilan 3 sessiya qo'shadi (`SESSIONS_PER_USER`): bitta hisob
  ilovani ellik marta ochib voronkani shishira olmaydi. `users` (xil mijozlar) o'zgarmaydi.
- «Ko'rilgan va savatga solingan taomlar» ro'yxatida ko'rsatilgan haftalarda 2 tadan kam sessiya ko'rgan taom chiqmaydi.
- **Ma'lum chegara (K-qoidani aylanib o'tish).** 5 — *hisoblar* soni, odamlar emas: restoran egasi 4 ta soxta Telegram
  hisobi bilan o'z restoraniga kirsa, haftada bitta haqiqiy mijoz bo'lsa ham hafta ko'rinadi va o'sha mijozning sonlari
  soxtalarniki bilan aralash chiqadi (o'zinikini ayirib tashlashi mumkin). Sessiya chegarasi (3) va kunlik 50 sessiya
  limiti buni qimmatlashtiradi, lekin yopmaydi; hisobni telefon raqami bilan tasdiqlash yoki eng kichik guruhni oshirish —
  alohida maxfiylik qarori. Xodim va do'konga biriktirilgan hisoblar hodisalari saqlanmaydi, ular 5 ga kirmaydi.

**Toshkentdan boshqa vaqt zonasidagi do'konlar.** Jadval Toshkent vaqti bilan ishlaydi; hafta har zonada o'z
dushanbasi 00:00 da tugaydi. Sharqdagi zona (masalan Asia/Tokyo) haftasi dushanba 00:37 (Toshkent) dagi ishda
hisoblanadi. G'arbdagi zona (masalan Europe/Moscow) haftasi o'sha paytda hali tugamagan bo'ladi: ish uni o'tkazib
yuboradi va **seshanba** tunidagi ishda hisoblaydi — bunday do'kon o'tgan haftani bir kun kech ko'radi va unga faqat bitta
hisob tegadi (dushanba kechqurun yetkazilgan buyurtma `delivered` ga kirmay qolishi mumkin). Taom qatorlari do'konning o'z
kuni bo'yicha; kunning yakuniyligi Toshkent kuni oxiridan sanaladi. Hozir hamma do'kon Asia/Tashkent.

**Qo'lda.** Bir kunni qayta hisoblash: `php artisan analytics:funnel-aggregate --date=2026-12-20` (tugagan hafta qatori
bilan: `--night` qo'shing).
- Xom hodisalar 3 oy saqlanadi (`ANALYTICS_EVENTS_MONTHS`, joriy oy bilan). Undan eski kun **rad etiladi**: buyruq xato
  bilan chiqadi (`--date is older than the events kept`), ish esa hech narsa yozmaydi (`skipped: retention`) — aks holda
  haqiqiy sonlar ustiga nol yozilardi.
- Yakuniy kun yoki hafta qayta yozilmaydi (`skipped: final`). Xato tuzatish uchun chindan qayta hisoblash kerak bo'lsa:
  avval o'sha qatorlarni egasi roli bilan o'chiring, keyin buyruqni ishga tushiring —
  `DELETE FROM analytics_funnel_daily WHERE grain = 2 AND date = '<dushanba>'` (hafta) yoki
  `DELETE FROM analytics_funnel_daily WHERE grain = 1 AND date = '<kun>'` (kun; taom qatorlari o'zi qayta yoziladi).
  Esda tuting: qayta hisob shu paytgacha o'chirilgan mijozlar hodisalarisiz chiqadi.

**Nosozlik.**
- "Voronka" bo'sh, `collecting: true` — `failed_jobs` da `AggregateFunnelJob` bormi; `reports` navbati ishlayaptimi
  (`computed_at` ga qarang). Tuzatgach keyingi rejadagi ishga tushish o'zi yetib oladi (bugun, D-1, D-2). Navbat dushanba
  va seshanba tunlarida ham turgan bo'lsa, o'tgan hafta hisoblanmay qolgan: `--date=<o'sha haftaning kuni> --night`.
- Restoranda hamma hafta "kam tashrif" — haftasiga 5 mijozdan kam kirgan; buyurtmaga asoslangan hisobotlar ishlayveradi.
- Restoran "joriy hafta ko'rinmayapti" desa — shunday bo'lishi kerak: hafta tugagach, dushanba 00:37 dan keyin chiqadi.
- Statistikani o'chirish so'rovi (32-bo'lim): jamlanmalar son, ularga tegilmaydi; bugun, D-1, D-2 va hali yakuniy
  bo'lmagan hafta keyingi ishga tushishda o'chirilgan hodisalarsiz qayta hisoblanadi, yakuniylari o'zgarmaydi.

## 41. Keshbek kunlik surati (T4, 18-qadam; agent B6)

**Nima.** `keshbek_daily_snapshots` — Toshkent kuniga bitta qator: kun oxiridagi keshbek jami (`SUM(users.balance)`,
qarzlar bilan), balansi bor mijozlar soni va kun harakatlari (berilgan, qaytarib olingan, eski bonuslar, ishlatilgan,
qaytgan). Moliya → Oylik hisobot → "Keshbek" dagi kunlik grafik (`GET /admin/finance/reports/keshbek/daily`) shundan
o'qiydi. Shaxsiy ma'lumot yo'q, RLS ostida emas. Kalit yo'q: `ANALYTICS_*` o'chiq bo'lsa ham ishlaydi (pul hisoboti).

**Jadval.** Har kuni 00:07 va yana 06:07 (Asia/Tashkent) — `App\Jobs\SnapshotKeshbekJob`, `reports` navbati (vaqt
chegarasi 120 s; **3 urinish**, oralig'i 1 va 5 daqiqa). 06:07 dagi ish — o'sha ishning o'zi: tun yaxshi o'tgan bo'lsa
kechagi qatorni topadi va faqat harakatlarni qayta o'qiydi (odatda hech narsa yozmaydi); tungi uch urinish ham yiqilgan
bo'lsa — kechani o'sha ertalab o'lchaydi (ertasiga `backfilled` bo'lib qolmaydi). Har ishga tushish:

1. kechagi kun qatori hali yo'q bo'lsa — **o'lchaydi**: jonli balanslar yig'indisi − kun tugaganidan keyingi
   harakatlar (bitta `REPEATABLE READ READ ONLY` surat). O'lchangan qator keyin qayta yozilmaydi;
2. orada qolib ketgan kunlarni (ish o'tkazib yuborgan tun) keyingi kundan orqaga **hisoblab** to'ldiradi
   (`backfilled = true`);
3. saqlangan **hamma** kunlarning harakat ustunlarini ledgerdan qayta o'qiydi (bitta guruhlangan o'tish; o'zgarganini
   yangilaydi) — shuning uchun oy kunlari yig'indisi oylik keshbek hisobotiga teng turadi.

Yozish bitta tranzaksiyada, `pg_advisory_xact_lock` ostida, faqat shu jadvalga: takrorlash xavfsiz (ikkinchi ishga
tushish hech narsa yozmaydi). Log: `Keshbek daily snapshots restated` — kechagidan boshqa qator ham yozilganda.

- **Mijozlar soni (`holders`).** Kun tugaganidan **1 soat ichida** o'lchangan kundagina yoziladi (00:07 va uning
  urinishlari). Kechroq o'lchangan kunda (06:07 dagi ish, qo'lda backfill) jami baribir aniq, lekin mijozlar soni
  noma'lum: ustunda `-1` turadi (ustun `NOT NULL`), API `null` qaytaradi — hisoblab chiqilgan kunlardagi kabi (ularda
  ustunda `0`). Bu sonni keyin tiklab bo'lmaydi.
- **O'qish qulfdan oldin.** Ledger va balanslar qulf olinmasdan oldin, o'z suratida o'qiladi (faqat-o'qish surati qulf
  kutib, keyin yoza olmaydi); saqlangan qatorlar esa qulf ostida o'qiladi. Ikki ish yonma-yon ishlasa, ikkinchisi
  eskiroq suratdan yozishi mumkin — ko'pi bilan bir kunning harakat ustunlari (va undan hisoblab chiqilgan kunlarning
  jamisi) bir ishga tushishga orqada qoladi. **O'zi tuzaladi**: keyingi ishga tushish hamma saqlangan kunni ledgerdan
  qayta o'qiydi; o'lchangan jami hech qachon qayta yozilmaydi. Qo'lda hech narsa qilish shart emas.

**Deploydan keyin bir marta** (tartib: 39-bo'limdagi mijozlar → platforma mijozlari → kampaniyalar → keshbek; keshbek
boshqalariga bog'liq emas):

```bash
docker compose exec -u www-data backend php artisan analytics:keshbek-backfill --dry-run
docker compose exec -u www-data backend php artisan analytics:keshbek-backfill
```

Birinchi keshbek harakati kunidan kechagacha qatorlar yoziladi (`--from=YYYY-MM-DD` — keyinroqdan boshlash; birinchi
harakatdan oldinga o'tmaydi). Boshlanish kuni **platformaning birinchi kunidan** (birinchi foydalanuvchi yoki buyurtma
yaratilgan kun: `min(orders.created_at, users.created_at)`) ham oldinga o'tmaydi: to'lov `payload` ida noto'g'ri
(masalan 1900-yilgi) sana bo'lsa ham o'n minglab bo'sh kun yozilmaydi; bunday harakat hech bir kunga tushmaydi. O'tgan
kunlar `backfilled`, kecha — o'lchangan (mijozlar soni — faqat backfill 00:00–01:00 orasida ishlatilsa). Faqat DML, bitta tranzaksiya; qayta
ishga tushirish hech narsani o'zgartirmaydi. Backfill ishlatilmasa ham ish o'zi boshlaydi — faqat birinchi tundan.

**Qanday o'qiladi.**
- `unexplained` (kunlik farq) 0 bo'lmasa — o'sha kuni balans yozuvsiz o'zgargan (bazada qo'lda tahrir, yoki keshbek
  to'lovi yozuvi yo'q eski keshbek buyurtmasi — u qaytarilganda yozuv paydo bo'ladi va keyingi tungi ishga tushish
  o'sha o'tgan kunni tuzatadi). Oylik hisobotdagi `reconciliation.difference` bilan birga qarang.
- Hisoblab chiqilgan (`backfilled`) kunlarda farq ko'rinmaydi: yozuvsiz o'zgarish o'lchangan kundan keyingi birinchi
  hisoblab chiqilgan kunga tushadi. `backfilled_from` — tekshiruv ma'noli bo'ladigan birinchi kun.
- Ish kech ishlasa (navbat to'xtagan; 06:07 dagi ish): kecha baribir o'lchanadi (jonli yig'indi − kun tugaganidan
  keyingi yozilgan harakatlar), lekin shu oraliqdagi yozuvsiz o'zgarish kechagi kunga tushadi, mijozlar soni esa
  yozilmaydi (`null`).
- **Farq chiqqan kun — o'zgarish qilingan kun emas, o'lchangan kun.** Odatdagi tunda ham 00:00–00:07 orasida qo'lda
  o'zgartirilgan balans endigina yopilgan kunga yoziladi. Sababni qidirganda farq chiqqan kunning o'zini ham, undan
  keyingi kunning boshini ham ko'ring.

**Nosozlik.**
- Grafikda oxirgi kunlar yo'q — `failed_jobs` da `SnapshotKeshbekJob`, `reports` navbati ishlayaptimi. Tuzatgach keyingi
  tun o'zi to'ldiradi; kutmaslik uchun `php artisan analytics:keshbek-backfill` (yetishmagan kunlar `backfilled`).
- Oy kunlari yig'indisi oylik hisobotdan farq qilsa — oxirgi tungi ishga tushishdan keyin orqaga sanalgan harakat
  yozilgan; `analytics:keshbek-backfill` yoki keyingi tun tenglashtiradi.
- Promo-kodlardagi "yangi mijozlar" / "30 kunda qaytdi" — jadvalsiz, buyurtmalardan jonli (120 s kesh, hisoblash
  kesh qulfi ostida: bir vaqtdagi so'rovlar bitta hisobni kutadi); ish yo'q. Sonlar buyurtmalarning hozirgi holatidan
  o'qiladi — birinchi buyurtma qaytarilsa kamayadi (API.md).

## 42. Kampaniya kunlik jamlanmasi (T4, 17-qadam; agent B5)

**Nima.** `campaign_daily_stats` — kampaniyaning bir Toshkent kuni: `visits` (kampaniya havolasi bilan ochilgan Mini App
sessiyalari), `signups` va `phone_verified` (shu kuni yaratilgan, birinchi tegishi shu kampaniya bo'lgan hisoblar),
`first_orders`, `orders`, `gmv`, `commission` (kampaniya mijozlarining shu kuni bergan yetkazilgan buyurtmalari;
komissiya — ledgerdan, `OrderCommission`). Marketing → kampaniya hisoboti grafigi, ro'yxati va eksporti shundan o'qiydi
(`GET /admin/marketing/campaigns/report`, `/{id}/report`, `/admin/exports/campaigns`); restoranning o'z kampaniya
hisoboti undan faqat `visits` ni oladi. Shaxsiy ma'lumot yo'q (sonlar va summalar), RLS ostida emas. 30 kunlik pul
(`gmv_30d`, `commission_30d`) bu jadvalda emas — `user_attributions` × `platform_customer_stats` (39-bo'lim).

**Kalit.** `ANALYTICS_ATTRIBUTION_ENABLED` (berilmasa `ANALYTICS_ENABLED`). O'chiq: buyruqlar navbatga hech narsa
qo'ymaydi, ish darhol qaytadi (so'rovsiz), hisobotlar `collecting: false` va 0. "Do'st taklifi" va "Sayt" hisobotlari
jadvalsiz, jonli o'qiydi (kalitga bog'liq emas).

**Jadval** (`routes/console.php`, `App\Jobs\RefreshCampaignStatsJob`, `reports` navbati, vaqt chegarasi 120 s, ikki
urinish, oralig'i 30 s):

- har soat :23 da (Asia/Tashkent) — `analytics:campaigns-refresh`: bugungi kun;
- har kuni 00:53 da — `analytics:campaigns-refresh --night`: bugungacha 35 kun, har ish 7 kun (5 ta ish). Kunidan keyin
  yetkazilgan, bekor qilingan yoki qaytarilgan buyurtma, shuningdek maxfiylik so'rovi bilan o'chirilgan birinchi tegish
  (`user_attributions`) shu yerda tuzatiladi;
- har yakshanba 03:23 da (mijoz jamlanmalarining to'liq ishidan keyin, 39-bo'lim) — `analytics:campaigns-refresh --full`:
  kampaniya orqali birinchi ro'yxatdan o'tish kunidan bugungacha **hamma kunlar**, har ish 7 kun (yiliga ~52 ta ish).
  Sabab: 35 kundan kech qaytarilgan buyurtma mijozning "birinchi buyurtmasi"ni boshqa kunga ko'chiradi (D kunidagi
  buyurtma D+41 da qaytarilsa, D+40 dagi buyurtma birinchi bo'ladi) — tungi ish faqat D+40 ni qayta yozadi va
  `first_orders` ikki marta sanaladi; ikkala kunni faqat to'liq ish to'g'rilaydi. Yakshanbagacha kutmaslik uchun:
  `php artisan analytics:campaigns-refresh --full` yoki `analytics:campaigns-backfill`.

Har ish — bitta tranzaksiya, `pg_advisory_xact_lock('campaign_daily_stats')` ostida (qulfni ko'pi bilan 60 s kutadi —
`SET LOCAL lock_timeout`; kuta olmasa ish xato bilan tugaydi va 30 s dan keyin yana bir marta uriniladi, keyin navbatdagi
jadval o'zi takrorlaydi): kunlar qatorlari o'chiriladi va `INSERT ... SELECT` bilan qayta yoziladi (so'rov quruvchi
orqali; xom yozuv yo'q). Ikki marta ishlasa natija o'sha. Yozuvchi — ilova roli (navbat, konsol); DDL yo'q.

**Eski kunlarning tashriflari (`visits`).** `analytics_events` taxminan 3 oy saqlanadi (20-bo'lim,
`ANALYTICS_EVENTS_MONTHS`: joriy oy va undan oldingi ikkitasi, UTC oylari). Birinchi saqlangan oydan oldin boshlangan
kun qayta yozilganda (yakshanba ishi, `backfill`) `visits` **hech qachon kamaymaydi**: jadvaldagi son qolgan hodisalar
bergan sondan katta bo'lsa, o'sha son turadi (hodisalari o'chgan kun uchun bu — avval sanalgan son). Qolgan ustunlar
(`signups`, `orders`, `gmv`, ...) har doimgidek qayta sanaladi — buyurtmalar, birinchi tegishlar va ledger o'chmaydi.
Demak: eski kunning `visits` soni yo'qolmaydi, lekin **hech qachon qatori bo'lmagan** eski kun uchun tashriflarni
tiklab bo'lmaydi (hodisalar yo'q). Saqlangan oylar ichidagi kunlar hodisalardan qayta sanaladi (kamayishi ham mumkin:
maxfiylik so'rovi bilan o'chirilgan hodisalar).

**Maxfiylik so'rovi bilan birga ishlashi.** `AnalyticsErasure::forgetAttribution` birinchi tegishni o'chirishdan oldin
ikkala qulfni oladi — avval `platform_customer_stats`, keyin `campaign_daily_stats` (tartib hamma joyda shu; kampaniya
ishi faqat o'zinikini oladi, shuning uchun o'zaro qulflanish yo'q). Ishlab turgan kampaniya ishini kutadi (soniyalar),
keyingi ish odamni sanamaydi; 35 kundan eski kunlardan — yakshanba ishi bilan.

**Bir martalik to'ldirish** (deploydan keyin, navbati bilan: mijozlar → platforma mijozlari → **kampaniyalar** → keshbek;
39- va 41-bo'limlar):

```
docker compose exec -u www-data backend php artisan analytics:campaigns-backfill --dry-run
docker compose exec -u www-data backend php artisan analytics:campaigns-backfill
```

`--from=YYYY-MM-DD` — birinchi kun (standart: kampaniya orqali birinchi ro'yxatdan o'tish kuni; kampaniyalar undan
oldin bo'lmagan). Ishning o'z kodi, bir tranzaksiyada 7 kundan, eskisidan boshlab; faqat DML. To'xtab qolsa — chiqqan
oxirgi oraliq boshidan `--from` bilan davom ettiriladi; qayta ishga tushirish xavfsiz (qatorlar o'sha). Birinchi
ro'yxatdan o'tishdan oldingi `--from` o'sha kunga suriladi (undan oldin sanaydigan narsa yo'q). Mini App tashriflari
(`visits`): hodisalar 3 oy saqlanadi (`ANALYTICS_ENABLED`); undan eski kunlar uchun buyruq tashriflarni **qayta sanay
olmaydi va o'chirmaydi ham** — jadvalda bor son turadi, qatori bo'lmagan kun tashrifsiz yoziladi (yuqoridagi "Eski
kunlarning tashriflari").

**Nosozlik.**
- Hisobotda bugungi kun eskirgan (`computed_at`) — `failed_jobs` da `RefreshCampaignStatsJob`, `reports` navbati
  ishlayaptimi. Tuzatgach keyingi soat o'zi yozadi; kutmaslik uchun `php artisan analytics:campaigns-refresh`.
- `gmv_30d` / `gmv_all` / `commission_*` bo'sh (`null`, ekranda chiziqcha), lekin kunlik `gmv` bor — mijoz jamlanmasi
  o'chiq yoki hali ishlamagan (`ANALYTICS_CUSTOMERS_ENABLED`, `analytics:platform-customers-backfill`, 39-bo'lim);
  javobdagi `money_computed_at` jamlanma oxirgi marta qachon ishlaganini aytadi (`null` — hech qachon). Jamlanma tunda
  ishlaydi: bugungi buyurtmalar puli ertaga chiqadi. "Do'st taklifi"dagi `referred_first_orders` ham shu jamlanmadan
  (`first_orders_computed_at`; `null` bo'lsa jonli sanalgan).
- Kampaniya komissiyasi oylik hisobotdan farq qilsa — kampaniya raqami **buyurtma bo'yicha** (o'sha mijozlarning
  buyurtmalari), oylik hisobot **ledger oyi bo'yicha**: oy chegarasidan o'tgan qaytarish boshqa oyga tushadi; yig'indi
  teng (`CampaignStatsRollupTest::test_campaign_commission_is_the_ledgers_by_the_billing_rules`).
- 35 kundan eski kun noto'g'ri (kech qaytarish, `first_orders` ikki marta) — yakshanba ishi o'zi tuzatadi; kutmaslik
  uchun `analytics:campaigns-refresh --full` (navbat orqali) yoki `analytics:campaigns-backfill --from=<kun>` (konsolda).
  Ikkalasi ham eski kunlarning `visits` sonini saqlaydi.
- `failed_jobs` da `RefreshCampaignStatsJob` "lock timeout" (`55P03`) bilan — boshqa ish yoki maxfiylik so'rovi qulfni
  60 s dan uzoq ushlagan; ikkinchi urinish ham o'tmasa keyingi jadval takrorlaydi, qo'lda hech narsa kerak emas.

## 43. OFD marketpleys cheklari (F to'lqini)

**Nima.** Mini App va mobil ilovadagi onlayn to'langan buyurtma uchun fiskal chekni RIZQIM komissioner sifatida o'zi OFDga
yuboradi (texnik yo'riqnoma v6.5, 2.1-model). Chekni platformaning virtual fiskal moduli (VFM) sertifikati imzolaydi, har
qatorda restoranning STIRi/JShShIRi komitent sifatida turadi. POS cheklariga aloqasi yo'q. Hozircha emulyatorga qarshi
qurilgan: **OFD bilan sinalmagan va sukut bo'yicha o'chiq**. Hujjatlar: [fiscal/ofd/README.md](fiscal/ofd/README.md),
OFDga savollar: [fiscal/ofd/OFD_SAVOLLAR.md](fiscal/ofd/OFD_SAVOLLAR.md).

**Kalitlar (bayroqlar).** Ikkalasi ham yoqiq bo'lishi kerak:

- `OFD_MARKETPLACE_ENABLED` (`backend/.env`, sukut `false`) — bosh kalit. O'chiq: yangi buyurtmalar bu yo'lga tushmaydi,
  cheklar avvalgidek to'lov provayderi (Payme/Click/Paylov) orqali.
- Do'kon kaliti (`stores.fiscal_settings.ofd_marketplace.enabled`, sukut o'chiq) — faqat RIZQIM jamoasi yoqadi (boshqaruv
  markazi); egasining fiskal sozlamalar formasi uni o'zgartirmaydi.

Qolgan o'zgaruvchilar (`OFD_MARKETPLACE_*`, `OFD_TXKM_*`, `OFD_COMMISSIONER_TIN`, `OFD_TASNIF_URL`, `OFD_EMULATOR_*`)
izohlari bilan `backend/.env.example` da. O'zgartirgach: `docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler`.

**Qaysi buyurtma RIZQIM chekini oladi.** Yo'l buyurtma berilayotgan paytda bir marta tanlanadi va `orders.fiscal_route`
ga yoziladi (`ofd_marketplace` yoki `payment_provider`). `ofd_marketplace` faqat hammasi bajarilsa:

- bosh kalit yoqiq va platforma **hozir chek ro'yxatdan o'tkaza oladi**: faol va muddati tugamagan VFM, OFD imzoni rad
  etmagan (`signature` ogohlantirishi yo'q), OFD manzili yaroqli, kalit fayli o'qiladi va sertifikatga mos (kalit
  holati 60 soniyagacha keshlanadi). Birortasi yo'q bo'lsa yangi buyurtma provayder chekida qoladi;
- kanal Mini App yoki mobil ilova;
- to'lov click / payme / paylov (`OFD_MARKETPLACE_METHODS`) va pul **platforma hisobiga** tushadi (`payment_owner = PLATFORM`);
- do'konda fiskal chek yoqiq, do'kon kaliti yoqiq, STIR yoki JShShIR bor, komitent tekshiruvi `missing` demagan.

v1 da **naqd va keshbek kirmaydi**; do'konning o'z merchant hisobiga tushgan to'lov chekini provayder chiqaradi.

**Bir buyurtma — bir chek.** Keyingi hamma qadam bayroqlarni emas, saqlangan yo'lni o'qiydi: `ofd_marketplace` buyurtmada
Payme `detail` yubormaydi, Click va Paylov fiskal ishlari ishlamaydi, provayder cheki yozilmaydi. Sotuv cheki to'lov
tasdiqlanganda navbat orqali chiqadi (kalit `ofd:{paymentId}:sale`, do'kon ichida yagona), qayta urinish o'sha chek raqami
bilan ketadi. Qaytarish (to'liq yoki qisman) sotuv cheki ro'yxatdan o'tgach alohida qaytarish cheki bo'ladi. Bayroqni
keyin o'zgartirish berilgan buyurtmalarga ta'sir qilmaydi; berilgan buyurtmaning `fiscal_route` qiymati keyin
o'zgartirilmaydi (model saqlashda ham).

**Provayder baribir chek chiqarsa (Payme `SetFiscalData`).** OFD yo'lidagi buyurtma uchun Payme o'z chekini xabar qilsa,
bu bitta sotuvga ikki chek xavfi: to'lovga belgi qo'yiladi, `provider_receipt` (kritik) ogohlantirishi chiqadi va RIZQIM
cheki **hali OFDga qabul qilinmagan va javobsiz urinishi bo'lmasa** ushlab turiladi (yuborilmaydi). Javobsiz qolgan
(OFD'da bo'lishi mumkin) chek ushlanmaydi: u o'sha baytlar bilan yakunlanadi. Payme kabinetida chekni tekshirib, qaror
qiling:

```
docker compose exec -u www-data backend php artisan ofd:provider-receipt:resolve <to'lov id> --note="kim, nega"
docker compose exec -u www-data backend php artisan ofd:provider-receipt:resolve <to'lov id> --keep-held --note="..."
```

Birinchisi (xabar xato edi, provayder cheki yo'q) RIZQIM chekini qo'yib yuboradi; `--keep-held` (provayder cheki haqiqiy)
RIZQIM chekini umuman yubormaydi. Ikkalasi ham ogohlantirishni yopadi. **Pilotdan oldin Click, Payme va Paylov bilan
kelishing**: platforma hisobida `items` yuborilmagan to'lovga ular o'z chekini chiqarmasligi kerak.

### 43.1. Ishga tushirish tartibi (ega va jamoa)

1. OFD ("Yangi texnologiyalar") bilan shartnoma; test serveriga kirish, `txkm` login/paroli va OFD ildiz sertifikati olinadi.
2. OFDga **ishchi serverning tashqi IP manzilini** bering (ruxsat ro'yxati uchun; server O'zbekistonda, alohida relay kerak
   emas, `OFD_MARKETPLACE_PROXY` bo'sh qoladi). OFD tasdiqlaguncha test cheklar o'tmasligi mumkin.
3. Kalit papkasini tayyorlang (43.2) va `OFD_MARKETPLACE_ENV=test` qiling (bosh kalit hali `false`).
4. Kalit va so'rov (CSR). `--cn` — korxona nomi ro'yxatdagidek, `--uid` — RIZQIM bergan identifikator:
   ```
   docker compose run --rm --no-deps -v /etc/rizqim/ofd:/run/secrets/ofd backend \
     php artisan ofd:csr --cn="<korxona nomi>" --uid=rizqim-marketplace-1
   ```
   Ekrandagi CSR ni OFDga yuboring; kalit `<uid>.key` (yoki `--name=`) faylida qoladi.
5. Kelgan sertifikatni o'rnating va faollashtiring:
   ```
   docker compose cp ofd-test.pem backend:/tmp/ofd-test.pem
   docker compose exec -u www-data backend php artisan ofd:cert:install /tmp/ofd-test.pem --ofd-env=test
   docker compose exec -u www-data backend php artisan ofd:cert:activate <VFM raqami>
   ```
   Muhit `--ofd-env` bilan beriladi (`--env` emas, u artisanniki). Kalit avtomatik topiladi yoki `--key=<nom>`.
   VFM raqami — sertifikatdagi CN, o'rnatish buyrug'i uni chop etadi.
6. Sinov cheklari (sotuv, qaytarish, avans, avans qaytarish, kredit, kredit qaytarish va boshqalar):
   ```
   docker compose exec -u www-data backend php artisan ofd:test-receipts --store=<demo do'kon id> --force
   docker compose cp backend:/var/www/html/storage/app/ofd/test-receipts ./ofd-namunalar
   ```
   (`--mxik=`, `--package=`, `--name=`, `--out=` ixtiyoriy; `production` muhitida ishlamaydi.) `--force` — "bu demo
   do'kon" degan tasdiq: usiz buyruq ishlamaydi, chunki namunalar shu do'kon nomidan chiqadi. Haqiqiy restoranni
   bermang. Namuna cheklar yozilgan paytdanoq "fiskal emas" deb belgilanadi (mijozga hech qachon ko'rsatilmaydi, muhit
   keyin production bo'lsa ham). Har JSON, OFD javobi va chek havolasi saqlanadi. Chiqishdagi "QQS qoidasi"ni OFD bilan tasdiqlang (43.6).
7. OFD xulosasi (har VFM uchun yillik to'lov) → Soliq qo'mitasi reyestriga ariza.
8. Production: yangi CSR (yangi `--name`) → OFD/reyestr bergan production sertifikati → `ofd:cert:install <fayl> --ofd-env=production`
   → `ofd:cert:activate`. `backend/.env`: `OFD_MARKETPLACE_ENV=production`, `OFD_MARKETPLACE_BASE_URL` (https, OFD beradi;
   `OFD_TXKM_URL` va `OFD_TASNIF_URL` ham faqat https — aks holda so'rov yuborilmaydi va `app:check-production` o'tmaydi),
   `OFD_MARKETPLACE_CA_FILE` (masalan `/run/secrets/ofd/ofd-root.pem`), `OFD_TXKM_LOGIN/PASSWORD`, `OFD_COMMISSIONER_TIN`,
   so'ng `OFD_MARKETPLACE_ENABLED=true`.
9. `docker compose exec -u www-data backend php artisan app:check-production`. Bosh kalit yoqiq bo'lsa u faol VFM, unga mos
   kalit fayli va manzilsiz, productionda esa `production` muhiti, emulyator bo'lmagan VFM va o'qiladigan CA faylisiz
   **ilovani ishga tushirmaydi**. Muddati tugagan sertifikat faqat ogohlantirish (buyurtmalar provayder chekiga o'tadi).
10. Do'konlarni birma-bir: restoran my.soliq.uz da RIZQIM STIRini **komissioner** qilib ro'yxatdan o'tkazadi →
    `php artisan ofd:komitent-check --store=<id>` (komitent, QQS holati, MXIK/qadoq kodlari) → kamchiliklar tuzatiladi →
    do'kon kaliti yoqiladi. `txkm` login bo'lmaguncha komitentni jamoa qo'lda tasdiqlaydi. Avval bitta restoran, bitta
    haqiqiy buyurtma va bitta qaytarish; keyin kengaytiriladi.
    Bularning hammasi boshqaruv markazida ham bor: POS va obunalar → **OFD marketpleys** → Ovqatxonalar («Hamma
    ovqatxonalar»dan qidiring): «Hozir tekshirish», «Yoqish»/«O'chirish» va «Komitentni qo'lda tasdiqlash»
    (`stores.manage`, sabab yoziladi). STIR/JShShIR yo'q ovqatxona yoqilmaydi. Ega o'z holatini va nima qilish
    kerakligini partner web → Fiskal → Fiskal tayyorlik sahifasidagi kartada ko'radi (faqat o'qish).

**O'chirish.** `OFD_MARKETPLACE_ENABLED=false` (yoki do'kon kaliti): yangi buyurtmalar provayder yo'liga qaytadi,
`ofd_marketplace` deb berilganlari o'z yo'lida tugaydi. Bosh kalit o'chiq paytda ogohlantirish, komitent tekshiruvi va
kunlik hisobot ham jim — qolgan kunlarni `ofd:daily-report --date=<kun> --force` bilan yuboring.

### 43.2. Kalit bilan ishlash

- Yopiq kalit faqat serverda, `OFD_MARKETPLACE_KEY_DIR` (sukut `/run/secrets/ofd`) da: repozitoriyda, image'da,
  `storage/app` da, bazada, logda va zaxira arxivlarida **yo'q**. Bazada faqat sertifikat va kalit fayli nomi.
- Compose fayllarida bu papka ulanmagan (`docker-compose.yml` da faqat izohga olingan namuna bor): serverda o'zingiz qo'shing.
  ```
  sudo install -d -m 0700 -o 82 -g 82 /etc/rizqim/ofd      # 82 — konteynerdagi www-data
  ```
  `docker-compose.override.yml` (compose `-f` bilan ishga tushirilsa, uni ham `-f` ga qo'shing):
  ```yaml
  services:
    backend:       { volumes: ["/etc/rizqim/ofd:/run/secrets/ofd:ro"] }
    queue:         { volumes: ["/etc/rizqim/ofd:/run/secrets/ofd:ro"] }
    queue-reports: { volumes: ["/etc/rizqim/ofd:/run/secrets/ofd:ro"] }
    scheduler:     { volumes: ["/etc/rizqim/ofd:/run/secrets/ofd:ro"] }
  ```
  Yozish huquqi bilan faqat `ofd:csr` uchun bir martalik `docker compose run -v ...` (43.1, 4-qadam).
- `ofd:csr` faylni `0600` bilan yaratadi va mavjud faylni hech qachon qayta yozmaydi.
- Kalit papkasining serverdagi yo'li boshqaruv markazi, API javobi va ogohlantirish matnida **ko'rsatilmaydi** (faqat fayl
  nomi va "server sozlamasi `OFD_MARKETPLACE_KEY_DIR`"). To'liq yo'l faqat backend logida: `OFD marketplace: the VFM
  private key is missing` (10 daqiqada ko'pi bilan bir marta).
- Kalitning alohida nusxasini egasi xavfsiz (oflayn, shifrlangan) joyda saqlaydi: u ilova zaxirasiga tushmaydi.
  Yo'qolsa — yangi CSR va sertifikat; oshkor bo'lsa — darhol OFDga xabar bering.

**Sertifikatni almashtirish (har yili).** Ogohlantirish 30 kun oldin chiqadi. `ofd:csr ... --name=<yangi nom>` →
OFD → `ofd:cert:install` → `ofd:cert:activate`. Yangi VFM 1-raqamdan boshlaydi, eskisi chiqariladi. Javobsiz qolgan
cheklar eski VFM orqali yakunlanadi (`ofd:cert:activate` sonini aytadi): **eski kalit faylini ular tugamaguncha
o'chirmang**. Eski sertifikat muddati undan oldin tugasa, ular `failed` bo'ladi va qo'lda tekshiriladi.

### 43.3. Kuzatuv: `ofd_marketplace` ogohlantirishi

Monitoring → «OFD marketpleys: sertifikat, tayyorgarlik va cheklar». Bosh kalit o'chiq bo'lsa jim. Buyurtma va to'lovlarni
to'xtatmaydi.

| Mavzu | Ma'nosi | Nima qilinadi |
|---|---|---|
| `certificate` | Sertifikat 30 kundan (ogohlantirish) yoki 7 kundan (kritik) kam qoldi yoki tugagan | Almashtirish (43.2). Tugagan bo'lsa yangi buyurtmalar provayder chekida |
| `terminal` | Muhit uchun faol VFM yoki OFD manzili yo'q (manzil https emas) | `ofd:cert:install`/`activate`; `OFD_MARKETPLACE_ENV`, `_BASE_URL`. Tuzatilguncha **yangi buyurtmalar provayder chekida** |
| `key` | Kalit fayli yo'q, o'qilmaydi yoki sertifikatga mos emas | Volume, egalik (uid 82), ruxsat, fayl nomi (yo'l backend logida). Yangi buyurtmalar provayder chekida; berilganlarining cheki kutib turadi |
| `signature` | OFD imzoni rad etdi (kod 5), keyin birorta chek o'tmagan | Sertifikat muddati/bekor qilinganini OFDdan so'rang; kerak bo'lsa yangi sertifikat. Birinchi chek o'tguncha yangi buyurtmalar provayder chekida |
| `missing_receipts` | To'langan OFD buyurtmasining sotuv cheki yo'q yoki tuzib bo'lmagan (oxirgi 7 kun) | `ofd:reconcile` ularni har soatda qayta navbatga qo'yadi. Qolganlari: OFD marketpleys → To'xtab qolgan sotuvlar → kamchilikni tuzatib «Qayta tuzib yuborish» |
| `manual_refund` | Bekor qilingan Click/Payme buyurtmasi: pul qo'lda qaytariladi, qaytarish cheki chiqmagan | Pulni provayder kabinetida qaytaring, so'ng OFD marketpleys → To'xtab qolgan sotuvlar → «Qo'lda qaytarilgan» → «Qaytarish chekini chiqarish» (43.4) |
| `provider_receipt` | Kritik. Provayder (Payme) OFD yo'lidagi to'lovga o'z chekini xabar qildi: ikki chek xavfi | Provayder kabinetida tekshirib `ofd:provider-receipt:resolve` (43-bo'lim boshi); provayder bilan sozlamani tuzating |
| `komitent` | Yoqilgan do'kon komitentlar ro'yxatidan chiqib qolgan | Restoran my.soliq.uz da qayta ro'yxatdan o'tsin; yangi buyurtmalari provayder chekida |
| `daily_report` | Kunlik hisobot 6 soatdan ortiq qabul qilinmagan | Xatoni ko'ring, tuzating, `ofd:daily-report --date=<kun> --force` |

`scheduler` ishlari (Toshkent vaqti):

- `ofd:daily-report` — har soat :20 da. 00:20 dagisi tugagan kunni yuboradi, keyingilari qabul qilinmaganini (oxirgi 7 kun:
  `OFD_MARKETPLACE_DAILY_REPORT_DAYS`, 1..31; bir xil raqamlar bilan ko'pi bilan 24 urinish) va raqamlari o'zgargan kunni
  qayta yuboradi (raqamlar o'zgarsa urinishlar hisobi yangidan boshlanadi). Cheksiz kun yuborilmaydi.
  `OFD_MARKETPLACE_DAILY_REPORT=false` — o'chirish.
- `area-demand:sweep` — har kecha 03:40 (X7 to'lqini, `scheduler`; OFD'ga aloqasi yo'q, shu soatdagi boshqa ish sifatida
  shu yerda yozilgan). «Restoran ochilsa xabar bering» so'rovlarining xavfsizlik to'ri: har ochiq so'rov nuqtasi do'konlar
  ro'yxatiga qayta solinadi, endi yetkazib beriladigan nuqta egasiga Telegram'da bir marta yoziladi va so'rov yopiladi
  (odatdagi yo'l — filial yoki do'kon o'zgarganda navbatga qo'yiladigan `NotifyAreaDemand`; bu buyruq u o'tkazib
  yuborganini topadi). Yopilgan so'rov 90 kundan keyin kunlik `model:prune` bilan o'chadi. Qo'lda:
  `docker compose exec -u www-data scheduler php artisan area-demand:sweep` (takrorlash xavfsiz: xabar bir marta ketadi).
  `AREA_DEMAND_ENABLED=false` (`backend/.env`) yangi so'rovlarni to'xtatadi (tugma ko'rinmaydi, `POST /area-demand` 503);
  saqlanganlari baribir javob oladi, bekor qilinadi va shu buyruq bilan yopiladi. Bitta do'kon kuniga ko'pi bilan
  `AREA_DEMAND_STORE_DAILY_CAP` (200) ta so'rovni yopadi, qolgani keyingi kechaga qoladi. Logda
  `area demand: a store reached its daily cap` (`critical`, `store_id`) chiqsa: o'sha do'kon filialining yetkazish
  radiusi xizmat ko'rsatadigan hududidan ancha keng bo'lishi mumkin — Ovqatxonalar kartasidan filial radiusini tekshiring.
- `ofd:komitent-check` — har kecha 03:40. `txkm` javob bermasa holat o'zgarmaydi. Do'konlar ro'yxatdan o'tgan paytda
  `txkm` **bo'sh ro'yxat** qaytarsa, bu javob deb olinmaydi (hech kim `missing` bo'lmaydi), xato sifatida ko'rsatiladi.
- `ofd:reconcile` — har soat :50 da. Oxirgi 7 kunda (`OFD_MARKETPLACE_RECONCILE_DAYS`) to'langan, yo'li `ofd_marketplace`
  bo'lgan, lekin sotuv cheki umuman yozilmagan to'lovlarni topadi (navbat ishi yo'qolgan, worker o'chgan) va chek ishini
  qayta navbatga qo'yadi; `blocked` bo'lganlarini qayta tekshiradi. Kalit `ofd:{paymentId}:sale` bir xil, shuning uchun
  ikki marta chek chiqmaydi. Bosh kalit o'chiq bo'lsa hech narsa qilmaydi. Qo'lda: `ofd:reconcile [--dry-run] [--force]`.

### 43.4. Xatolar va qayta urinish

Chek xatosi buyurtma, to'lov yoki qaytarishni **hech qachon to'xtatmaydi**: chek `pending` (o'zi qayta uriniladi: 30 s,
1, 2, 5, 10, 30 daqiqa, keyin har soatda, 12 urinish) yoki `failed` bo'ladi. `failed` cheklar boshqaruv markazining fiskal
cheklar ro'yxatida; sababini tuzatib «Qayta yuborish». OFD cheklarining o'z jurnali (VFM, chek raqami, OFD javobi,
fiskal belgi) — POS va obunalar → **OFD marketpleys** → Cheklar jurnali; «Qayta yuborish» u yerda ham bor.

- Qayta uriniladi: javob yo'q, kod 1, 4, 11, 20, 21, noma'lum kod, 5 (imzo/sertifikat), qaytarish chekida 12.
  Yo'riqnomada yo'q (noma'lum) kod chek raqami haqida hech narsa demaydi: bunday urinish **javobsiz** hisoblanadi
  (jurnalda «OFD'da bo'lishi mumkin»), keyin kelgan rad javobi ham shu belgini qoldiradi.
- Kod 100 (`Time` 24 soatdan eski): raqam OFD'da bo'lishi mumkin **bo'lmasa** vaqt yangilanadi, qayta imzolanib o'sha
  raqam bilan ketadi. Raqam OFD'da bo'lishi mumkin bo'lsa (oldingi urinish javobsiz qolgan) vaqt **yangilanmaydi**:
  yangi vaqtli hujjat boshqa hujjat, OFD esa shu raqamni eski hujjat bilan ushlab turgan bo'lishi mumkin. Chek `failed`
  bo'ladi («...OFD chek vaqtini 24 soatdan eski deb qaytardi (kod 100)...»), jurnalda «Javobsiz urinishdan so'ng rad
  etilgan». Tartib: OFD/soliq kabinetida shu VFM va chek raqamini tekshiring. Ro'yxatda bo'lsa — chek bor, qayta
  chiqarmang. Bo'lmasa «Qayta yuborish» baribir o'sha (eski vaqtli) baytlarni yuboradi va yana kod 100 qaytadi: bunday
  sotuv tizim orqali yakunlanmaydi, OFD bilan kelishib qo'lda hal qilinadi (ishlab chiquvchiga murojaat). 24 soatdan
  uzoq, javobsiz (timeout) OFD uzilishidan keyin shunday cheklar ko'payishi mumkin — uzilish paytida `ofd_marketplace`
  ogohlantirishini kuzating.
- Rad etiladi (`failed`): 2, 3 (imzolangan konteyner — kod/sozlama xatosi, jamoaga), 6, 10 (maydon qiymati), 30 (MXIK
  kodi), 101, sotuv chekida 12.
- Chek umuman tuzilmasa (MXIK, qadoq kodi, STIR yo'q) to'lovda `blocked` va kamchilik kodi turadi. Bunday buyurtmaga
  provayder ham chek chiqarmaydi: ma'lumotni to'ldirib, jamoaga xabar bering. Shuning uchun do'konni yoqishdan oldin
  10-qadamdagi tekshiruv toza bo'lsin.
- **«Qayta tuzib yuborish»** (OFD marketpleys → To'xtab qolgan sotuvlar yoki jurnal): ma'lumot tuzatilgach chek
  buyurtmadan qaytadan tuziladi va yangi chek sifatida yuboriladi. Faqat chek umuman tuzilmagan (`blocked`) yoki OFD uni
  uzil-kesil rad etgan (masalan kod 30) bo'lsa ishlaydi; qabul qilingan yoki javobsiz qolgan chek uchun server rad etadi.
  Qayta tuzilgandan keyin eski chek qayta yuborilmaydi (yuborish paytida ham tekshiriladi), qaytarish cheki esa yangi
  chekka bog'lanadi.
  - **Bir marta javobsiz qolgan raqam abadiy "OFD'da bo'lishi mumkin"**: keyingi urinishda OFD uni rad etsa ham
    (jurnalda «Javobsiz urinishdan so'ng rad etilgan»), bunday sotuv qayta tuzilmaydi — faqat «Qayta yuborish»
    (o'sha baytlar). Jurnalda «OFD'da bo'lishi mumkin (rad etilganlar ham)» filtri shularni ko'rsatadi.
  - To'lov `refunded` holatiga o'tgan bo'lsa (to'liq qaytarilgan) sotuv cheki qayta tuzilmaydi: sotuv ham, qaytarish
    ham OFDda yo'q, bu holat qo'lda (OFD/soliq kabineti orqali) hal qilinadi.
  - Chek ayni paytda yuborilayotgan bo'lsa server `in_progress` deb rad etadi: bir daqiqadan keyin qayta urining.
  - «Qayta tuzib yuborish» va eski chekning yuborilishi bir-birini kutadi (chek qatori qulfi ostida): qayta tuzish
    oldin ulgursa eski chek yuborilmaydi, yuborish oldin ulgursa raqam «OFD'da bo'lishi mumkin» bo'ladi va qayta
    tuzish rad etiladi. Eski chek o'rniga yangisi tuzilgan paytda uning raqamida javobsiz urinish qolgan bo'lsa, raqam
    «rad etilgan», lekin «OFD'da bo'lishi mumkin» belgisi bilan qoladi.
  - «bu chek ustida boshqa urinish ishlamoqda» xatosi: bitta chekka ikki urinish to'qnashdi (biri ijara muddatidan
    o'tib qotib qolgan). To'qnashgan urinish hech narsa yubormaydi va jurnalni o'zgartirmaydi; chek o'zi qayta
    uriniladi, qo'lda hech narsa qilish shart emas.
  - Rad etilgan urinishlar ham auditga yoziladi (rad sababi kodi bilan).
- **Bekor qilingan Click/Payme buyurtmasi (qo'lda qaytarish).** Bu provayderlarda pul avtomatik qaytmaydi: to'lov
  `paid` holatida qoladi (`manual_refund_required`), OFD'da esa sotuv cheki turadi. `manual_refund` ogohlantirishi
  chiqadi. Tartib: (1) pulni provayder kabinetida mijozga qaytaring; (2) OFD marketpleys → To'xtab qolgan sotuvlar →
  «Qo'lda qaytarilgan» → **«Qaytarish chekini chiqarish»** (`stores.manage`, qayta tasdiqlash, sabab; auditga
  yoziladi). To'liq summaga bitta qaytarish cheki chiqadi (kalit bir xil: ikki marta bosilsa ham bitta chek). Sotuv
  cheki hali ro'yxatdan o'tmagan bo'lsa server rad etadi — avval sotuv chekini yakunlang.
- OFD javobidagi matnda (Message) 9–12 xonali raqamlar (telefon, STIR) saqlashdan oldin `•••` bilan yopiladi.

**"OFD'da ro'yxatdan o'tgan bo'lishi mumkin".** So'rov ketgan, javob kelmagan. **Hech narsa qilishdan oldin** OFD/soliq
kabinetida shu VFM va chek raqamini qo'lda tekshiring (ikkalasi xato matnida yoki jurnalda). Ro'yxatda bo'lsa, qayta chek
chiqarmang; bo'lmasa OFD bilan kelishib qayta yuboring («Qayta yuborish» avvalgi hujjatni o'zgarishsiz yuboradi, shuning
uchun OFD o'sha chekning javobini qaytaradi; bunday chek «Qayta tuzib yuborish»ga qo'yilmaydi). Tekshirmasdan sertifikat almashtirish yoki yangi chek — ikki
marta chek xavfi.

### 43.5. Emulyator (lokal va staging)

Emulyator OFD o'rnida javob beradi, hech narsani ro'yxatdan o'tkazmaydi, cheklari mijozga ko'rsatilmaydi.

```
OFD_EMULATOR_ENABLED=true
OFD_MARKETPLACE_ENV=emulator
OFD_MARKETPLACE_BASE_URL=http://backend/_ofd-emulator
```

Manzil backendning **ichki** manzili bo'lsin: Mini App nginx faqat `/api/` ni uzatadi, `APP_URL/_ofd-emulator` yetib
bormasligi mumkin. Keyin: `ofd:csr` → `ofd:emulator:issue-cert <csr fayli> --out=<sertifikat>` (CSR ni `ofd:csr --out=` yozadi)
→ `ofd:cert:install <sertifikat> --ofd-env=emulator` → `ofd:cert:activate`. Emulyatorda `OFD_COMMISSIONER_TIN` ni bo'sh
qoldiring: aks holda tungi tekshiruv bo'sh emulyator ro'yxatidan do'konlarni `missing` deb belgilaydi.
**Productionda hech qachon**: `APP_ENV=production` da `OFD_EMULATOR_ENABLED=true` bo'lsa `app:check-production` o'tmaydi.

**Ikki o'rnatma (masalan staging va ishchi server, yoki ikki staging) bitta test VFM ni ishlatmasin:** chek raqamlari har
bazada alohida sanaladi va to'qnashadi.

### 43.6. QQS qoidasi va maxfiylik

- Qator QQSi: `OFD_MARKETPLACE_VAT_BASE` (`gross` | `net`) va `OFD_MARKETPLACE_VAT_ROUNDING` (`floor` | `half_up`).
  Sukut `gross` + `floor` — yo'riqnoma misollaridagidek, chegirmadan oldingi narxdan. Kassa qoidasi `net` + `half_up`,
  shuning uchun OFDga ketgan QQS kassadagi `vat_total` dan farq qilishi mumkin. **Sinov cheklarida OFD bilan tasdiqlang.**
- Xaridorning telefoni (`ExtraInfo`) OFDga ketadi va yuborilgan JSON bilan birga `ofd_marketplace_receipts` jurnalida
  qoladi. Bu fiskal hisob yozuvi sifatida saqlanadi: maxfiylik so'rovlari bilan o'chirilmaydi va avtomatik tozalanmaydi.
  API javoblarida ko'rsatilmaydi.

## 44. A2 (ombor daftari) relizini joylashdan oldin

`2026_12_30_100150_bind_recipes_to_their_store` migratsiyasi retsept, uning qatorlari va ular ko'rsatgan narsalar
**bitta do'konniki** bo'lishini bazada majburlaydi. Buni buzadigan qator topilsa, migratsiya hech narsani o'zgartirmasdan
xato bilan to'xtaydi va **backend konteyneri ishga tushmaydi**. Shuning uchun relizdan oldin production bazasida quyidagi
(faqat o'qiydigan) so'rovlarni ishga tushiring:

```bash
docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
```

```sql
-- recipe_lines of another store than their recipe
SELECT l.id FROM recipe_lines l JOIN recipes r ON r.id = l.recipe_id WHERE l.store_id <> r.store_id ORDER BY 1 LIMIT 50;

-- recipe_lines naming another store's ingredient
SELECT l.id FROM recipe_lines l JOIN ingredients i ON i.id = l.ingredient_id WHERE l.store_id <> i.store_id ORDER BY 1 LIMIT 50;

-- recipes of another store's prepared ingredient
SELECT r.id FROM recipes r JOIN ingredients i ON i.id = r.ingredient_id WHERE r.store_id <> i.store_id ORDER BY 1 LIMIT 50;

-- recipes of another store's dish
SELECT r.id FROM recipes r JOIN products p ON p.id = r.product_id WHERE r.store_id <> p.store_id ORDER BY 1 LIMIT 50;

-- recipes of another store's variant
SELECT r.id FROM recipes r JOIN product_variants v ON v.id = r.product_variant_id JOIN products p ON p.id = v.product_id WHERE r.store_id <> p.store_id ORDER BY 1 LIMIT 50;

-- recipes of another store's modifier
SELECT r.id FROM recipes r JOIN modifiers m ON m.id = r.modifier_id JOIN modifier_groups g ON g.id = m.modifier_group_id WHERE r.store_id <> g.store_id ORDER BY 1 LIMIT 50;
```

Hammasi bo'sh bo'lsa, joylayvering. Biror so'rov `id` qaytarsa, **avval o'sha qatorlarni qo'lda tuzating** (har birining
qaysi do'konga tegishli ekanini odam hal qiladi: migratsiya ham, bu qo'llanma ham avtomatik o'zgartirmaydi), so'rovlar
bo'sh qaytishiga ishonch hosil qiling, keyin joylang.

## 45. Fon ishchilari: sweep va hisobotlar navbati (S to'lqini)

Dalil: [scale/RESULTS_A.md](scale/RESULTS_A.md), 6-bo'lim, 5- va 6-tuzatish.

### 45.1. Nima o'zgardi

| Navbat | Xizmat (`docker compose`) | Nima ishlaydi | Protsessor chegarasi |
|---|---|---|---|
| `default`, `broadcasts` | `queue` | Telegram xabarlari, push, fiskal qayta urinish, Reverb eventlari | yo'q |
| `reports` | `queue-reports` | Egalarning kechki hisoboti (`SendOwnerDailyReport`, soniyasiga 5 ta), CSV eksport, statistika yig'malari | `cpus: 0.75`, `cpu_shares: 256` |
| `sweep` (**yangi**) | `queue-sweep` (**yangi**) | Tannarx va ombor hisobi: `App\Jobs\CostSoldLines` (`costing:sweep` har 5 daqiqada, `--catch-up` 04:17 da, qo'lda `--from`) | `cpus: 0.5`, `cpu_shares: 256` |
| `photos` (keyin qo'shildi) | `queue-photos` (ikkita ishchi: `QUEUE_PHOTOS_WORKERS`) | Rasmdan o'qish: `App\Jobs\ReadMenuPhoto` ([MENU_PHOTO.md](MENU_PHOTO.md)), `ReadStockPhoto` ([STOCK_PHOTO.md](STOCK_PHOTO.md)). Bitta rasm 4 daqiqagacha, deyarli hammasi javob kutish | har ishchiga `cpus: 0.25`, `cpu_shares: 256` |

- **Nega ajratildi.** Sweep va kechki hisobotlar bitta `reports` navbatida, bitta ishchida edi. 1000 ta retseptli do'konda
  kechki hisobotlar 8–10 daqiqa oladi (taxmin) va shu vaqtda 5 daqiqalik sweep kutar edi. Endi ular bir-birini kutmaydi.
- **Hisobotlar tezligi o'zgarmadi:** `REPORTS_DAILY_RATE_PER_SECOND` (5) avvalgidek.
- **Navbat nomi:** `backend/.env` dagi `SWEEP_QUEUE` (standart `sweep`; `config/queue.php` → `sweep.queue`). Uni
  o'zgartirsangiz `queue-sweep` buyrug'idagi `--queue=` ni ham o'zgartiring (`docker-compose.override.yml`). O'zgartirish
  odatda kerak emas.
- **`sweep` ulanishi (`retry_after`).** Navbat band qilingan vazifani `retry_after` soniyadan keyin boshqa ishchiga
  qayta beradi. Standart ulanishda bu 180 s (`REDIS_QUEUE_RETRY_AFTER`, `SendOrderReport` 120 s ga mo'ljallangan), sweep
  vazifasi esa 240 s gacha ishlashi mumkin: ikki sweep ishchisi bo'lsa uzoq ishlayotgan vazifa ikkinchi marta olinib,
  `MaxAttemptsExceeded` bilan yiqilar va do'konning yagona qulfi bo'shar edi. Shuning uchun `queue-sweep` alohida
  ulanish orqali o'qiydi: `queue:work sweep --queue=sweep`. `sweep` ulanishi (`backend/config/queue.php`) standart
  ulanishning o'zi (`QUEUE_CONNECTION` ga ergashadi: o'sha Redis, o'sha ro'yxatlar yoki `jobs` jadvali), faqat
  `retry_after` = `SWEEP_QUEUE_RETRY_AFTER` (standart **300 s**; 300 dan kichik qiymat 300 deb olinadi). Tartib:
  vazifa 240 s < ishchi `--timeout` 250 s < `stop_grace_period` 260 s < `retry_after` 300 s. `/health` va Monitoring
  navbatni avvalgidek ko'radi (kalitlar o'zgarmagan). `docker-compose.override.yml` da `queue-sweep` ning `command` ini
  o'zgartirgan bo'lsangiz, unga `sweep` ulanish nomini qo'shing (`queue:work sweep ...`), `--timeout` ni esa
  `retry_after` dan kamida 30 s kichik saqlang.
- **`photos` ulanishi** xuddi shunday tuzilgan. Tartib: o'quvchi 240 s < vazifa 280 s < `--timeout` 300 s < `stop_grace_period`
  310 s < `retry_after` 360 s. Deploy yoki to'xtatish paytida rasm o'qilayotgan bo'lsa, `queue-photos` uni tugatguncha (ko'pi
  bilan 5 daqiqa) kutiladi. `scripts/pitr-switch.sh` esa uni 10 soniyada to'xtatadi: o'sha rasmni restoran qayta oladi.
- **`queue-sweep` ishlamasa** sotuv, to'lov, yopish va cheklar to'xtamaydi (ular sweep'ni chaqirmaydi va kutmaydi). Faqat
  tannarx va ombor qoldig'i orqada qoladi; ishchi qaytgach hisob o'zi yetib oladi (5 daqiqalik ish oxirgi kunlarni,
  04:17 dagi `--catch-up` 35 kunni ko'radi). Har do'konga bir vaqtda bitta vazifa turadi, shuning uchun navbat cheksiz
  o'smaydi.

### 45.2. Deploy'da nima qilish kerak (bir marta)

1. **Yangi xizmat o'zi ko'tariladi:** `docker-compose.yml` va `docker-compose.images.yml` da `queue-sweep` bor, odatdagi
   deploy (`infra/deploy/deploy.sh` yoki `docker compose up -d`) uni yaratadi. Qo'shimcha obraz kerak emas (backend
   obrazi). **Serverda compose fayllari ham yangilanganiga ishonch hosil qiling:** yangi kod eski compose bilan ishga tushsa,
   sweep vazifalari `sweep` navbatiga tushadi, lekin uni hech kim o'qimaydi (15 daqiqadan keyin «Sweep navbati
   kechikmoqda» ogohlantirishi chiqadi).
2. **Env:** hech narsa shart emas. Ixtiyoriy: `backend/.env` da `SWEEP_QUEUE=sweep`. Navbat chegaralari (`HEALTH_*`): 45.5.
3. **Tekshirish:**
   ```bash
   docker compose ps queue queue-reports queue-sweep          # uchalasi ham running
   docker compose logs --tail=20 queue-sweep                  # 5 daqiqa ichida "App\Jobs\CostSoldLines ... DONE"
   docker compose exec -u www-data backend php artisan costing:sweep   # "N store(s) queued"
   ```
   `/health` (ichki tarmoqdan yoki `X-Health-Token` bilan): `checks.queue.sweep_backlog` bir necha soniyada 0 ga qaytadi.
4. **Deploy paytida `reports` navbatida qolgan eski sweep vazifalari** yo'qolmaydi: ularni `queue-reports` bajaradi.
5. **Boshqaruv markazi → Monitoring → Qoidalar:** ikki yangi qoida o'zi paydo bo'ladi («Sweep navbati kechikmoqda»,
   «Hisobotlar navbati kechikmoqda»), yoqiq, Telegram bilan. Chegaralarni shu yerda o'zgartirasiz.
6. **`docker-compose.override.yml` ishlatsangiz** (masalan OFD kaliti papkasi, 43.2): `queue-reports` ga yozilgan
   sozlama `queue-sweep` ga kerak emas: u faqat tannarx va ombor hisobini bajaradi (chek imzolamaydi, Telegram'ga yozmaydi).

**Orqaga qaytarish (ishchisiz):** `backend/.env` da `SWEEP_QUEUE=reports`, so'ng
`docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler`: sweep yana `reports` navbatiga
tushadi va uni `queue-reports` bajaradi (avvalgidek); `queue-sweep` bo'sh turadi. `queue-reports` standart ulanish
orqali o'qiydi (`retry_after` 180 s): **bitta** `queue-reports` ishchisi bilan bu xavfsiz (band vazifani boshqa hech kim
olmaydi); bir nechta `queue-reports` ishchisi ishlatsangiz `backend/.env` ga `REDIS_QUEUE_RETRY_AFTER=300` ham yozing.

**Sweep ishchisi yo'q kodga (S to'lqinidan oldingi relizga) qaytish:** `infra/deploy/deploy.sh rollback` eski compose
fayllarini ham qaytaradi, ularda `queue-sweep` yo'q, eski kod esa `sweep` navbatini o'qimaydi. Qaytishdan **oldin**
`backend/.env` da `SWEEP_QUEUE=reports` qilib `scheduler` ni qayta yarating
(`docker compose up -d --force-recreate scheduler`) va `sweep` navbati bo'shashini kuting (`/health` da
`sweep_backlog` 0: `queue-sweep` ularni bajarib, qulflarini bo'shatadi). Kutib bo'lmasa navbatni qo'lda bo'shatish
mumkin: `docker compose exec -u www-data backend php artisan queue:clear redis --queue=sweep --force`.
Bajarilmay qolgan yoki qo'lda o'chirilgan vazifaning yagona qulfi (do'konga bittadan, `CostSoldLines::UNIQUE_SECONDS`)
bo'shamaydi: u o'sha do'kon uchun yangi sweep navbatga qo'yilishini **bir soatgacha** to'sadi (`costing:sweep`
«already waiting» deydi). Sotuv, to'lov va cheklarga ta'siri yo'q; bir soatdan keyin navbatdagi 5 daqiqalik ish o'zi
yetib oladi (04:17 dagi `--catch-up` 35 kunni ko'radi).

### 45.3. Protsessor chegarasi (4 yadro / 8 GB server)

O'lchov (`A_backlog`): 2 kunlik to'xtashdan keyingi qayta hisob (24 198 qator) 14,9 soniya bitta yadroni 100 % band qildi
va shu paytda kassa p50 66 → 122 ms, buyurtma p95 122 → 296 ms bo'ldi (qulf kutish 0: sabab faqat protsessor).

- Hisob ([SERVER_SETUP.md](SERVER_SETUP.md)): 100 do'konda php-fpm ~2 yadro, baza ~0,7 yadro, zaxira ~1,3 yadro. Ikki fon
  ishchisi birga shu zaxiraga sig'adi: `queue-reports` 0,75 + `queue-sweep` 0,5 = **1,25 yadro** (`cpus`, qattiq chegara).
  `queue-photos` ning har ishchisiga 0,25 yadro berilgan (ikkitasi 0,5), amalda deyarli ishlatmaydi: vaqti tashqi xizmat javobini kutishda o'tadi.
- Ishchi bitta jarayon, shuning uchun `cpus: 1` hech narsani cheklamas edi; chegara 1 dan past bo'lishi shart.
- `cpu_shares: 256` (standart 1024): server band bo'lganda `backend` (php-fpm) va `postgres` bu ishchilardan 4 barobar
  ustun turadi; server bo'sh bo'lsa ta'siri yo'q.
- **Kassa cheklanmagan:** `backend`, `postgres`, `pgbouncer`, `redis`, `queue` (Telegram xabarlari) va `reverb` ga hech
  qanday chegara qo'yilmagan.
- **Narxi:** to'xtashdan keyingi qayta hisob va kechki hisobotlar to'lqini sekinroq tugaydi (sweep taxminan 2 barobar,
  hisobotlar ~1,3 barobar uzoq: 1000 retseptli do'konda kechki to'lqin ~11–13 daqiqa, taxmin). Kundalik sweep (do'konga
  30–700 ms) uchun farq sezilmaydi. Shuning uchun `reports_queue_age` chegarasi 30 daqiqa.
- **Chegara ishchining o'zinikini cheklaydi, bazanikini emas:** sweep bergan so'rovlar `postgres` konteynerida bajariladi
  (qayta hisob asosan PHP vaqti: qatoriga ~0,45 ms).
- Bu qiymatlar **hisob bilan tanlangan, konteynerda o'lchanmagan** (sinov mashinasida cgroup yo'q). Birinchi haqiqiy
  to'xtashdan keyin Monitoring'da kassa kechikishini va `docker stats queue-sweep queue-reports` ni ko'ring.
- Kattaroq serverda (8+ yadro) oshirish: `docker-compose.override.yml` da
  ```yaml
  services:
    queue-reports: { cpus: 1.5 }
    queue-sweep:   { cpus: 1.0 }
  ```
  Staging (`docker-compose.staging.yml`): ikkalasi ham `cpus: 0.5`, `mem_limit: 1g`; `queue-photos` `cpus: 0.25`, `mem_limit: 1g`.

### 45.4. Ogohlantirish kelganda

| Ogohlantirish | Birinchi qadam | Keyin |
|---|---|---|
| Sweep navbati kechikmoqda (15 daqiqa DIQQAT, 60 daqiqa KRITIK) | `docker compose ps queue-sweep`; ishlamayotgan bo'lsa `docker compose up -d queue-sweep` | Ishlayapti, lekin navbat bo'shamayapti: `docker compose logs --tail=200 queue-sweep` (`FAIL`, `timeout`), `php artisan queue:failed`; bitta do'kon uzoq ishlayotgan bo'lsa kuting (katta qayta hisob, har vazifa ≤ 240 s). Qo'lda: `docker compose exec -u www-data queue-sweep php artisan costing:sweep --store=<id> --sync` |
| Hisobotlar navbati kechikmoqda (30 / 120 daqiqa) | `docker compose ps queue-reports`; `docker compose restart queue-reports` | Kechki to'lqin paytida (do'konlarning yuborish vaqti bir xil bo'lsa) 10–15 daqiqa kutish odatiy; 30 daqiqadan oshsa loglarni ko'ring. Yuborilmagan hisobotlar: 33-bo'lim |

Vazifa yoshi ikkala navbat turida (Redis va baza) bir xil: u **bajarilishi mumkin bo'lgan paytdan** sanaladi, navbatga
qo'yilgan paytdan emas. Kechki to'lqinda keyinga surilgan hisobot (soniyasiga 5 ta) o'z navbati kelguncha «kutayotgan»
hisoblanmaydi (batafsil 45.5).

### 45.5. `reports` va `sweep` navbatining hajmi ogohlantirish emas (V to'lqini)

Bu ikki navbatning odatiy ritmi — **har do'konga bittadan vazifa birdan**: kechki hisobotlar yuborish vaqtida hamma
do'kon uchun navbatga qo'yiladi (soniyasiga `REPORTS_DAILY_RATE_PER_SECOND` = 5 tadan tayyor bo'ladi), sweep esa har 5
daqiqada retseptli har do'konga bitta vazifa qo'yadi. 500–1000 do'konda bu 500–1000 (2000 do'konda 2000) vazifa: qat'iy
son chegarasi (`/health` da `reports` > 50, Monitoring'da har navbat > 500) buni **har kecha** muammo deb ko'rsatar edi.
Endi:

| Qayerda | `default`, `broadcasts` va boshqa navbatlar | `reports` | `sweep` |
|---|---|---|---|
| `/health` → `checks.queue.status = backlog` (`degraded`, HTTP 200) | `default` > `HEALTH_QUEUE_BACKLOG_WARN` (500) ta vazifa | vaqti kelgan, lekin boshlanmagan vazifa `HEALTH_REPORTS_AGE_WARN_MINUTES` (30) daqiqadan ko'p kutsa | `HEALTH_SWEEP_AGE_WARN_MINUTES` (15) daqiqadan ko'p kutsa |
| Monitoring qoidasi | «Navbat to'planishi» (`queue_backlog`): 500 ta yoki eng eskisi 10 daqiqa | faqat «Hisobotlar navbati kechikmoqda» (`reports_queue_age`): 30 / 120 daqiqa | faqat «Sweep navbati kechikmoqda» (`sweep_queue_age`): 15 / 60 daqiqa |

- **Signal navbati (8-bosqich)** ham yoshi bilan baholanadi: `/health` da `HEALTH_ALERTS_AGE_WARN_MINUTES` (2) daqiqa,
  Monitoring'da `alerts_queue_age` (2 / 5 daqiqa), ikkalasi ham faqat birorta do'konda hamkor ilovasi yoqilgan bo'lsa.
  Alohida navbat (`alerts`) «Navbat to'planishi» qoidasiga kirmaydi; signal hali `default` da bo'lsa `default` o'z
  chegaralarini saqlaydi.
- **Rasmlar navbati** (`photos`): bitta vazifa 4 daqiqagacha, shuning uchun kutayotgan rasmning o'zi muammo emas va navbat
  «Navbat to'planishi» qoidasiga kirmaydi. `photos_queue_age`: rasm kutmoqda, lekin 10 daqiqadan beri birortasi boshlanmadi (KRITIK;
  shu paytda kutayotgan rasmlar ham o'qilmagan deb belgilanadi) yoki navbat yuryapti-yu, bitta rasm 40 daqiqadan beri kutmoqda (DIQQAT,
  60 daqiqada u yo'qoladi: ishchini ko'paytiring). `/health` bu navbatga qaramaydi.
- **Haqiqiy to'xtash baribir ushlanadi:** ishchi to'xtasa yoki osilib qolsa, vaqti kelgan vazifa boshlanmay turadi —
  15 (sweep) / 30 (hisobotlar) daqiqada `/health` `degraded` bo'ladi va Monitoring ogohlantiradi. Yosh — **«vaqti
  kelganidan beri qancha kutyapti»** (`QueueInspector::oldestAgeSeconds`), navbatning uch joyidan eng kattasi:

  | Vazifa qayerda | Redis kaliti (bazada: `jobs` qatori) | Qachondan sanaladi |
  |---|---|---|
  | ro'yxatda, ishchini kutmoqda | `queues:<navbat>` boshi (`reserved_at` bo'sh, `available_at` o'tgan) | bajarilishi mumkin bo'lgan paytdan: `createdAt` + `delay` (`available_at`) |
  | keyinga surilgan, **vaqti kelgan**, lekin ishchi uni hali ro'yxatga o'tkazmagan | `queues:<navbat>:delayed`, bahosi (score) ≤ hozir (bazada bunday holat yo'q: yuqoridagi qatorning o'zi) | o'sha bahodan (vaqti kelgan paytdan) |
  | ishchi olgan, lekin tugatmagan (ishchi o'lgan), band qilish muddati o'tgan | `queues:<navbat>:reserved`, bahosi ≤ hozir (`reserved_at` + `retry_after` o'tgan) | band qilish muddati tugagan paytdan (olingan payt + `retry_after`: 180 s, `sweep` uchun 300 s) |

  Ikkinchi qator muhim: kechki hisobotlar **har doim** `->delay(...)` bilan qo'yiladi (birinchi beshtasi `delay(0)`),
  Redis'da esa bunday vazifa avval `:delayed` to'plamiga tushadi va uni ro'yxatga **faqat ishchi** o'tkazadi.
  `queue-reports` o'lik bo'lsa ro'yxat bo'sh qoladi; yosh faqat ro'yxat boshidan o'qilganda (V to'lqinining birinchi
  ko'rinishi) bunday to'xtash ko'rinmas edi (`/health` `ok`, ogohlantirish yo'q). Endi u `:delayed` dan o'qiladi.
  Vaqti hali kelmagan (o'z navbatini kutayotgan) yoki hozir bajarilayotgan vazifa kutayotgan hisoblanmaydi.
  Qo'lda tekshirish (Redis; birinchi son — eng eski vaqti kelgan vazifaning bahosi, `date +%s` bilan solishtiring):

  ```bash
  docker compose exec redis sh -c 'redis-cli llen queues:reports; redis-cli zcard queues:reports:delayed; redis-cli zrangebyscore queues:reports:delayed -inf $(date +%s) withscores limit 0 1 | tail -1; redis-cli zcard queues:reports:reserved'
  ```
- **Cheklov (qayta urinish):** `release()` bilan qayta navbatga qo'yilgan vazifa ro'yxatga qaytganda birinchi
  `createdAt` + `delay` idan sanaladi (Laravel payload'ni o'zgartirmaydi), ya'ni o'sha lahzada haqiqiy kutganidan
  «eskiroq» ko'rinadi; ishlayotgan ishchi ro'yxatni soniyalarda bo'shatadi, shuning uchun bu ogohlantirishga yetmaydi.
- **Yosh chegarasini o'chirib bo'lmaydi:** `HEALTH_REPORTS_AGE_WARN_MINUTES` / `HEALTH_SWEEP_AGE_WARN_MINUTES` bo'sh
  (`...=`), 0, manfiy yoki son bo'lmasa standart qiymat (30 / 15) ishlaydi — bo'sh qator tekshiruvni jimgina
  o'chirib qo'ymaydi (bu ikki navbat uchun boshqa tekshiruv yo'q).
- **Raqamlar ko'rinib turadi:** `/health` (ichki tarmoqdan yoki `X-Health-Token` bilan) `reports_backlog`,
  `sweep_backlog` va yangi `reports_oldest_age_seconds`, `sweep_oldest_age_seconds` ni beradi (navbat bo'sh yoki vaqti
  kelgan vazifa yo'q bo'lsa `null`); Boshqaruv markazi → Monitoring → Holat ham har navbatning sonini va yoshini ko'rsatadi.
- **Ixtiyoriy son chegarasi (env saqlangan):** `HEALTH_REPORTS_BACKLOG_WARN` va `HEALTH_SWEEP_BACKLOG_WARN`
  (`backend/.env`; standart **0 = chegara yo'q**). Qo'ysangiz faol do'konlar sonidan ancha baland qo'ying (masalan
  do'konlar soni × 3), aks holda kechki to'lqin uni har kecha bosadi.
- **Mavjud o'rnatishda bir marta:** `backend/.env` da eski namunadan qolgan `HEALTH_REPORTS_BACKLOG_WARN=50` bo'lsa,
  uni **o'chiring yoki 0 qiling** (so'ng `docker compose up -d --force-recreate backend`): u turgan bo'lsa `/health`
  50 dan ortiq do'konda har kecha `degraded` beraveradi. `HEALTH_SWEEP_BACKLOG_WARN` avval 2000 edi (standart), endi 0.
- **Hisob (taxmin, 45.3 dagi o'lchovdan):** bitta `queue-reports` ishchisi bilan 1000 do'konning kechki to'lqini ~11–13
  daqiqa, 2000 do'konniki ~22–26 daqiqa. Vazifa yoshi uning **vaqti kelgan paytdan** sanaladi (N-o'rindagi hisobotning
  vaqti yuborish vaqtidan N ÷ 5 soniya keyin keladi), shuning uchun to'lqin oxiridagi vazifa to'lqin davomiyligidan
  o'sha surilishcha kam «yoshda» ko'rinadi: 1000 do'konda ~8–10 daqiqa, 2000 do'konda ~15–19 daqiqa (taxmin). 3000 dan
  ortiq do'kon **bitta** yuborish vaqtida bo'lsa 30 daqiqalik chegaraga yaqinlashadi: `queue-reports` ga protsessor
  qo'shing (45.3) yoki Monitoring → Qoidalar va `HEALTH_REPORTS_AGE_WARN_MINUTES` da chegarani oshiring.
- Sinov: `backend/tests/Feature/Admin/Monitoring/NightlyFanOutQueueAlarmTest.php` (1000 va 2000 do'konlik to'lqin
  yolg'on ogohlantirish bermaydi; to'xtab qolgan navbat yoshi bilan ushlanadi; bo'sh env qiymati standartga qaytadi) va
  `StalledQueueOverdueAgeTest.php` (Redis: ishchisiz `:delayed` da qolgan hisobotlar, `:reserved` da qolgan vazifa,
  ro'yxatdagi vazifaning `createdAt` + `delay` dan sanalishi; baza: `reserved_at` + `retry_after`). CI da Redis yo'q,
  shuning uchun sinov Laravel'ning o'z payload'i va bahosini xotiradagi qo'shaloqqa yozadi; haqiqiy Redis'da
  (vaqtinchalik `redis-server`) qo'lda tekshirilgan: 40 daqiqa oldin qo'yilgan 20 ta hisobot, ishchi yo'q →
  ro'yxat 0, `:delayed` 20, yosh 2400 s, `/health` `backlog`.

## 46. Migratsiyalar: qulf va tinch soat ro'yxati (2026_12_19 dan keyingilari)

Bu ro'yxat 13-bo'lim (M1 indekslari, sharhlar migratsiyasi), 20-bo'lim (jurnallarni bo'lish), 24-bo'lim (tashqi
kalitlar) va 29-bo'limdagi (Payme) yozuvlarning davomi: **2026_12_19 dan keyin qo'shilgan har migratsiya**, u oladigan
qulf va tinch soat kerak-kerakmasligi. Umumiy qoidalar (hammasiga tegishli):

- Bittasidan boshqa hammasi `$withinTransaction = false` (istisno: `2026_12_21_100120_create_client_error_reports_table`
  — Laravel'ning odatiy bitta tranzaksiyasida ishlaydi; u faqat yangi jadval yaratadi va mavjud jadvalga tegmaydi).
- **Qulfni qisqa kutish qoidasi faqat `locked()` qadamlari bor migratsiyalarga tegishli** (mavjud jadvalga `ALTER`,
  tashqi kalit, yangi jadval yaratish): har qadam o'z qisqa tranzaksiyasida, qulfni ko'pi bilan
  `min(500 ms, deadlock_timeout / 2)` kutadi; ololmasa chekinadi va 0,5 s dan keyin qayta urinadi (jami 60 s), so'ng
  migratsiya xato bilan to'xtaydi (kassa emas). Qayta ishga tushirish xavfsiz: bajarilgan qadam o'tkazib yuboriladi.
  `locked()` **yo'q** migratsiyalar: `CONCURRENTLY` indeks quradiganlar (`2026_12_19_100020`, `2026_12_20_100010`,
  `2026_12_22_100000`, `2026_12_31_100120`, `2027_01_02_100200`, `2027_01_02_100210`, `2027_01_03_100300`,
  `2027_01_04_100100`, `2027_01_09_100320`, `2027_01_11_100100_add_current_index_to_order_assignments`) — ularda `lock_timeout` ham, 60 s qayta urinish ham yo'q, keyingi band bo'yicha kutadi — va
  yuqoridagi `2026_12_21_100120`.
- `CONCURRENTLY` indeks: `SHARE UPDATE EXCLUSIVE` — o'qish ham, yozish ham to'xtamaydi; boshlangan paytda ochiq
  tranzaksiyalar tugashini kutadi. Yarim qolgan (`INVALID`) indeksni migratsiyani qayta ishga tushirish qayta quradi.
- **Bittasidan boshqa hech biri tinch soat talab qilmaydi** (istisno: `2026_12_25_100000_restrict_foreign_keys_into_tenant_tables`,
  24-bo'lim). Hammasiga umumiy cheklov: **zaxira oynasida (`pg_dump`, Toshkent 02:30–04:30)
  joylamang** — dump jadvallarni butun davomida ushlab turadi, `ALTER TABLE` qadamlar qulf ololmay bir daqiqadan keyin
  to'xtaydi, `CONCURRENTLY` qurilish esa dump tugaguncha kutadi.
- «Jadval hajmi»: **katta** = savdo bilan o'sadigan (`orders`, `order_items`, `payments`, `stock_movements`,
  `order_item_costs`); **o'rta** = do'kon/mijoz soni bilan o'sadigan; **kichik** = sozlama; **yangi** = bo'sh yaratiladi.

**H, P, T, F to'lqinlari (2026_12_19 – 2026_12_28)**

| Migratsiya | Nima qiladi | Jadval hajmi | Qulf | Tinch soat |
|---|---|---|---|---|
| `2026_12_19_100000_keep_store_ratings` | sharhlarning tashqi kalitlari, yashirish ustunlari | o'rta (`store_ratings`), `users`, `stores` | har kalit almashtirishda bir lahzalik `ACCESS EXCLUSIVE` (13-bo'lim) | yo'q; buyurtma kam paytda, zaxira vaqtida emas (13-bo'lim) |
| `2026_12_19_100010_add_return_policy_to_stores_table` | `stores.return_policy` (nullable matn) | o'rta | faqat metama'lumot: `ACCESS EXCLUSIVE` bir lahza | yo'q |
| `2026_12_19_100020_add_store_ratings_indexes` | sharhlar indekslari | o'rta | `CONCURRENTLY` | yo'q |
| `2026_12_20_100000_create_owner_report_tables` | `owner_report_settings`, `owner_report_runs` | yangi | tashqi kalitlar uchun `stores`, `users` da bir lahzalik qulf | yo'q |
| `2026_12_20_100010_add_status_updated_at_index_to_owner_report_runs` | `(status, updated_at)` indeksi | kichik | `CONCURRENTLY` | yo'q |
| `2026_12_21_100110_create_client_error_groups_table` | ilova xatolari guruhlari (34-bo'lim) | yangi | tashqi kalit (`resolved_by`) uchun `users` da bir lahzalik qulf (`locked()`: ≤ 0,5 s kutadi); indekslar **oddiy** (`CONCURRENTLY` emas): jadval yangi va bo'sh, jadval bilan bir tranzaksiyada quriladi | yo'q |
| `2026_12_21_100120_create_client_error_reports_table` | ilova xatolari namunalari, oy bo'yicha bo'lingan (34-bo'lim) | yangi, tashqi kalitsiz | mavjud jadvalga qulf yo'q. `$withinTransaction = false` **emas** (bitta odatiy tranzaksiya), `locked()` yo'q; uchta indeks **oddiy** `CREATE INDEX` (bo'lingan ota jadvalda `CONCURRENTLY` mumkin emas; jadval bo'sh) | yo'q |
| `2026_12_21_100200_add_fiscal_snapshot_to_order_items_table` | `order_items` ga fiskal surat ustunlari (nullable) | **katta** | faqat metama'lumot (jadval qayta yozilmaydi): `ACCESS EXCLUSIVE` bir lahza, ≤ 0,5 s kutadi | yo'q |
| `2026_12_22_100000_add_store_period_indexes_to_store_ledgers` | `store_transactions`, `store_wallet_transactions` da `(store_id, created_at, id)` | o'rta | `CONCURRENTLY` | yo'q |
| `2026_12_23_100000_create_campaigns_table` … `2026_12_23_100200_create_landing_daily_visits_table` (5 ta) | kampaniya, atributsiya, mavjudlik jurnali, sayt ko'rishlari | yangi | tashqi kaliti borlarida ota jadvalda bir lahzalik qulf; `create_store_availability_events_table` boshlang'ich holatni bo'laklab yozadi va har bo'lak davomida o'z `stores` qatorlarini `FOR KEY SHARE` da ushlaydi (36-bo'lim): sotuv va to'lovni to'xtatmaydi | yo'q |
| `2026_12_23_100210_add_utm_to_store_applications_table` | arizaga UTM ustunlari | kichik | faqat metama'lumot | yo'q |
| `2026_12_24_100000_create_store_customer_stats_table` … `2026_12_24_100070_create_keshbek_daily_snapshots_table` (8 ta) | statistika jamlanmalari (39–42-bo'limlar) | yangi | mavjud jadvalga uzoq qulf yo'q | yo'q |
| `2026_12_25_100000_restrict_foreign_keys_into_tenant_tables` | siyosat ostidagi jadvallarga kiruvchi tashqi kalitlar `NO ACTION` | **katta** (jurnallar ham) | har jadvalda bir lahzalik `ACCESS EXCLUSIVE`; batafsil 24-bo'lim | **ha, tinch soatda** (24-bo'lim; jurnallar 20 mln qatordan oshsa o'zi to'xtaydi) |
| `2026_12_26_100000_create_ofd_marketplace_tables` | OFD terminallari, cheklari, kunlik hisobotlari (43-bo'lim) | yangi, tashqi kalitsiz | mavjud jadvalga qulf yo'q | yo'q |
| `2026_12_27_100000_add_fiscal_route_to_orders_table` | `orders.fiscal_route` (nullable) | **katta** | faqat metama'lumot: `ACCESS EXCLUSIVE` bir lahza, ≤ 0,5 s kutadi | yo'q |
| `2026_12_28_100000_add_last_reminded_at_to_customer_accounts` | `customer_accounts.last_reminded_at` (nullable) | o'rta | faqat metama'lumot | yo'q |

**A1: tannarx (2026_12_29)**

| Migratsiya | Nima qiladi | Jadval hajmi | Qulf | Tinch soat |
|---|---|---|---|---|
| `2026_12_29_100100_add_costing_columns_to_ingredients_table` | `ingredients` ga `base_unit`, `kind`, `supplier_note`, `archived_at`; eski `unit` dan `base_unit` ni to'ldirish; ikki `CHECK` | kichik (do'konga o'nlab qator) | ustunlar: metama'lumot (`kind` doimiy standart bilan, qayta yozilmaydi); to'ldirish: uchta qisqa `UPDATE`; `CHECK` lar `NOT VALID` qo'shilib, alohida qadamda tekshiriladi (yozish to'xtamaydi) | yo'q |
| `2026_12_29_100110_create_ingredient_prices_table` | narxlar jurnali | yangi | tashqi kalitlar uchun `stores`, `ingredients`, `users` da bir lahzalik qulf | yo'q |
| `2026_12_29_100120_create_recipes_tables` | `recipes`, `recipe_lines` | yangi | `stores`, `products`, `product_variants`, `modifiers`, `ingredients`, `users` da bir lahzalik qulf (tashqi kalitlar) | yo'q |
| `2026_12_29_100300_create_order_item_costs_table` | sotilgan qator tannarxi | yangi, **tashqi kalitsiz** | mavjud jadvalga hech qanday qulf yo'q (`orders`, `order_items`, `payments` ga tegmaydi) | yo'q |
| `2026_12_29_100350_add_include_profit_to_owner_report_settings` | `include_profit` (boolean, standart `false`) | kichik (do'konga 1 qator) | faqat metama'lumot | yo'q |
| `2026_12_29_100400_put_ingredient_prices_under_the_tenant_policy` | narxlar jurnali RLS siyosati ostiga; `stores` / `users` ga kalitlari `NO ACTION` | kichik (A1 bilan yangi) | `ingredient_prices` va kalitlar uchun `stores`, `users` da bir lahzalik qulf | yo'q |

**A2: ombor daftari (2026_12_30)**

| Migratsiya | Nima qiladi | Jadval hajmi | Qulf | Tinch soat |
|---|---|---|---|---|
| `2026_12_30_100100_create_stock_ledger_tables` | `stock_receipts`, `stock_movements`, `ingredient_stocks`; triggerlar, RLS | yangi | tashqi kalitlar uchun `stores`, `branches`, `ingredients`, `users`, `cash_movements` da bir lahzalik qulf; sotuv yo'li bu jadvallarni o'qimaydi va yozmaydi | yo'q |
| `2026_12_30_100150_bind_recipes_to_their_store` | `recipes` va `ingredients` da `UNIQUE (id, store_id)`; uchta qo'shma tashqi kalit (`NOT VALID`, so'ng tekshirish); `recipes_target_store` triggeri | kichik (`recipes`, `recipe_lines`, `ingredients`) | `UNIQUE` cheklovi indeksni qulf ostida quradi (`CONCURRENTLY` emas): kichik jadvalda millisekundlar; kalitlar qo'shilganda ota jadvalda bir lahzalik qulf, tekshirish yozishni to'xtatmaydi | yo'q. **Relizdan oldin 44-bo'limdagi so'rovlarni ishga tushiring**: qoidani buzadigan qator bo'lsa migratsiya hech narsani o'zgartirmay to'xtaydi va backend ishga tushmaydi |

**A3: nazorat (2026_12_31)**

| Migratsiya | Nima qiladi | Jadval hajmi | Qulf | Tinch soat |
|---|---|---|---|---|
| `2026_12_31_100100_create_stock_control_tables` | `stock_thresholds`, `stock_counts`, `stock_count_lines`, `stock_writeoffs`, `stock_sweep_cursors`; triggerlar, RLS | yangi | tashqi kalitlar uchun `stores`, `branches`, `ingredients`, `users` da bir lahzalik qulf | yo'q |
| `2026_12_31_100110_widen_stock_movements_source_types` | daftarning `source_type` `CHECK` i kengaytiriladi (`count`, `writeoff`) | **katta** (`stock_movements`) | kengroq `CHECK` `NOT VALID` qo'shiladi (bir lahza, o'qishsiz), so'ng `VALIDATE` (jadvalni bir marta o'qiydi, `SHARE UPDATE EXCLUSIVE`: o'qish va yozish davom etadi), keyin eski cheklov olib tashlanib nomi almashtiriladi (bir lahza) | yo'q; `VALIDATE` vaqti daftar hajmiga bog'liq (million qatorga soniyalar, taxmin) |
| `2026_12_31_100120_add_occurred_index_to_stock_movements` | `(store_id, branch_id, ingredient_id, occurred_at)` | **katta** | `CONCURRENTLY` | yo'q |
| `2026_12_31_100200_add_include_low_stock_to_owner_report_settings` | `include_low_stock` (boolean, standart `true`) | kichik | faqat metama'lumot | yo'q |
| `2026_12_31_100210_add_void_restock_to_order_items_table` | `order_items.void_restock` (nullable boolean, to'ldirilmaydi) | **katta** | faqat metama'lumot: `ACCESS EXCLUSIVE` bir lahza, ≤ 0,5 s kutadi va bir daqiqagacha qayta urinadi: kassa uning ortida kutib qolmaydi | yo'q |
| `2026_12_31_100211_add_created_at_to_stock_sweep_cursors_table` | `stock_sweep_cursors.created_at` (nullable) | kichik (do'konga 1 qator) | faqat metama'lumot | yo'q |

**S va V to'lqinlari: tezlik (2027_01)**

| Migratsiya | Nima qiladi | Jadval hajmi | Qulf | Tinch soat |
|---|---|---|---|---|
| `2027_01_02_100200_add_waste_index_to_stock_movements` | qisman indeks `stock_movements_waste_index (store_id, branch_id, occurred_at) WHERE kind = 'waste'` (isrof hisoboti) | **katta**, lekin indeksga faqat `waste` qatorlari kiradi (do'konga bir necha sahifa) | `CONCURRENTLY`: `SHARE UPDATE EXCLUSIVE`, o'qish ham yozish ham to'xtamaydi; jadvalni bir marta o'qiydi | yo'q |
| `2027_01_02_100210_merge_stock_ledger_history_indexes` | yangi `stock_movements_ingredient_history_index (ingredient_id, id)`, kengaytirilgan statistika `stock_movements_scope_statistics`, qisman `stock_movements_other_kinds_index ... WHERE kind <> 'sale'`, `ANALYZE stock_movements`; so'ng **o'chiriladi**: `stock_movements_history_index`, `stock_movements_ingredient_id_index`, `order_item_costs_store_id_sold_at_index` | **katta** (`stock_movements`, `order_item_costs`) | hammasi `CONCURRENTLY` (`CREATE` ham, `DROP` ham) va `ANALYZE`: `SHARE UPDATE EXCLUSIVE`; `CREATE STATISTICS` shu qulfni bir lahzaga oladi. Tartib: avval yangilari, keyin o'chirish — hech bir o'qish indekssiz qolmaydi. Jadvalni ikki marta o'qiydi (ikki indeks) + `ANALYZE` | yo'q. Eng uzun qadam: million daftar qatoriga bir necha soniya (taxmin; M o'lchamda 0,5 mln qator, soniyadan kam). `down()` ham `CONCURRENTLY` |
| `2027_01_16_100100_add_refusal_columns_to_fiscal_receipts_table` | `fiscal_receipts`: `failure_kind`, `may_be_registered`, `revision`, `sent_revision`; oldin yuborilib ro'yxatdan o'tmagan cheklar `may_be_registered` deb belgilanadi (§54) | **katta** | ustunlar: faqat metama'lumot, qisqa `ACCESS EXCLUSIVE` (≤ 0,5 s kutadi, qayta urinadi); belgilash 500 talik bo'laklarda | yo'q |
| `2027_01_16_100200_create_fiscal_revisions_and_manual_marks_tables` | `fiscal_receipt_revisions` (faqat qo'shiladi), `fiscal_manual_marks`, ikkalasi RLS ostida | yangi | tashqi kalitlar uchun `users` va `stores` da bir lahzalik qulf | yo'q |
| `2027_01_16_100300_add_store_number_index_to_fiscal_receipts_table` | `fiscal_receipts_store_id_number_index` (`store_id, upper(receipt_number)`) | **katta** (bo'lingan) | har bo'lakda `CONCURRENTLY`; uzilsa qayta ishga tushiriladi | yo'q |
| `2027_01_16_110100_add_unreceipted_indexes_to_order_bills_and_pos_refunds` | qisman indekslar `order_bills_unreceipted_index`, `pos_refunds_unreceipted_index` | **katta** | `CONCURRENTLY` | yo'q |
| `2027_01_16_120100_add_waiting_sale_index_to_pos_refunds` | qisman indeks `pos_refunds_waiting_sale_index` | **katta** | `CONCURRENTLY` | yo'q |
| `2027_01_18_100200_add_delivery_pricing_columns` | `stores.delivery_pricing_mode`, `orders.delivery_fee_breakdown` (ikkalasi nullable, standart qiymatsiz) | **katta** (`orders`) | faqat metama'lumot: `ACCESS EXCLUSIVE` bir lahza, `locked()` (`stores` da `CHECK` bir necha yuz qatorni bir marta o'qiydi) | yo'q |
| `2027_01_18_100210_create_branch_delivery_tariffs_table` | `branch_delivery_tariffs` (qator o'zgartirilmaydi, trigger), RLS ostida | yangi | tashqi kalitlar uchun `stores`, `branches`, `users` da bir lahzalik qulf | yo'q |
| `2027_01_19_100200_add_fleet_money_columns` | `stores.delivery_by`, `orders.delivery_by`, `deliveries.courier_pay`, `platform_part`, `order_refund_requests.fault` (hammasi nullable, standart qiymatsiz) | **katta** (`orders`, `deliveries`) | faqat metama'lumot: `ACCESS EXCLUSIVE` bir lahza, `locked()` | yo'q |
| `2027_01_19_100210_create_fleet_money_tables` | `fleet_zones`, `fleet_tariffs`, `fleet_entries` (oxirgi ikkisi faqat qo'shiladi, trigger); platforma jadvallari: `rizqim_tenant` ga huquq yo'q | yangi | tashqi kalitlar uchun `users`, `orders`, `deliveries` da bir lahzalik qulf | yo'q |
| `2027_01_19_100220_add_delivery_service_unique_indexes` | qisman unikal indekslar `store_transactions_delivery_service_unique`, `store_wallet_transactions_delivery_service_unique` (`order_id`, faqat `delivery_service` yechimlari) | **katta**, indeksga hozircha hech narsa kirmaydi | `CONCURRENTLY`; jadvalni bir marta o'qiydi | yo'q |
| `2027_01_19_100300_add_zone_to_fleet_couriers` | `fleet_couriers.zone_id` (kuryer ishlaydigan hudud), `fleet_shifts.missed_offers` | kichik | bir lahzalik `ACCESS EXCLUSIVE`, `locked()`; indeks `CONCURRENTLY` | yo'q |
| `2027_01_19_100310_add_delivery_chain_columns` | `deliveries.current_provider`, `provider_reason`, `search_ends_at`, `pickup_due_at` (hammasi nullable, standart qiymatsiz) va ikkita qisman indeks | **katta** (`deliveries`), indekslarga hozircha hech narsa kirmaydi | ustunlar: faqat metama'lumot, `locked()`; `CHECK` `NOT VALID` + `VALIDATE`; indekslar `CONCURRENTLY` | yo'q |
| `2027_01_19_100320_add_accepted_at_to_fleet_assignments` | `fleet_assignments.accepted_at` (nullable: kuryer qabul qilmagan taklifda bo'sh) | kichik | bir lahzalik `ACCESS EXCLUSIVE`, `locked()`; to'ldirish: qabul qilingan qatorlar, `created_at` dan | yo'q |
| `2027_01_19_100400_create_fleet_payout_tables` | `fleet_payout_lists`, `fleet_payouts`, `fleet_payout_entries` (kuryerlarga haftalik to'lov); platforma jadvallari: `rizqim_tenant` da huquq yo'q | bo'sh jadvallar | yo'q | yo'q |
| `2027_01_20_100100_create_menu_import_tables` | `menu_imports`, `menu_import_photos` (menyuni rasmdan kiritish), RLS ostida, tashqi kalitlar `NO ACTION` | yangi (bo'sh) | tashqi kalitlar uchun `stores` da bir lahzalik qulf, `locked()` | yo'q |
| `2027_01_21_100100_create_stock_import_tables` | `stock_imports`, `stock_import_photos`, `stock_paper_names` (kirimni qog'oz rasmidan kiritish), RLS ostida, tashqi kalitlar `NO ACTION` | yangi (bo'sh) | tashqi kalitlar uchun `stores`, `branches`, `ingredients`, `stock_receipts` da bir lahzalik qulf, `locked()` | yo'q |
| `2027_01_21_100200_add_document_to_stock_receipts_table` | `stock_receipts.document_number`, `document_date`, `supplier` (nullable, standart qiymatsiz) | kichik | bir lahzalik `ACCESS EXCLUSIVE`, `locked()`; faqat metama'lumot | yo'q |
| `2027_01_22_100100_create_stop_list_history_table` | `stop_list_history`: taom qachon sotuvdan olingani, tugagani uchunmi (`ran_out`) va qaytgani ("Kechagi kun" hisoboti uchun); hozir ochiq turgan yozuvlar `created_at` vaqti bilan ko'chiriladi, 400 kundan keyin `model:prune` o'chiradi | yangi | tashqi kalitlar uchun `stores`, `branches` da bir lahzalik qulf, `locked()` | yo'q |
| `2027_01_03_100300_add_shift_store_order_index_to_payments` | qisman indeks `payments_shift_store_order_index (store_id, order_id) WHERE shift_id IS NOT NULL AND status IN ('paid', 'refunded')` (foyda va kun hisoboti) | **katta** (`payments`, bo'linmagan) | `CONCURRENTLY`: kassaning `INSERT`/`UPDATE` ini to'xtatadigan qulf yo'q; jadvalni bir marta o'qiydi (million to'lovga ~1 s) va o'sha paytda ochiq tranzaksiyalar tugashini kutadi | yo'q. Narxi: har kassa to'loviga yana bitta indeks yozuvi (onlayn to'lovga yo'q) |
| `2027_01_04_100100_add_branch_history_index_to_stock_movements` (V) | `stock_movements_branch_history_index (store_id, branch_id, id)`: «Harakatlar» sahifasi (filial bo'yicha, filtrsiz) va sahifani filialning eng yangi `id` si bilan chegaralash; dalil [scale/RESULTS_A.md](scale/RESULTS_A.md), 10-bo'lim | **katta** | `CONCURRENTLY`: `SHARE UPDATE EXCLUSIVE`, o'qish ham yozish ham to'xtamaydi; jadvalni bir marta o'qiydi (0,5 mln qator ~0,3 s; million qatorga ~0,6 s, taxmin) | yo'q. Narxi: har daftar qatoriga yana bitta indeks yozuvi (~40 bayt). Hech bir indeks o'chirilmaydi |

**9-bosqich: mijoz ilovasi va hisobni o'chirish (2027_01_09)**

| Migratsiya | Nima qiladi | Jadval hajmi | Qulf | Tinch soat |
|---|---|---|---|---|
| `2027_01_09_100300_account_deletion_add_users_columns` | `users.deletion_requested_at`, `users.erased_at` (nullable) | **katta** (`users`) | faqat metama'lumot: `ACCESS EXCLUSIVE` bir lahza, `locked()` | yo'q |
| `2027_01_09_100310_account_deletion_create_tables` | `account_deletion_requests`, `erased_account_markers` | yangi | tashqi kalitlar uchun `users` da qisqa `SHARE ROW EXCLUSIVE`, `locked()` | yo'q |
| `2027_01_09_100320_account_deletion_add_eraser_indexes` | `addresses`, `devices`, `store_broadcast_recipients`, `order_status_logs`, `idempotency_keys` da `…_account_deletion_…_index` | o'rta/katta | `CONCURRENTLY` | yo'q |
| `2027_01_09_100330_account_deletion_add_erased_to_keshbek_daily_snapshots` | `keshbek_daily_snapshots.erased` (standart 0) | kichik | faqat metama'lumot, `locked()` | yo'q |
| `2027_01_09_100400_customer_identity_add_users_is_app_review` | `users.is_app_review` (standart `false`) | **katta** (`users`) | faqat metama'lumot (doimiy standart: jadval qayta yozilmaydi), `locked()` | yo'q |
| `2027_01_09_100410_customer_identity_create_tables` | `device_account_links`, `sign_in_notices` | yangi | `users` va `devices` da qisqa `SHARE ROW EXCLUSIVE`, `locked()` | yo'q |
| `2027_01_09_100420_customer_identity_create_phone_proof_handovers` | `phone_proof_handovers` | yangi | `users` da qisqa `SHARE ROW EXCLUSIVE`, `locked()` | yo'q |

**9-bosqich: buyurtma serveri (2027_01_10)**

| Migratsiya | Nima qiladi | Jadval hajmi | Qulf | Tinch soat |
|---|---|---|---|---|
| `2027_01_10_100200_add_resource_id_to_idempotency_keys_table` | `idempotency_keys.resource_id` (nullable, to'ldirilmaydi) | o'rta (24 soatlik qatorlar) | faqat metama'lumot: `ACCESS EXCLUSIVE` bir lahza, `locked()` | yo'q. `down()` ustunni **qoldiradi**: ishlab turgan kod uni kalitli har buyurtmada yozadi |
| `2027_01_10_100300_add_vouched_to_device_account_links_table` | `device_account_links.vouched` (standart `false`) | kichik | faqat metama'lumot (doimiy standart), `locked()` | yo'q. `down()` ustunni **qoldiradi**: ishlab turgan kod uni ilovadagi har kirishda yozadi |

**7-bosqich: kuryer ilovasi (2027_01_10–12)**

| Migratsiya | Nima qiladi | Jadval hajmi | Qulf | Tinch soat |
|---|---|---|---|---|
| `2027_01_10_100000_add_grace_uses_to_refresh_tokens_table` | `refresh_tokens.grace_uses` (standart 0): yo'qolgan javobni takrorlash hisobi | o'rta | faqat metama'lumot: `ACCESS EXCLUSIVE` bir lahza, `locked()` | yo'q |
| `2027_01_10_100100_create_courier_wave_k1_tables` | 8 ta yangi jadval: `courier_settings`, `courier_shifts`, `deliveries`, `delivery_events`, `delivery_declines`, `courier_ops`, `courier_sync_issues`, `telegram_order_messages`; hammasi do'kon siyosati (RLS) ostida, tashqi kalitlar `NO ACTION` | yangi (bo'sh) | tashqi kalitlar uchun `stores`, `branches`, `users`, `devices`, `orders` da qisqa `SHARE ROW EXCLUSIVE`, `locked()` | yo'q. `down()` jadvallarni **o'chiradi** (yetkazishlar tarixi bilan): kod qaytarilganda yurgizilmaydi, eski kodga xalaqit bermaydi |
| `2027_01_11_100100_add_current_index_to_order_assignments` | qisman indeks `order_assignments_current_index (assigned_at, id) WHERE is_current` (har daqiqadagi «qabul qilinmagan biriktirish» tekshiruvi) | o'rta (buyurtmaga 1–2 qator) | `CONCURRENTLY`: yozuv to'xtamaydi | yo'q |
| `2027_01_12_100100_create_courier_wave_k2_tables` | 4 ta yangi jadval: `courier_cash_accounts`, `courier_cash_entries` va `courier_cash_handovers` (faqat qo'shiladi, trigger), `courier_earnings`; hammasi do'kon siyosati (RLS) ostida, tashqi kalitlar `NO ACTION`. `deliveries.cash_booking` (nullable), `deliveries_cash_due_index` (qisman) `deliveries_cash_unbooked_index` o'rniga, muammo qarori ro'yxatiga `cash_settled` | yangi (bo'sh); `deliveries`, `courier_sync_issues` kichik | tashqi kalitlar uchun `stores`, `branches`, `users`, `orders`, `deliveries`, `courier_shifts`, `courier_sync_issues`, `pos_shifts`, `cash_movements` da qisqa `SHARE ROW EXCLUSIVE`, `locked()`; CHECK lar `NOT VALID` + `VALIDATE`; indekslar `CONCURRENTLY` | yo'q. `down()` `courier_cash_entries` da yozuv yoki `cash_settled` qarori bo'lsa **rad etadi** (hech narsa o'zgarmaydi), bo'lmasa jadvallarni o'chiradi: kod qaytarilganda yurgizilmaydi, eski kodga xalaqit bermaydi |

**8-bosqich: hamkor ilovasi (2027_01_11, 2027_01_13)**

| Migratsiya | Nima qiladi | Jadval hajmi | Qulf | Tinch soat |
|---|---|---|---|---|
| `2027_01_11_100100_create_order_alert_tables` | 3 ta yangi jadval: `order_alerts` (180 kun), `order_alert_deliveries` (30 kun), `order_alert_subscriptions`; hammasi do'kon siyosati (RLS) ostida, tashqi kalitlar `NO ACTION` | yangi (bo'sh) | tashqi kalitlar uchun `stores`, `branches`, `orders`, `users`, `devices` da qisqa `SHARE ROW EXCLUSIVE`, `locked()` | yo'q. `down()` jadvallarni signallar tarixi va xodimlarning signal sozlamalari bilan **o'chiradi**: kod qaytarilganda yurgizilmaydi, eski kodga xalaqit bermaydi |
| `2027_01_11_100200_add_order_alert_columns_to_devices_table` | `devices.alert_ready_at`, `alert_blocked_at` (nullable) | o'rta | faqat metama'lumot: `ACCESS EXCLUSIVE` bir lahza, `locked()` | yo'q |
| `2027_01_11_100300_add_sms_proof_to_devices_table` | `devices.sms_proof`, `sms_proof_at` (nullable; 51-bo'lim) | o'rta | faqat metama'lumot, `locked()` | yo'q. `down()` ni yangi kod ishlab turganda bajarmang: hamkor ilovasiga SMS bilan kirish shu ustunga yozadi |
| `2027_01_11_100400_add_phone_sms_proof_to_users_table` | `users.phone_sms_proof` (nullable; 51-bo'lim) | **katta** (`users`) | faqat metama'lumot, `locked()` | yo'q. `down()` haqida yuqoridagidek: xodimning SMS bilan har kirishi shu ustunga yozadi |
| `2027_01_13_100100_create_branch_pause_and_alert_setting_tables` | 2 ta yangi jadval: `branch_pauses` (tugaganidan keyin 180 kun), `partner_alert_settings` (signal SMS'i uchun qo'shimcha raqamlar: shaxsiy ma'lumot); do'kon siyosati (RLS) ostida, tashqi kalitlar `NO ACTION` | yangi (bo'sh) | tashqi kalitlar uchun `stores`, `branches`, `users` da qisqa `SHARE ROW EXCLUSIVE`, `locked()` | yo'q. `down()` ni pauzadagi filial bor paytda bajarmang: uni endi hech narsa o'zi ochmaydi |
| `2027_01_13_100200_add_purpose_to_phone_verifications_table` | `phone_verifications.purpose` (nullable): SMS kod nima uchun yuborilgani | kichik (besh daqiqalik kodlar) | faqat metama'lumot, `locked()` | yo'q. `down()` kirish uchun bo'lmagan kodlarni o'chiradi |
| `2027_01_18_100300_add_kind_to_order_refund_requests_table` | `order_refund_requests.kind` (nullable; `goods` yoki `delivery_fee`, `CHECK`). Eski qatorlar to'ldirilmaydi: null = eski ma'no (BILLING.md "Komissiya asosi") | kichik | faqat metama'lumot, `locked()`; `CHECK` `NOT VALID`, so'ng `VALIDATE` | yo'q. `down()` ni yangi kod ishlab turganda bajarmang: haq uchun qaytarilgani unutiladi. Eski kodga qaytishdan oldin yetkazish haqi uchun kutayotgan so'rovlarni hal qiling (tasdiqlang yoki rad eting): eski kod ularni butun buyurtmaning ulushi deb, komissiyasi bilan qaytaradi |

9-bosqich migratsiyalarining hech biri `orders` ga tegmaydi. Tekshirilgan (C0-I1): `users` ga yozuvchi ochiq tranzaksiya 7 soniya turganda
migratsiya 5 soniya qayta urinib kutdi, shu vaqt ichida `users` ga boshqa yozuvlar ko'pi bilan 0,3 s kutdi.

Yarim qolgan `CONCURRENTLY` qurilishni tekshirish (bo'sh qaytishi kerak):

```bash
docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT indexrelid::regclass FROM pg_index WHERE NOT indisvalid"'
```

Chiqsa: `docker compose exec -u www-data scheduler php artisan migrate --force` ni qayta ishga tushiring (migratsiya
`migrations` jadvaliga yozilmagan bo'lsa o'zi qayta quradi); yozilgan bo'lsa `DROP INDEX CONCURRENTLY <nom>` va shu
migratsiyani qayta yurgizing (DEPLOY.md, 7-bo'lim).

## 47. Hisobni o'chirish va mijoz ilovasi hisoblari (9-bosqich, C0-I1)

### 47.1. Sozlamalar (`backend/.env`)

| O'zgaruvchi | Standart | Ma'nosi |
|---|---|---|
| `ACCOUNT_DELETION_ENABLED` | `false` | Hisobni o'chirishni **so'rash** ochiqmi (`POST /me/deletion`, `POST /me/deletion/code`). O'chiq turganda ham: holatni ko'rish, bekor qilish, kutayotgan so'rovlarni kunlik ish bajarishi, kirishda belgilarni qaytarish ishlaydi |
| `ACCOUNT_DELETION_MARKER_KEY` | bo'sh | O'chirilgan hisob belgilarining HMAC kaliti, kamida 32 belgi: `openssl rand -base64 48` |
| `ACCOUNT_DELETION_WAIT_DAYS` | 14 | So'rovdan o'chirishgacha kutish |
| `ACCOUNT_DELETION_MARKER_MONTHS` | 12 | Qarz yoki ishlatilgan promokod yozilgan belgi necha oy saqlanadi (faqat naqd taqiqi bo'lsa — taqiq tugaguncha) |
| `ACCOUNT_DELETION_POSTPONE_DAYS` | 30 | Tugamagan (to'lanmagan) buyurtma yoki shikoyat o'chirishni ko'pi bilan necha kun ushlab turadi. Pul — cheksiz: mijozga qaytarilmagan pul (buyurtma qaysi holatda bo'lmasin, kim qaytarishi kerak bo'lmasin), hal qilinmagan qaytarish so'rovi, to'langan, lekin yakunlanmagan buyurtma. Keshbek pul hisoblanmaydi |
| `CUSTOMER_BOT_CODE_ENABLED` | `true` | Mijoz ilovasining kirish kodi avval Telegram botdan, bo'lmasa SMS. `false` — faqat SMS: Telegram uzoq ishlamay qolsa yoki bot tokeni almashtirilsa. `auth/*` PHP-FPM'ning **`default`** pulida, buyurtma berish (`POST /orders`) bilan birga (`FPM_DEFAULT_CHILDREN`, 4 ishchi): Telegram javob bermasa bitta so'rov ishchini 2,5 soniyagacha band qiladi, keyin 45 soniya hech kim Telegram'ni kutmaydi (`bot_code.timeout`, `.down_for`), kod SMS bilan ketadi. Jurnalda `A sign-in code could not be handed to Telegram` ko'paysa va `[pool default] ... max_children` chiqsa — o'chiring |
| `CUSTOMER_APP_ENABLED` va boshqa `CUSTOMER_APP_*` | `false` | Mijoz ilovasining yo'llari (`config/customer_app.php`; `backend/.env.example` da izohlari bilan) |

Muhitdan o'qilmaydigan, kodda turgan qiymatlar: `account_deletion.run_seconds` (100: kunlik ishning vaqt byudjeti;
ishning o'z chegarasi 140 s, `reports` ishchisiniki 150 s, navbat ishni 180 s dan keyin qayta beradi),
`customer_app.proof_return_days` (30), `customer_app.new_account.per_30_days` (3).

**Yoqish tartibi.** (1) `ACCOUNT_DELETION_MARKER_KEY` ni yarating va `backend/.env` ga yozing; (2) kalitni parol
menejeriga ham saqlang (zaxira nusxadan tiklashda `.env` bilan birga kerak); (3) shundan keyingina
`ACCOUNT_DELETION_ENABLED=true`. `app:check-production` (konteyner ishga tushishida) kalitni **faqat** o'chirish
yoqilgan bo'lsa talab qiladi: kalit yo'q va o'chirish o'chiq — deploy o'tadi; o'chirish yoqilgan va kalit yo'q yoki
32 belgidan qisqa — deploy to'xtaydi va nima yozish kerakligini aytadi. Kalit yozilgan bo'lsa, u kalit o'chiq
turganda ham tekshiriladi (qisqa kalit bilan birinchi belgilar yozilib qolmasin).

**Kalit mijoz ilovasiga ham kerak** (`CUSTOMER_APP_ENABLED=true` dan oldin yozing). Ilovada «Bu hisob meniki emas» yoki
«Telegram'ga kira olmayman» deb yangi hisob ochilganda eski hisobning amaldagi naqd taqiqi va ishlatilgan
promokodlari shu kalit bilan xeshlangan raqam ostida yangi hisobga o'tadi (qarz o'tmaydi: u eski hisobda qoladi).
Kalit yo'q bo'lsa hech narsa buzilmaydi: yangi hisob ochiladi, lekin bu belgi yozilmaydi, ya'ni taqiq va promokod
chegarasini shu yo'l bilan aylanib o'tsa bo'ladi. Kutayotgan o'chirish so'rovi ham raqam xeshini eslab qolmaydi: kalit
keyin yozilsa va shu orada raqam isboti boshqa hisobga o'tgan bo'lsa, eski hisob o'chirilganda belgi faqat Telegram
ID bo'yicha topiladi (Telegram ham yo'q bo'lsa umuman yozilmaydi). `app:check-production` bu holatda deployni
to'xtatmaydi, faqat ogohlantiradi.

**Kalitni yo'qotish yoki almashtirish nimaga olib keladi.** Belgi jadvalida (`erased_account_markers`) telefon ham,
Telegram ID ham ochiq turmaydi: faqat shu kalit bilan hisoblangan HMAC. Kalit o'zgarsa yoki yo'qolsa, eski belgilar
hech kimga mos kelmaydi: hisobini o'chirib qayta kelgan mijozning **qarzi, naqd olib ketish taqiqi va ishlatilgan bir
martalik promokodlari qaytmaydi** (pul yo'qotish va suiiste'mol yo'li), va buni tuzatib bo'lmaydi (eski raqamlar
bazada yo'q). Shuning uchun: kalit bir marta yaratiladi, hech qachon almashtirilmaydi, `.env` zaxirasi bilan birga
saqlanadi. Kalit sizib chiqsa ham undan faqat «shu raqam ilgari hisob o'chirganmi» degan savolga javob olinadi.

### 47.2. Jadval (scheduler)

| Vaqt | Nima | Navbat |
|---|---|---|
| 04:10 (Toshkent), har kuni | `ErasePendingAccounts` (`account-deletion-daily`): muddati kelgan so'rovlarni bajaradi (shaxsiy ma'lumotni o'chiradi, keshbekni kuydiradi, belgi yozadi), to'siq bo'lsa to'xtatib turadi, 2 kun oldin eslatma yuboradi, o'chirilgan hisoblarning kech yozilgan tokenlarini tozalaydi | `reports` (bitta nusxa: `ShouldBeUnique`; bir yurishda ulgurmagani ertasiga) |
| 04:50, har kuni | `customer-app:prune`: 30 kundan eski kirish xabarnomalari (`sign_in_notices`) va raqam isboti o'tkazmalari (`phone_proof_handovers`) | scheduler ichida |

Kunlik ish `ACCOUNT_DELETION_ENABLED` ga qaramaydi (kalit o'chirilgandan keyin ham kutayotgan so'rovlar bajariladi).
Kalit (`MARKER_KEY`) yo'q bo'lsa hisoblar o'chirilmaydi va so'rovlar kutib turadi. Qo'lda yurgizish:

```bash
docker compose exec -u www-data scheduler php artisan tinker --execute='dispatch_sync(new App\Domain\Account\Deletion\ErasePendingAccounts);'
```

Pul sababli 30 kundan ortiq to'xtab turgan o'chirish boshqaruv markazining «Diqqat talab qiladi»
ro'yxatida chiqadi (`account_deletion_held`, buyurtmaga havola bilan; qatorda sababi yozilgan): pulni qaytaring va qaytarilganini
belgilang, so'rovni hal qiling yoki buyurtmani yakunlang, shundan keyin tungi ish yangi
kunni belgilaydi (2 kun keyin, mijozga Telegram'da xabar bilan). Restoran sobiq kuryerga qarz bo'lsa ham shu yerda chiqadi
(havola do'kon sahifasiga): do'kon pulni bersin va kuryerlar hisobida belgilasin. Kuryer do'konga qarz bo'lsa ro'yxatga chiqmaydi:
do'kon egasiga xabar boradi va o'sha kundan 30 kun o'tgach hisob o'chadi, qarz va ism do'kon yozuvida qoladi. Har do'konga
aytilgani uning jurnalida: `account.deletion_courier_cash`.

### 47.3. Qo'llab-quvvatlash buyruqlari

```bash
# Mijozning kirish raqamini almashtirish (SIM yo'qolgan, Telegram ham yo'q). Sabab audit jurnaliga yoziladi
docker compose exec -u www-data scheduler php artisan customer:change-phone <users.id> +998901234567 --reason="..."

# O'chirilgan hisob belgisidan telefon yoki Telegram kalitini olib tashlash (raqam boshqa odamga o'tgan:
# yangi egasiga begona qarz yoki taqiq tushmasin). --reason va --by shart, audit jurnaliga yoziladi
docker compose exec -u www-data scheduler php artisan account-deletion:clear-marker --phone=+998901234567 --reason="..." --by="..."
docker compose exec -u www-data scheduler php artisan account-deletion:clear-marker --telegram=123456789 --reason="..." --by="..."

# Mijoz nomidan hisobini o'chirishni so'rash (ilovaga ham, Mini App'ga ham kira olmaydi yoki ariza yozgan).
# Terminalda ishlating (-it): buyruq kimning hisobi ekanini ko'rsatib, tasdiq so'raydi
docker compose exec -it -u www-data scheduler php artisan account-deletion:request <users.id> --reason="..." --by="operator, murojaat raqami"
```

**`account-deletion:request` dan oldin odamni tekshiring**: buyruq buni o'zi qila olmaydi. Murojaat hisobdagi raqamdan
yoki o'sha Telegram'dan kelgan bo'lsin, yoki odam ism, raqam oxiri va hisob ochilgan oyni aytib bersin; shubha bo'lsa
so'ramang. Buyruq niqoblangan ism va raqamni, Telegram bor-yo'qligini, ochilgan oyni, yo'qoladigan keshbekni yoki
qarzni ko'rsatadi va «ha» ni kutadi (javobsiz yoki `--no-interaction` bilan — yo'q). Keyin hammasi odatdagi so'rovdek:
hamma seans yopiladi, Telegram'ga xabar ketadi, o'sha 14 kun va o'sha to'siqlar, hisob egasi kirib bekor qila oladi.
Farqi: SMS kod so'ralmaydi va `ACCOUNT_DELETION_ENABLED` o'chiq bo'lsa ham ishlaydi (u kalit mijozning o'zi
so'rashi uchun). Rad etiladi: xodim, do'kon egasi, kuryer, RIZQIM va do'kon tekshiruvchisi (app review) hisoblari,
bloklangan yoki o'chirilgan hisob, tugamagan buyurtma yoki qaytarilmagan pul, `ACCOUNT_DELETION_MARKER_KEY` yo'q.
Tasdiqdan keyin keshbek paydo bo'lib qolsa, hech narsa yozilmaydi: qayta ishga tushiring.

**Raqam yangi egasiga o'tgan va u ilovada «meniki emas» degan bo'lsa**, unga eski egasining naqd taqiqi va promokod
belgisi tushadi (qarzi emas). U murojaat qilsa: `account-deletion:clear-marker --phone=…` uni bo'shatadi.

Audit jurnalidagi amallar: `account.deletion_requested` (`via`: `app`, `miniapp` yoki `admin`; `admin` da kim va nega), `account.deletion_canceled` (mijoz o'zi, bloklangani yoki xodim
bo'lgani uchun), `account.erased`, `account.marker_cleared`, `account.marker_clear_not_found`; raqam almashsa
`customer.phone_changed`.

### 47.4. Deploy'dan keyin nima ochiladi

Ikkala kalit ham o'chiq turganda (`CUSTOMER_APP_ENABLED`, `ACCOUNT_DELETION_ENABLED`) yangi ochiladigan yo'llar:
`GET /me/deletion` (hamma uchun `{state: "none"}`) va `POST /me/deletion/cancel` (409 `not_requested`); ikkalasi ham
faqat chaqiruvchining o'z hisobini o'qiydi. `POST /me/deletion`, `…/code` — 403 `account_deletion_off`; mijoz
ilovasining yo'llari — 403 `customer_app_off` (`GET /app/config` dan tashqari: u hech narsani rad etmaydi). Mijozning
telefon orqali kirishi (`POST /auth/phone/verify`, `account: staff` siz) ham yopiq.

### 47.5. Kod orqaga qaytarilsa

Bot orqali yuborilgan kontakt endi `users.phone_verified_at` ni `phone_verified_via = 'telegram'` bilan to'ldiradi. Eski kod
`phone_verified_via` ni bilmaydi va bunday raqamni SMS bilan tasdiqlangan deb hisoblaydi. Shuning uchun kod bu versiyadan
oldingisiga qaytarilsa, eski kod ishga tushishidan oldin bitta so'rov bajariladi (yangi versiyada kontakt qayta yuborilsa,
tasdiq qaytadi):

```sql
UPDATE users SET phone_verified_at = NULL WHERE phone_verified_via = 'telegram';
```

### 47.6. Mijoz ilovasini o'chirishdan oldin: kutayotgan o'chirish so'rovlari

`CUSTOMER_APP_ENABLED=false` bo'lsa ilovaga kirib bo'lmaydi (403 `customer_app_off`), so'rov paytida esa hisobning
hamma seansi yopilgan. Demak **Telegram'i yo'q** hisob o'z so'rovini bekor qila olmay qoladi, kunlik ish esa uni
baribir o'chiradi. Telegram'i bor hisob Mini App orqali kirib bekor qila oladi, unga hech narsa qilish shart emas.

Kimlar kutayotganini ko'rish (shaxsiy ma'lumotsiz):

```sql
SELECT r.id, r.user_id, r.execute_after
FROM account_deletion_requests r JOIN users u ON u.id = r.user_id
WHERE r.state = 'pending' AND COALESCE(u.telegram_id, '') = ''
ORDER BY r.execute_after;
```

1. **Shoshilinch bo'lmasa**: `ACCOUNT_DELETION_ENABLED=false` qiling (yangi so'rov kelmaydi, bekor qilish ishlayveradi),
   yuqoridagi ro'yxat bo'shaguncha kuting (odatda 14 kun, to'siq bo'lsa ko'proq), keyin `CUSTOMER_APP_ENABLED=false`.
2. **Hozir o'chirish kerak bo'lsa**: ilovani o'chiring va o'sha kuni, 04:10 dagi ishdan oldin, shu hisoblarning kunini
   ilova qaytadigan kundan keyinga suring (bu yerda 30 kun; muddatni qisqartirmang: odamga aytilgan kun bor):

   ```sql
   UPDATE account_deletion_requests r SET execute_after = r.execute_after + INTERVAL '30 days', reminded_at = NULL
   FROM users u WHERE u.id = r.user_id AND r.state = 'pending' AND COALESCE(u.telegram_id, '') = '';
   ```

   Ilova qaytmasa, surilgan kun kelganda hisoblar o'chiriladi: bu odamning o'z so'rovi, uni butunlay to'xtatib qo'ymang.
3. **Odam qo'llab-quvvatlashga yozib bekor qilishni so'rasa** (kimligini tekshirib):

   ```bash
   docker compose exec -u www-data scheduler php artisan tinker --execute='app(App\Domain\Account\Deletion\AccountDeletion::class)->cancel(App\Models\User::findOrFail(<users.id>));'
   ```

   Audit jurnaliga `account.deletion_canceled` yoziladi (bajaruvchi sifatida hisob egasi ko'rinadi: murojaat raqamini
   qo'llab-quvvatlash tizimida qoldiring).

## 48. Mijoz ilovasini sinovchilar uchun yoqish va qaytarib o'chirish (9-bosqich, C1-I)

Kalit bitta va hamma uchun: `CUSTOMER_APP_ENABLED`. "Faqat sinovchilarga" degan alohida ro'yxat yo'q; ilova do'konga
chiqmagan paytda uni faqat APK berilgan odam ishlata oladi, ular esa **haqiqiy** hisob, buyurtma va pul bilan ishlaydi.
Avval sinov serverida (`stg`) o'ting.

### 48.1. Yoqish tartibi

Hammasi `backend/.env` da, boshqasi aytilgan bo'lsa shu yerda yozilgan. Ro'yxatga **qo'shiladi**, eski qiymatlar o'chirilmaydi.

| # | Nima | Qiymat | Bo'lmasa nima bo'ladi |
|---|---|---|---|
| 1 | `ACCOUNT_DELETION_MARKER_KEY` | bir marta yaratiladi (47.1) | «meniki emas» bilan naqd taqiqini aylanib o'tsa bo'ladi |
| 2 | `CORS_ALLOWED_ORIGINS` | `...,https://localhost` | ilova ochiladi, lekin birorta so'rovi o'tmaydi |
| 3 | `REVERB_ALLOWED_ORIGINS` (Docker'da **ildiz** `.env`) | `...,localhost` (host, `https://` siz; `*` bo'lsa shart emas) | jonli yangilanish yo'q, ilova so'rov bilan yangilanadi |
| 4 | SMS (`SMS_DRIVER` va provayder kalitlari) | haqiqiy provayder | kirish kodi kelmaydi. Notanish raqamlar chegarasi: `CUSTOMER_APP_UNKNOWN_SMS_*` (28-bo'lim, «Kod yuborish chegaralari») |
| 5 | `TELEGRAM_BOT_USERNAME`, `SITE_URL` | bot va sayt | ilovadagi yordam va shartlar havolalari bo'sh yoki noto'g'ri |
| 6 | `CUSTOMER_APP_MIN_VERSION`, `CUSTOMER_APP_LATEST_VERSION`, `CUSTOMER_APP_STORE_URL` | `0.0.0`, chiqarilgan versiya, bo'sh | sinovda darvoza kerak emas |
| 7 | `ACCOUNT_DELETION_ENABLED` | `true`, faqat 1-qadamdan keyin | ilovada "Hisobni o'chirish hozircha ishlamaydi" |
| 8 | Push: `FIREBASE_CREDENTIALS_JSON` serverda ([PUSH.md](PUSH.md)); APK yig'ilishida `FIREBASE_APP_ID`, `FIREBASE_API_KEY`, `FIREBASE_SENDER_ID`, `FIREBASE_PROJECT_ID` | bitta Firebase loyihasi | ilova pushsiz ishlaydi |
| 9 | `links.<domen>` | `links` xizmati (`docker-compose.yml`, profil `links`, `ANDROID_CERT_SHA256`) **birinchi o'rnatishdan oldin**. Proksi (`infra/edge/Caddyfile`) bu hostni xizmatga o'zi ulaydi; tekshirish: `curl -si https://links.<domen>/.well-known/assetlinks.json` 200 va JSON bersin (xizmat o'chiq bo'lsa 503) | to'lovdan keyin odam ilovaga o'zi qaytadi (Custom Tab'ni yopadi); buyurtma holati baribir to'g'ri |
| 10 | `CUSTOMER_APP_ENABLED` | `true`, **eng oxirida** | telefon bilan kirish va ilovaning yangi yo'llari 403 `customer_app_off` ("o'chiq" nima degani: 48.2, 3-band) |

Qo'llash (konteynerlar qayta yaratiladi, `reverb` 3-qadam uchun):

```bash
docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler reverb
```

`php artisan app:check-production` ilova yoqilgan-u, 2 yoki 3-qatordagi manzil yozilmagan bo'lsa ogohlantiradi. 2-qatordagi ro'yxatni konteyner ishga tushishda o'qiydi:
ilovaning dastlabki so'rovlariga (`OPTIONS`) nginx'ning o'zi javob beradi, PHP ishchisi band bo'lmaydi. Shuning uchun `.env` o'zgarsa, konteyner qayta **yaratiladi** (`restart` yetmaydi).

Tekshirish: birinchisi `"enabled":true` ni, ikkinchisi `access-control-allow-origin: https://localhost` ni ko'rsatsin.

```bash
curl -s https://api.<domen>/api/v1/app/config
curl -si -X OPTIONS https://api.<domen>/api/v1/orders -H 'Origin: https://localhost' \
  -H 'Access-Control-Request-Method: POST' -H 'Access-Control-Request-Headers: authorization,idempotency-key' | grep -i access-control
```

APK: `VITE_API_URL=https://api.<domen>/api/v1 customer/mobile/scripts/build.sh release` (manzil APK ichida qotib qoladi: `stg` va
production uchun alohida yig'iladi). `android/key.properties` bo'lmasa debug kaliti bilan imzolanadi: keyin haqiqiy
kalitli versiya uning ustiga o'rnatilmaydi, sinovchi eskisini o'chiradi. Birinchi kirgan odam bilan telefon ro'yxatidan
o'ting: [CUSTOMER_DEVICE_TEST.md](CUSTOMER_DEVICE_TEST.md). Haqiqiy kalitli fayllar GitHub'da yig'iladi: [CUSTOMER_APP.md](CUSTOMER_APP.md).

**10-qadamdan oldin: ilova uchun alohida yozilgan narx va yashirishlar.** Ilova Telegram menyusi bilan sotadi: `mobile`
kanaliga yozilgan narx, yashirilgan taom va brend qoidasi **o'qilmaydi**, hamkor paneli ularni endi ko'rsatmaydi (qatorlar
o'chirilmaydi, saqlashda o'zgarmay qoladi). Qaysi do'konda bunday qator borligini ko'ring (faqat o'qiydi; `POSTGRES_USER`
bilan, uni do'kon himoyasi, ya'ni RLS, cheklamaydi):

```bash
docker compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"' <<'SQL'
SELECT s.id, s.name, r.narx, r.yashirin, r.brend_foiz, r.brend_yashirin
FROM (
    SELECT store_id, sum(narx) AS narx, sum(yashirin) AS yashirin, sum(brend_foiz) AS brend_foiz, sum(brend_yashirin) AS brend_yashirin
    FROM (
        SELECT c.store_id, (NOT c.is_hidden AND c.price IS NOT NULL)::int AS narx, c.is_hidden::int AS yashirin, 0 AS brend_foiz, 0 AS brend_yashirin
        FROM channel_prices c JOIN products p ON p.id = c.product_id AND p.deleted_at IS NULL
        WHERE c.channel = 'mobile'
        UNION ALL
        SELECT store_id, 0, 0, (NOT is_hidden)::int, is_hidden::int FROM brand_channels WHERE channel = 'mobile'
    ) q
    GROUP BY store_id
) r
JOIN stores s ON s.id = r.store_id
ORDER BY s.id;
SQL
```

Bo'sh javob: hech narsa qilinmaydi. Qator chiqsa, o'sha do'konga yozing: ilovada narxlar Telegram'dagidek bo'ladi; ilovada
yashirilgan taom yoki brend sotilmasligi kerak bo'lsa, uni Telegram'da ham yashirsin (yoki stopga qo'ysin).

### 48.2. O'chirish tartibi

1. Yangi buyurtmani to'xtatish yetarli bo'lsa, ilovani o'chirmang: `CUSTOMER_APP_MIN_VERSION` ni chiqarilganidan baland
   qiling. Ilova "yangilang" ekranini ko'rsatadi, buyurtmalarini kuzatish ochiq qoladi.
2. To'liq o'chirishdan oldin 47.6: Telegram'i yo'q va hisobini o'chirishni so'ragan odamlar bekor qila olmay qoladi.
3. `CUSTOMER_APP_ENABLED=false`, keyin `docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler`. **"O'chiq" degani:**
   - **To'xtaydi** (403 `customer_app_off`): ilovada telefon bilan yangi kirish; kirgan odamda esa raqamni almashtirish va
     "yangi qurilmadan kirildi" xabari. `GET /app/config` `"enabled":false` deydi, kirish ekrani shuni ko'rsatadi.
   - **Ishlayveradi**: kirib bo'lganlar ilovada qoladi. Menyu, savat, buyurtma, to'lov, push va sessiyani yangilash hamma
     mijozlar uchun umumiy yo'llar, kalit ularga tegmaydi. Kim chiqib ketsa, qayta kira olmaydi.
   - **Reja ko'proq talab qilmaydi** (PHASE9_PLAN.md, 4-bo'lim "Yoqish" va 6): faqat kirish va yangi yo'llar yopiladi. Bu
     xato emas: yo'ldagi buyurtmasi bor odam uni kuzata oladi. Kirganlarni ham to'xtatish kerak bo'lsa: 1-band
     (`MIN_VERSION`, tavsiya; darvoza ilovaning o'zida, server eski versiyani rad etmaydi) yoki 4-band. Kalitning o'zi ularni ham to'xtatishi kerak desangiz, bu yangi qaror va server ishi.
4. Ilova serverga umuman ulanmasin desangiz: 2- va 3-sozlamadan `https://localhost` va `localhost` ni oling (`reverb` ni ham
   qayta yarating). Telefondagi sessiya kodi (yangilash, chiqish) brauzer emas, unga CORS ta'sir qilmaydi.
5. O'zgarmaydi: Mini App, hamkor paneli, kuryer ilovasi, kassa. `ACCOUNT_DELETION_MARKER_KEY` **o'chirilmaydi**.
   Qaytadan yoqish: faqat 10-qadam (va 4-bandda olingan bo'lsa, 2–3).

### 48.3. Matnda qotib qolgan muddatlar

Ilova va Mini App'ning o'chirish oynasida "14 kun" va "12 oygacha" deb yozilgan
(`customer/miniapp/src/i18n/extra/accountDeletion.ts`; saytda `infra/landing/site/hisobni-ochirish.html`).
`ACCOUNT_DELETION_WAIT_DAYS` yoki `ACCOUNT_DELETION_MARKER_MONTHS` o'zgarsa, ikkalasi ham o'zgartiriladi.

---

## 49. Kuryer ilovasini yoqish, kundalik ish va o'chirish (7-bosqich, K1)

Ilova har do'konga alohida yoqiladi: `courier_app` bayrog'i (boshqaruv markazi → Tizim → Funksiyalar). Bayroqsiz do'konda hech
narsa o'zgarmaydi: kuryer bugungidek Mini App va Telegram'dan ishlaydi. Bayroq yoqilgach ham Mini App ishlayveradi, ikkalasi
bitta buyurtmani ko'rsatadi. **K1–K2 faqat sinov do'konida yoqiladi**, pilot joylashuv (K3) dan keyin (PHASE7_PLAN.md, K4).

### 49.1. Yoqish tartibi

| # | Nima | Qiymat | Bo'lmasa nima bo'ladi |
|---|---|---|---|
| 1 | Migratsiyalar | 46-bo'limdagi "7-bosqich" jadvali; tinch soat kerak emas | — |
| 2 | `COURIER_CODE_KEY` (`backend/.env`) | bir marta: `openssl rand -hex 32`; `APP_KEY` emas | «Mijozdan kod so'raladi» sozlamasi kuchsiz: yangi buyurtmalar kodsiz topshiriladi |
| 3 | `REVERB_ALLOWED_ORIGINS` (Docker'da **ildiz** `.env`) | ro'yxatda API hosti bor (`api.<domen>`; `*` bo'lsa shart emas) | jonli yangilanish yo'q, ilova har 15 soniyada so'raydi |
| 4 | Push: `FIREBASE_CREDENTIALS_JSON` serverda ([PUSH.md](PUSH.md)) | ilova bilan bitta Firebase loyihasi | yopiq ilovaga taklif yetmaydi: ilova ochiq turishi kerak |
| 5 | SMS provayderi | haqiqiy | kirish kodi kelmaydi. Kuryer do'kon xodimlari ro'yxatida, telefon raqami yozilgan bo'lsin |
| 6 | APK (pastda) | kuryer telefoniga o'rnatiladi | — |
| 7 | Bayroq `courier_app`, do'kon bo'yicha | yoqiq, **eng oxirida** | ilova va «Kuryerlar» sahifasi 403 `courier_app_off` |
| 8 | Hamkor paneli → Kuryerlar → Sozlamalar | taklif yoki darhol biriktirish, kutish vaqti, kod, bir vaqtdagi buyurtmalar soni; **pul limiti va yetkazish haqi** (pastda) | standart: taklif, 3 daqiqa, kodsiz, 3 ta; limit 0, haq hisoblanmaydi |

2–4 dan keyin (kuryer kodi ishlaydigan hamma konteyner):
`docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler reverb`.

APK (`courier/` ichida; imzo: `android/key.properties`, bo'lmasa debug kaliti bilan chiqadi va haqiqiy kalitli versiya uning
ustiga o'rnatilmaydi):

```bash
flutter build apk --release --split-per-abi --target-platform android-arm,android-arm64 \
  --dart-define=RIZQIM_API_URL=https://api.<domen>/api \
  --dart-define=RIZQIM_REVERB_KEY=<REVERB_APP_KEY> --dart-define=RIZQIM_REVERB_URL=wss://<reverb hosti> \
  --dart-define=FIREBASE_APP_ID=... --dart-define=FIREBASE_API_KEY=... \
  --dart-define=FIREBASE_SENDER_ID=... --dart-define=FIREBASE_PROJECT_ID=...
```

Yangi versiya: boshqaruv markazi → POS va obunalar → Versiyalar, ilova «Kuryer ilovasi». «Majburiy» belgisi eskirgan ilovada **kirish va
yangi smenani** to'xtatadi (426 `app_outdated`); yo'ldagi buyurtma oxirigacha ishlaydi.

Tekshirish: sinov kuryeri kiradi, smena boshlaydi, bitta buyurtma biriktiriladi, taklif ovoz bilan keladi, topshiriladi.

**Kuryer puli (K2): bayroqdan oldin va darhol keyin.** Alohida bayroq yo'q: `courier_app` yoqilgan zahoti har naqd buyurtma kuryer
hisobiga yoziladi va limit ishlaydi.

1. **Ilovaning eng kichik versiyasi.** K1 versiyasi ishlaydi, lekin to'lanadigan summani faqat rad javobida ko'rsatadi va pul sahifasi
   yo'q. K2 APK si **`0.2.0+2`** (K1 niki `0.1.0+1` edi; raqam `courier/pubspec.yaml` va `lib/src/app_config.dart` da birga o'zgaradi):
   uni Versiyalar sahifasida «Majburiy» qilib qo'ying, kuryerlarga o'rnating.
2. **Kassa ilovasi** ham K2 li bo'lsin: eskisida «Kuryerlar puli» sahifasi yo'q (pul panel yoki Mini App orqali olinadi, smenaga tushmaydi).
3. **Limitni do'kon bilan oldindan kelishib oling.** Bayroq o'chiq paytda sozlamalar ochilmaydi (403), yoqilganda esa standart **0** darhol
   ishlaydi: kuryer to'lamasdan naqd buyurtma ololmaydi. Shuning uchun bayroqni buyurtma kam paytda, kuryerlar smena boshlashidan oldin yoqing va
   shu zahoti ega «Sozlamalar»da limit, yetkazish haqi va smena oxiri qoidasini yozsin. Alohida kuryerniki: «Pul» → «Limitni o'zgartirish».
   Bayroq K1 dan beri yoqiq do'konda limit 0 K2 **joylangan zahoti** ishlaydi: limitni deploy'dan keyin darhol yozing yoki deploy'gacha bayroqni o'chirib turing.
4. **Kim pul oladi**: `courier_cash.manage` ega va menejerda bor. Kassirda `pos.cash_in_out` bo'lmasa har safar menejer PIN'i so'raladi.
5. Sinov: limit 0 da kuryer rad oladi → kassada to'laydi → olib ketadi → topshiradi → hisobi nol, X da «Kuryer puli» alohida qatorda.

**Kod kimdan so'raladi.** Faqat uni ko'ra oladigan mijozdan: buyurtmani o'zi (Mini App yoki ilovadan) bergan. Xodim telefon
orqali yoki kassada yozgan buyurtma kodsiz topshiriladi. Rejim yetkazish yaratilganda qotadi: sozlama faqat yangi buyurtmalarga.
`COURIER_CODE_KEY` ni yo'lda kodli buyurtma bor paytda **o'zgartirmang va o'chirmang**: almashsa mijoz ekranidagi eski kod o'tmaydi,
bo'sh bo'lsa kuryer kod bilan topshira olmaydi (xodim paneldan tasdiqlaydi).

### 49.2. Kundalik ish

| Belgi | Qayerda | Nima qilinadi |
|---|---|---|
| Hech kim olmadi | xodimga Telegram va push; panelda «Hozir» | kuryerni qo'lda tanlash |
| Yetkazib bo'lmadi | xodimga Telegram tugmalari, panel, Mini App | qayta urinish, boshqa kuryer yoki bekor qilish |
| Muammolar | panel → Kuryerlar → Muammolar | ilova internetsiz yozgan, lekin server qabul qilmagan amal: «yetkazilgan» deb belgilash yoki yopish |
| Smena egasiz qoldi (`needs_reassign`) | xodimga xabar | kuryer chiqib ketgan yoki bloklangan, tugallanmagan buyurtmasi bor: kuryer bilan bog'lanish, buyurtmani boshqasiga berish yoki «ovqat qaytdi». Kuryer qayta kirib davom etsa ham bo'ladi |

| «Kuryer avval … to'lashi kerak» | ilova, panel, hamkor ilovasi, xodimga Telegram («Pulni oldim» tugmasi) | pulni kassada yoki panelda olish; bo'lmasa limitni oshirish. Hamma kuryerda chiqsa, limit yozilmagan (0) |
| Limitdan oshgan (`over_limit`), puli hal bo'lmagan (`cash_unsettled`) | panel → Kuryerlar → Muammolar | birinchisi internetsiz olib ketilgan: pulni olib, yopish. Ikkinchisi: pul kimda ekanini so'rab, qaror berish |

**Kuryer puli: nimani kuzatish kerak**

- `courier:cash-retry` (har 10 daqiqa) — buyurtma topshirilganda yozilmay qolgan pul va daromadni yozadi. Buyurtma va kassa buni kutmaydi. Odatda
  «0 delivery(ies) booked» va «0 earning(s) written». Har safar yozayotgan bo'lsa (hisob band bo'lyapti) yoki pastdagi so'rovda eski qator tursa, logdagi xatoni ko'ring. Ilova o'chiq
  do'konni o'tkazib yuboradi. Qo'lda: `docker compose exec -u www-data backend php artisan courier:cash-retry`.

```sql
-- 30 daqiqadan beri yozilmagan naqd (bo'sh bo'lishi kerak; ilova o'chiq do'konniki qayta yoqilguncha turadi)
SELECT id, store_id, courier_id, completed_at FROM deliveries
WHERE cash_booking = 'due' AND completed_at < now() - interval '30 minutes' ORDER BY id;
-- Balans yozuvlar yig'indisiga teng emas (doim bo'sh bo'lishi kerak; chiqsa dasturchiga)
SELECT a.store_id, a.courier_id, a.balance, coalesce(sum(e.amount), 0) AS yozuvlar
FROM courier_cash_accounts a LEFT JOIN courier_cash_entries e ON e.store_id = a.store_id AND e.courier_id = a.courier_id
GROUP BY a.id HAVING a.balance <> coalesce(sum(e.amount), 0);
-- 30 daqiqadan beri yozilmagan daromad (bo'sh bo'lishi kerak; ilova o'chiq do'konniki qayta yoqilguncha turadi)
SELECT store_id, delivery_id, courier_id, received_at, payload->'earning_due' AS belgi FROM delivery_events
WHERE type = 'delivered' AND payload->'earning_due' IS NOT NULL AND received_at < now() - interval '30 minutes' ORDER BY id;
```

- **Daromad har safar yozilmasa** (uchinchi so'rovda bir qator turaversa): `courier:cash-retry` uni har 10 daqiqada qayta urinadi va xatosini logga yozadi. Pul va
  balansga ta'siri yo'q, kuryer faqat o'sha daromadini ko'rmaydi. Sababini log bo'yicha dasturchi tuzatadi, keyin o'zi yoziladi. **35 kundan** eski qatorga
  urinilmaydi: shungacha tuzating. Belgini bazada o'chirmang, daromad yo'qoladi.
- **`ReviewCashNotices` ishi** (navbat, `default`): kassa smenasi ochilganda yoki yopilganda kuryer puli xabarlarini qayta ko'radi (kassa ochiq bo'lsa tugma olinadi,
  yopilsa qaytadi). Kassa uni kutmaydi, bir marta uriniladi. Yiqilsa hech narsa yo'qolmaydi: `courier:cards-sweep` bir soat ichida o'rnini bosadi, eskirgan tugma esa
  bosilganda pul yozmaydi va sababini aytadi.

- Yozuvlarni bazada tuzatib bo'lmaydi: o'zgartirish va o'chirishni trigger rad etadi. Xato qarz «Qarzdan kechish», yetishmagani «Qarz yozish» bilan tuzatiladi.
- Pul do'kon va kuryer orasida: RIZQIM hamyoni, komissiya va hisob-kitobga kirmaydi.

**Yetib bormagan ovqat ombordan «chiqit» bo'lib chiqadi (K2, retsepti bor do'konlar).** Yetkazilmagani uchun bekor qilingan buyurtmaning masalliqlari endi
ombor qoldig'idan chiqadi va hisobotda «Pishgan taom bekor qilindi» bo'lib ko'rinadi. Alohida yoqilmaydi, `costing:sweep` ichida:

- **deploy'dan keyingi birinchi yugurish** (5 daqiqa ichida) oxirgi **72 soatdagi** shunday bekor qilishlarni birdan yozadi;
- **har kecha 04:17** (`--catch-up`) oxirgi **35 kunni** qayta ko'radi, ya'ni birinchi kechada eskilari ham tushadi;
- topshirilib, keyin puli qaytarilgan onlayn buyurtma ham shu ikki yugurishda (oxirgi 7 va 35 kun) tannarxi va ombor chiqimi bilan yoziladi;
- chiqitning sanasi bekor qilingan kun bo'ladi: o'tgan kunlarning chiqiti ko'payishi mumkin. Do'kon so'rasa, sababi shu. Ombor nazorati yoqilgunga qadar bekor
  qilingani yozilmaydi, bitta qator ikki marta yozilmaydi.
- Kodni qaytarsangiz yangi chiqit yozilmaydi, yozilgani qoladi (ombor daftari faqat qo'shiladi); sanoq (inventarizatsiya) farqni to'g'rilaydi.

Ishlar (`scheduler`): `courier:offers-expire` (har daqiqa), `courier:shifts-sweep` (har 5 daqiqa; 16 soatlik smena va
telefonida birorta ham jonli sessiya qolmagan smena; 16 soatdan oshganida tugallanmagan buyurtmasi bo'lsa buyurtma kuryerda qoladi, yangisi berilmaydi, do'konga bir marta
«smenasi 16 soatdan oshdi» deb yoziladi, smena oxirgi buyurtma bilan o'zi yopiladi: `courier_shifts.over_hours_at`),
`courier:cards-sweep` (har soat; Telegram kartalaridan mijoz ma'lumotini olish), `courier:prune` (kuniga 03:47: jurnal 180 kun,
koordinata 30 kun), `courier:signals-sweep` (har daqiqa; faqat joylashuv yoqilganda, 49.6). Takliflar o'tmay qolsa, avval `scheduler` ni tekshiring.

**Smena telefondagi sessiya bilan tugaydi.** Javobsiz taklif har holda darhol keyingi kuryerga o'tadi
(xodim qo'lda tanlagan bo'lsa do'konga qaytadi). Qolgani sessiyani kim tugatganiga bog'liq:

- **Xodimning ishisiz** (kuryer o'zi chiqdi, eski token qayta ishlatildi, muddat o'tdi, boshqa telefonlardagi sessiyalar
  yopildi, xodim uning kirish telefonini almashtirdi): kuryer qabul qilgan buyurtma **undan olinmaydi**, chunki ovqat allaqachon qo'lida bo'lib, «oldim» telefonda
  yuborilmay turgan bo'lishi mumkin. Tugallanmagan buyurtmasi (qabul qilingan yoki yo'ldagi) bo'lsa smena «egasiz» belgilanadi:
  yangi buyurtma kelmaydi, xodimga bir marta xabar boradi, buyurtmalar xodim boshqasiga bermaguncha yoki kuryer qayta kirib
  yetkazmaguncha unda turadi, oxirgisi bilan smena ham tugaydi. Tugallanmagani bo'lmasa smena darhol tugaydi.
- **Xodimning ishi** («Barcha sessiyalarni yopish», blok, xodimlardan chiqarish, qurilmani bekor qilish): olib ketilmaganlari do'konga qaytadi, qabul qilinganlari ham; yo'lda ovqati bo'lsa smena «egasiz» belgilanadi.

Oddiy token yangilash va smenani boshqa telefonga ko'chirish smenani tugatmaydi. O'chiq yotgan telefon: refresh token muddati
(30 kun) yoki 16 soat, qaysi biri oldin kelsa.

Telefon yo'qolsa: boshqaruv markazi → Mijozlar va yordam → Foydalanuvchilar → kuryer → «Barcha sessiyalarni yopish» (kuryer ishdan ketgan bo'lsa ega uni
xodimlardan chiqaradi). Sessiya shu zahoti 401 bo'ladi, olib ketilmagan buyurtmalar do'konga qaytadi;
yo'ldagi ovqat uniki bo'lib qoladi. Kuryer yangi telefonda kirib smenani «shu qurilmaga ko'chirish» bilan davom ettiradi.
Eski telefondagi yuborilmagan amallar o'chmaydi: o'sha kuryer qayta kirsa ketadi.

### 49.3. Joylashdan oldin tekshiruv

Skriptlar **dasturchi kompyuterida** (yoki CI da) ishlaydi, serverda emas: PHP, Dart/Flutter va o'z PostgreSQL'i kerak, bazani
bo'shatib oladi. `courier-e2e.sh` ga yana `redis-server` va Node kerak (`npm ci`: `packages/ts/api-client`, u yerda `npm run build` ham, va `customer/miniapp`).

```bash
courier/tool/server-check.sh   # ilova ma'lumot qatlami haqiqiy Laravel va soxta serverda, javoblar bir xil
scripts/courier-e2e.sh         # bitta kuryer kuni: mijoz, do'kon, ilova, Reverb, Mini App; kuryer puli kassa, panel va Telegram tugmasi bilan (Telegram soxta);
                               # joylashuv: haqiqiy redis-geo, telefon yuboradigan to'plamlar, mijoz sahifasi, jim qolgan telefon
```

Ikkalasi o'z bazasini (`rizqim_courier_e2e`) yaratadi va o'chiradi. CI: `courier-stack-e2e`; APK va hajmi: `courier-android`.

### 49.4. O'chirish va kodni qaytarish

1. **Yangi biriktirishni to'xtating**: do'kon kuryerni ilovadan tashqari tanlaydi, kuryerlar smenani tugatadi.
2. **Yo'ldagilarni tugating va hisobni yoping.** Bayroq yonida jonli yetkazish, ochiq smena va hisobi yopilmagan kuryerlar soni
   turadi: uchalasi 0 bo'lsin. Pul: qarzi borniki olinadi, do'kon qarz bo'lsa «Pul berish», yozilmay qolgani uchun 10 daqiqa kuting
   (`courier:cash-retry`). Yo'ldagi ovqatning o'zi bayroqni o'chirishga to'sqinlik qilmaydi (buyurtma eski usulda tugaydi), lekin uning naqdi keyin
   avtomatik yozilmaydi: shuning uchun avval tugating.
3. **Bayroqni o'chiring.** Hisobi yopilmagan kuryer bo'lsa boshqaruv markazi rad etadi va summalarni ko'rsatadi. Shoshilinch bo'lsa
   shu oynada belgi qo'yib, sabab yozib majburan o'chiring: ro'yxat do'kon egasiga boradi, summalar ilova qayta yoqilguncha
   o'zgarmaydi (ilova o'chiq paytda ularni yopib ham bo'lmaydi). Ilova 403 `courier_app_off` oladi va buni ekranda aytadi; smenalar tugaydi (yo'lda ovqati bori
   belgilanib qoladi). Buyurtmalar kuryerida qoladi va Mini App'dan eski usulda tugaydi.
4. **Tekislang** (2-qadam 0 bo'lmagan bo'lsa shart). Buyurtmaga tegmaydi, bayroq yoqiq bo'lsa rad etadi:

```bash
docker compose exec -u www-data backend php artisan courier:reconcile <do'kon id>           # faqat ko'rsatadi
docker compose exec -u www-data backend php artisan courier:reconcile <do'kon id> --apply   # yozadi
```

Eski kodga qaytish: avval hamma do'konda 1–4, keyin kod. **Migratsiyalar qaytarilmaydi** (`down()` jadvallarni tarix bilan
o'chiradi; pul yozuvi bo'lsa K2 niki rad etadi), `COURIER_CODE_KEY` ham o'chirilmaydi. K1 kodida pul hisobi yuritilmaydi: K2 dan K1 ga
qaytishda ham hisoblarni nolga keltirib, bayroqni o'chirib qayting. «Majburiy» versiyani ham oldingisiga qaytaring. Qayta yoqish: faqat 7-qadam; yetkazishlar buyurtmalarga o'zi tenglashadi, o'chiq paytda topshirilgan naqd buyurtma «hal qilinadigan»lar ro'yxatiga tushadi, balans o'zgarmaydi. Eski kod yangi jadvallarni bilmaydi: kuryer tarixi
bor filialni o'chirish xato beradi (tashqi kalit `NO ACTION`), hisob o'chirilganda esa yetkazishdagi eshik koordinatalari va izohlar qoladi.

### 49.5. Tiyinli narxlar: pilotdan oldin ko'rib chiqish

Kassa va kuryer faqat butun so'm bilan ishlaydi. Narxda tiyin bo'lsa, buyurtma summasi yoki kuryer hisobi `,50` bilan tugaydi va
uni naqd pulda oxirigacha yopib bo'lmaydi. Endi tizim **yangi** tiyinli narxni qabul qilmaydi (422), lekin **eski** saqlangani
o'zgarmagan: yaxlitlanmaydi, egasi butun so'm yozguncha ishlayveradi. So'rov **faqat o'qiydi** va har do'konda qayerda nechta
shunday narx qolganini ko'rsatadi. Rol va kirish buyrug'i 50-bo'limdagidek. Do'konning umumiy yetkazish narxi bu yerda **yo'q**
(shifrlangan ustunda turadi), uni pastdagi ikkinchi buyruq o'qiydi. Ikkalasi ham hech narsa chiqarmasa, hammasi joyida.

```sql
BEGIN READ ONLY;
SET LOCAL statement_timeout = '60s';
SET LOCAL row_security = off;
WITH narx (store_id, joyi, summa) AS (
    SELECT store_id, 'hudud: yetkazish narxi', delivery_price FROM delivery_zones
    UNION ALL
    SELECT store_id, 'qadoq narxi', unit_price FROM branch_packaging_rules
    UNION ALL
    SELECT store_id, 'promo-kod: eng ko''p chegirma', max_discount_amount FROM promo_codes WHERE type = 'percentage'
    UNION ALL
    SELECT store_id, 'kuryer: bir yetkazish haqi', pay_amount FROM courier_settings
    UNION ALL
    SELECT store_id, 'kuryer: do''kon limiti', cash_limit FROM courier_settings
    UNION ALL
    SELECT store_id, 'kuryer: shaxsiy limit', cash_limit FROM courier_cash_accounts
    UNION ALL
    SELECT store_id, 'kuryer: hisobidagi qoldiq', balance FROM courier_cash_accounts
    UNION ALL
    SELECT store_id, 'banket: paket narxi', per_person_price FROM banquet_packages
    UNION ALL
    SELECT store_id, 'banket: qo''shimcha narxi', price FROM banquet_extras
    UNION ALL
    SELECT store_id, 'banket: zal ijarasi', price FROM banquet_hall_rates
    UNION ALL
    SELECT e.store_id, 'banket: ochiq tadbir narxi', l.unit_price
    FROM banquet_event_lines l JOIN banquet_events e ON e.id = l.banquet_event_id
    WHERE e.status NOT IN ('settled', 'cancelled')
)
SELECT n.store_id, coalesce(s.name, 'hamma do''kon (umumiy promo-kod)') AS dokon, n.joyi,
       count(*) AS nechta, min(n.summa) AS eng_kichik, max(n.summa) AS eng_katta
FROM narx n LEFT JOIN stores s ON s.id = n.store_id
WHERE n.summa <> trunc(n.summa)
GROUP BY n.store_id, s.name, n.joyi
ORDER BY n.store_id NULLS FIRST, n.joyi;
COMMIT;
```

Do'konning umumiy yetkazish narxi (`payment_settings.delivery_fee`), u ham faqat o'qiydi va boshqa sozlamani chiqarmaydi:

```bash
docker compose exec -u www-data backend php artisan tinker --execute='
foreach (App\Models\Store::query()->withoutGlobalScopes()->orderBy("id")->cursor() as $store) {
    try { $fee = $store->payment_settings["delivery_fee"] ?? 0; } catch (Throwable) { echo "{$store->id}: sozlama ochilmadi\n"; continue; }
    if (is_numeric($fee) && fmod((float) $fee, 1) != 0) { echo "{$store->id} {$store->name}: {$fee}\n"; }
}'
```

**Nima qilinadi.** Narxni do'kon egasi panelda (promo-kodni boshqaruv markazida) butun so'mga o'zgartiradi; bazada qo'lda
yaxlitlamang. Kuryer hisobida tiyin qolgan bo'lsa: butun qismini oddiy yo'l bilan qabul qiling yoki bering, so'ng qolgan tiyinni
aynan o'sha summada «Qarzdan kechish» (kuryer qarzdor) yoki «Qarz yozish» (do'kon qarzdor) bilan yoping: tiyinli summa faqat shu ikki
amalda va faqat hisobni nolga tushirsa qabul qilinadi. Eski narxdagi `,50` li naqd buyurtma limiti 0 bo'lgan kuryerga berilsa,
olib ketishdan oldingi to'lov ham `,50` chiqadi va to'liq yig'ilmaydi; shuning uchun narxlarni pilotdan **oldin** tuzating.

### 49.6. Kuryer joylashuvi (K3): yoqish, kuzatish, o'chirish

Smenadagi kuryerning telefoni 30 soniyada bir marta qayerdaligini yuboradi; mijoz uni faqat o'z buyurtmasi yo'lda paytda, xodim esa «Hozir»
ro'yxatida ko'radi. Marshrut saqlanmaydi: faqat **oxirgi nuqta**, 3 daqiqa, alohida `redis-geo` konteynerida (diskka yozmaydi). Bazaga, jurnalga va logga
koordinata ham, token ham tushmaydi. Standart holatda **o'chiq**, hech kimdan joylashuv so'ralmaydi.

**Yoqish** (har qadam alohida qaytariladi, tartibini buzmang):

1. **Yangi relizni joylang.** `redis-geo` u bilan birga ko'tariladi va bo'sh turadi. Tekshirish: `docker compose ps redis-geo` — `healthy`. Ko'tarilmasa
   deploy to'xtamaydi, faqat ogohlantiradi.
2. **Kalit va umumiy tugma** (`backend/.env`; kalit `APP_KEY` ham, `COURIER_CODE_KEY` ham emas):

   ```bash
   openssl rand -hex 32        # chiqqanini COURIER_INGEST_KEY ga yozing
   # COURIER_INGEST_KEY=...
   # COURIER_GPS_ENABLED=true
   docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler
   docker compose exec -u www-data backend php artisan app:check-production   # "OGOHLANTIRISH ... joylashuv/redis-geo" bo'lmasin
   docker compose exec -u www-data backend php artisan courier:geo-status     # status: ok
   ```
3. **Do'konga yoqing**: boshqaruv markazi → Tizim → Funksiyalar → «Kuryer joylashuvi» (`courier_gps`), avval faqat sinov do'koni. Ilova buni 2 daqiqa ichida
   biladi, smenani qayta boshlash shart emas.
4. **Ruxsat bermagan telefon.** Standart holatda u ham ishlayveradi, faqat joyi ko'rinmaydi. Ega panelda «Kuryerlar → Sozlamalar → Kuryerning joylashuvi» da «Joylashuvsiz smena boshlanmaydi» ni
   yoqsa, ruxsatsiz kuryer yangi smena boshlay olmaydi va ilova sababini aytadi. O'sha joyda «Buyurtmasiz paytda ham ko'rinsin» ham bor; ikkalasi faqat bayroq yoqilgan do'konda chiqadi.
   Bayroqdan oldin boshlangan smenalarga tegilmaydi.

**Nimani kuzatish kerak**

| Qayerda | Me'yor | Bo'lmasa |
|---|---|---|
| Monitoring → Holat, `courier_geo.status` (yoki `courier:geo-status`) | `ok` (o'chiq serverda `off`) | `fail`: `docker compose logs redis-geo`, so'ng `docker compose up -d redis-geo`. Buyurtma, kassa, smena va pul ishlayveradi |
| `batches_per_minute` | yo'ldagi kuryer × 2 atrofida | kuryer bor, son 0: telefonlar yetib kelmayapti (nginx, `geo` puli, ruxsat) |
| `memory.percent`, `evicted_keys` | bir necha foiz, 0 | `evicted_keys` o'ssa ildiz `.env` da `REDIS_GEO_MAXMEMORY` va `REDIS_GEO_MEM_LIMIT` ni birga oshiring |
| `docker compose logs backend`: `geo ... "POST /api/v1/courier/locations"` | 200, ~10–30 ms | 503 — `redis-geo`; 429 — chegara; 401 ko'p — smena tugagan yoki kalit almashgan (telefon o'zi to'xtaydi) |

**Kuryerdan xabar kelmay qolsa** (`courier:signals-sweep`, har daqiqa). Telefonga bir marta «joylashuv kelmayapti» pushi, uzoq cho'zilsa xodimga bir marta xabar boradi.
30 daqiqa jim turgan va **birorta buyurtmasi yo'q** kuryerning smenasi o'zi yopiladi (sababi `stale`); buyurtma qabul qilgani yoki yo'lda ovqati bori hech qachon yopilmaydi
(ovqat allaqachon unda, telefoni esa aloqasiz bo'lishi mumkin): restoran xabar oladi va kerak bo'lsa buyurtmani o'zi boshqa kuryerga beradi. Yopilish pul
hisobiga tegmaydi: kuryerda restoran puli bo'lsa xabarda shu yoziladi. Yangi takliflar jim kuryerga eng oxirida boradi. `redis-geo` yoki `scheduler` to'xtab turgan
vaqt hech kimga jimlik deb yozilmaydi: sanash qayta boshlanadi. Server tashqaridan yopilib qolsa ham (Caddy, nginx, tarmoq, uzoq deploy) shunday: 3 daqiqadan beri **hech bir**
kuryer eshitilmasa va kamida uchtasi birga jim bo'lgan bo'lsa, bu bizning uzilish (6 soatgacha). Smenada bir-ikki kuryergina bo'lsa kassa, panel yoki mijoz sahifasi so'rov yubora olganiga
qaraladi: olgan bo'lsa telefonning o'zi jim, olmagan bo'lsa ko'pi bilan 1 soat kutiladi. Sonlar: `config/courier.php`, `gps.outage`.

| Kim | Nimani oladi | Qachon |
|---|---|---|
| Kuryer | «joylashuv kelmayapti» pushi | buyurtma bilan 5 daqiqa, buyurtmasiz 15 daqiqa jimlikdan keyin; bir jimlikda bir marta, 30 daqiqada ko'pi bilan bitta |
| Menejer va ega (Telegram) | «… telefonidan signal kelmayapti»: yo'ldagi va hali olib ketilmagan buyurtmalari | buyurtmasi bor kuryer 10 daqiqa jim; bir jimlikda bir marta |
| Menejer va ega (Telegram) | «… signal kelmadi, smenasi yopildi. Unda restoran puli bor» | smena `stale` bilan yopildi va kuryerda pul bor. Puli yo'q bo'lsa xabar bormaydi |

Kuryer aybdor degani emas: internet yo'q joy, batareya tejash yoki ilovani telefon o'zi yopgani. Avval qo'ng'iroq qiling. Shu xabarlar ko'paysa kuryerning telefoni
sozlanmagan (ilovada «Telefonni sozlash»).

**Shikoyat bo'lsa**

| Nima deyishadi | Nima bo'lgan | Nima qilinadi |
|---|---|---|
| Mijoz: «xaritada kuryer yo'q» | Kuryer hali olib ketmagan; undan oldin boshqa mijoz bor; kuryer shu safardagi boshqa mijozning uyidan 300 m ichida (uning manzili ko'rinmasligi uchun; «sizga olib kelyapti» yozuvi turadi); 2 daqiqadan beri (telefonlar sekinlatilgan bo'lsa ko'proq, pastda) nuqta yo'q; nuqta noaniq (100 m dan qo'pol) yoki soxta | Xodim «Hozir» ro'yxatida oxirgi aloqani ko'radi. Buyurtmaning o'ziga ta'siri yo'q |
| Kuryer: «joylashuv qayta yoqilmayapti» | Bayroq o'chirilib yoqilganda telefon buni keyingi so'rovida biladi (2 daqiqagacha); server tomonda kutish yo'q | Smena kartasida «Qayta yoqish» darhol ishlaydi |

**Yuk ko'p bo'lsa** (`geo` 429/503 doimiy, protsessor band): telefonlardan siyrakroq yuborishni so'rang. Muddati tugagach o'zi avvalgi holiga qaytadi:

```bash
docker compose exec -u www-data backend php artisan courier:geo-pressure 120 --minutes=60   # 60, 120 yoki 300 soniyada bir
docker compose exec -u www-data backend php artisan courier:geo-pressure off
```

Narxi: mijoz kuryerning **eskiroq joyini** ko'radi. Odatda nuqta 2 daqiqagacha ko'rsatiladi, 60/120/300 da 3, 5 va 11 daqiqagacha (kuryer xaritada goh ko'rinib, goh yo'qolib turmasligi uchun);
yoshi sahifada yozilgan. Shuning uchun 120 va 300 faqat server ko'tarolmayotganda. Ochiq turgan mijoz sahifasi sekinlashishni keyingi so'rovida biladi va o'zi ham daqiqada bir so'raydi, kutayotgani ham.

**O'chirish** (istalgan paytda, buyurtma yo'lda bo'lsa ham; smena yopilmaydi, pul va yetkazishga ta'siri yo'q):

- **Bitta do'kon**: `courier_gps` bayrog'ini o'chiring. Kuryerlarning nuqtalari shu zahoti o'chadi, tokenlari ishlamaydi.
- **Hamma do'kon**: `backend/.env` da `COURIER_GPS_ENABLED=false`, so'ng 2-qadamdagi `up -d --force-recreate`. Telefonlar 401 olib o'zi to'xtaydi. Qolgan nuqtalar 3
  daqiqada (sekinlatilgan bo'lsa ko'pi bilan 12), signallar bir kunda o'zi yo'qoladi; darhol kerak bo'lsa `docker compose restart redis-geo`.
- **Shoshilinch**: `docker compose stop redis-geo`. Mijoz va xodim nuqtani ko'rmaydi, telefon 503 oladi, boshqa hamma narsa ishlaydi.

Eski kodga qaytish: avval bayroq, keyin kod. K3 dan oldingi kod `redis-geo` ni bilmaydi, konteyner qolsa zarari yo'q.

**Kalitni almashtirish** (`COURIER_INGEST_KEY` oshkor bo'lsa): yangi qiymat va 2-qadamdagi `up -d --force-recreate`. Eski tokenlar shu zahoti 401 oladi; ilova keyingi
`/courier/me` da yangisini oladi. Smena va sessiyalar uzilmaydi.

**`php artisan cache:clear` / `optimize:clear`** kuryerlarni endi chiqarib yubormaydi: smena kaliti keshdan alohida, tozalanmaydigan joyda. Shu reliz
joylanayotgan paytda ochiq smenalarning eski joydagi kaliti ham o'qiladi.

---

## 50. Bekor qilingan buyurtmada qaytmay qolgan pul: bir martalik tekshiruv

Bugungi kodda buyurtma faqat bitta yo'l bilan to'lanadi (keshbek ham yo to'liq, yo umuman; `OrderPaidOneWayTest`), va
bekor qilish pulni qaytaradi yoki «qo'lda qaytarish» belgisini qo'yadi. Eski kod (2026-10-21 gacha) yoki bazaga qo'lda
yozilgan qatorlar bundan chetda qolgan bo'lishi mumkin. So'rov **faqat o'qiydi** va hech kimga aytilmagan yoki yarim
yo'lda qolgan pulni topadi. «Tugagan» — bekor qilingan, rad etilgan yoki qaytarilgan buyurtma. `sabab` ustuni:

- `belgisiz` — buyurtma tugagan, to'lov esa hali `paid` va qo'lda qaytarish belgisi yo'q;
- `boshqa_usul` — xuddi shu, lekin to'lov buyurtmaning usulidan emas (keshbek buyurtmada boshqa to'lov yoki aksincha);
- `yozuvsiz` — buyurtma tugagan va o'zi `paid`, lekin birorta `paid` yoki `refunded` to'lov yozuvi yo'q (ochilib
  to'lanmaganlari hisobga kirmaydi) va tarixida ham qaytarish izohi yo'q;
- `so'ralgan` — RIZQIM Paylov'dan qaytarishni so'ragan, javob hali yo'q (buyurtma holati qanday bo'lmasin). `qachondan` bir
  necha soat ichida bo'lsa odatiy hol; tizim 7 kundan beri o'zgarmagan qatorni qayta so'ramaydi, bunisi **tiqilib qolgan**;
- `ko'rikda` — to'lov `paid`, lekin unda ovqatxona kassasidan qaytarish ko'rigi yozilgan (odatda bunday to'lov `refunded`);
- `ortiqcha` — buyurtma tugamagan yoki yetkazilgan, lekin to'langani summasidan ko'p; faqat ortiqchasi ko'rsatiladi.

**Qaysi rol bilan.** Quyidagi buyruqdagi bosh rol (`$POSTGRES_USER`) yoki `rizqim_app`: ikkovi hamma do'konni ko'radi.
`rizqim_tenant` bilan emas. `row_security = off` shuni qo'riqlaydi: qator himoyasi biror qatorni yashiradigan rolda
so'rov bo'sh natija emas, **xato** beradi. `statement_timeout` so'rov ish bazasini uzoq band qilmasligi uchun; shu chegaraga
urilsa, uni oshirmang, tiklangan zaxira nusxada ishga tushiring.

```bash
docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
```

```sql
BEGIN READ ONLY;
SET LOCAL statement_timeout = '60s';
SET LOCAL row_security = off;
WITH requests AS (  -- tasdiqlangan qaytarishlar, taqsimoti yozilmagani (eski) to'liq hisoblanadi
    SELECT r.id, r.order_id, r.amount,
           CASE WHEN jsonb_typeof(r.execution->'allocations') = 'array'
                 AND NOT jsonb_path_exists(r.execution->'allocations', '$[*] ? (!(exists(@.payment_id)) || !(exists(@.amount)))')
                THEN r.execution->'allocations' ELSE '[]' END AS parts
    FROM order_refund_requests r WHERE r.status = 'approved'
), parts AS (
    SELECT r.order_id, (a->>'payment_id')::bigint AS payment_id, (a->>'amount')::numeric AS amount
    FROM requests r CROSS JOIN LATERAL jsonb_array_elements(r.parts) a
), shares AS (
    SELECT payment_id, sum(amount) AS amount FROM parts GROUP BY 1
), unplaced AS (  -- qaysi to'lovdan qaytgani noma'lum qism: buyurtmaning jamisidan ayriladi
    SELECT order_id, sum(amount) AS amount FROM (
        SELECT order_id, amount FROM requests WHERE jsonb_array_length(parts) = 0
        UNION ALL
        SELECT s.order_id, s.amount FROM parts s
        WHERE NOT EXISTS (SELECT 1 FROM payments p WHERE p.id = s.payment_id AND p.order_id = s.order_id AND p.status IN ('paid', 'refunded'))
    ) u GROUP BY 1
), held AS (
    SELECT o.id AS order_id, p.provider, p.amount - coalesce(s.amount, 0) AS qolgan, o.total_price,
           coalesce(p.payload#>>'{paylov,refund,requested_at}', p.payload#>>'{store_refund_review,reported_at}')::timestamptz AS qachondan,
           CASE WHEN p.payload#>>'{paylov,refund,status}' IN ('requested', 'retrying') THEN 'so''ralgan'
                WHEN jsonb_typeof(p.payload->'store_refund_review') = 'object' THEN 'ko''rikda'
                WHEN o.status NOT IN ('canceled', 'rejected', 'refunded') THEN NULL
                WHEN (p.provider = 'keshbek') <> (coalesce(o.payment_method, '') = 'keshbek') THEN 'boshqa_usul'
                ELSE 'belgisiz' END AS sabab
    FROM orders o JOIN payments p ON p.order_id = o.id LEFT JOIN shares s ON s.payment_id = p.id
    WHERE p.status = 'paid' AND o.channel NOT IN ('pos_hall', 'pos_takeaway')
      AND p.payload->>'manual_refund_required' IS DISTINCT FROM 'true' AND p.payload->>'refunded_manually_by' IS NULL
), money AS (
    SELECT order_id, sabab, provider, qolgan, qachondan FROM held WHERE sabab IS NOT NULL AND qolgan > 0
    UNION ALL
    SELECT order_id, 'ortiqcha', string_agg(DISTINCT provider, '+'), sum(qolgan) - max(total_price), NULL
    FROM held WHERE sabab IS NULL GROUP BY order_id HAVING sum(qolgan) > max(total_price)
    UNION ALL
    SELECT o.id, 'yozuvsiz', o.payment_method, o.total_price, NULL
    FROM orders o
    WHERE o.status IN ('canceled', 'rejected', 'refunded') AND o.payment_status = 'paid' AND o.channel NOT IN ('pos_hall', 'pos_takeaway')
      AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id AND p.status IN ('paid', 'refunded'))
      AND NOT EXISTS (SELECT 1 FROM order_status_histories h WHERE h.order_id = o.id AND h.notes LIKE '%avtomatik qaytarilmadi%')
)
SELECT o.uuid, to_char(o.created_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Tashkent', 'YYYY-MM-DD HH24:MI') AS sana,
       o.status, o.payment_method AS usul, o.payment_owner AS hisob, o.total_price AS jami,
       string_agg(DISTINCT m.sabab, ', ') AS sabab,
       string_agg(m.provider || ' ' || m.qolgan, ', ' ORDER BY m.provider, m.qolgan) AS qaytmagan,
       coalesce(max(u.amount), 0) AS taqsimsiz_qaytgan, sum(m.qolgan) - coalesce(max(u.amount), 0) AS qaytmagan_jami,
       to_char(min(m.qachondan) AT TIME ZONE 'Asia/Tashkent', 'YYYY-MM-DD HH24:MI') AS qachondan
FROM money m JOIN orders o ON o.id = m.order_id LEFT JOIN unplaced u ON u.order_id = o.id
GROUP BY o.id HAVING sum(m.qolgan) > coalesce(max(u.amount), 0)
ORDER BY o.created_at;
COMMIT;
```

`taqsimsiz_qaytgan` — tasdiqlangan, lekin qaysi to'lovdan ekani yozilmagan (eski) qaytarishlar: ular `qaytmagan_jami` dan
ayrilgan, to'liq qoplagan buyurtma chiqmaydi. «Qo'lda qaytarish» belgisi bor to'lov ham chiqmaydi: u boshqaruv markazida
ko'rinib turibdi.

Bo'sh natija — qolgan pul yo'q. Qator chiqsa u **gumon**, isbot emas: avval provayder kabinetida (keshbekda — mijoz
kartasidagi tarixda) pul haqiqatan qaytmaganini tekshiring. Keyin:

- `belgisiz`, `boshqa_usul`, yetkazilgan buyurtmadagi `ortiqcha` — boshqaruv markazida shu buyurtmaga qaytarish so'rovi
  oching (ikki xodim);
- `so'ralgan` — Paylov kabinetida holatini ko'ring; tiqilib qolganini moliya jamoasi hal qiladi, ustidan yangi so'rov
  ochmang (pul ikki marta qaytishi mumkin);
- `ko'rikda` — «Diqqat talab qiladi» ro'yxatidagi ko'rikni yakunlang;
- `yozuvsiz` va tugamagan buyurtmadagi `ortiqcha` ga so'rov ochib bo'lmaydi, ularni moliya jamoasi alohida hal qiladi.

Kassa buyurtmalari kirmaydi. Bugungi kodda bekor qilinayotgan keshbek buyurtmada boshqa to'langan to'lov uchrasa, `critical`
log yoziladi (`Keshbek order … has other paid money`) va to'lov boshqaruv markazidagi «Mijozga qaytarilmagan pul» ro'yxatida
pul qaytarilguncha turadi, shuning uchun bu so'rov uni ko'rsatmaydi. So'rov matnini `RefundCheckSqlTest` shu fayldan o'qib tekshiradi.

## 50.1. Joylashdan oldin: eski «qo'lda qaytarish» belgilarini sanash

Oldingi kodda RIZQIM hisobiga tushgan pulni «qaytarildi» deb belgilab bo'lmasdi. Shuning uchun joylangandan keyingi birinchi
kuni «Bugun»dagi **Mijozga qaytarilmagan pul** ro'yxatiga puli kabinetda ancha avval qaytarilgan buyurtmalar ham tushadi. So'rov
**faqat o'qiydi** va ularni kim qaytarishi va to'lov turi bo'yicha sanaydi (rol, kirish buyrug'i va chegaralar 50-bo'limdagidek):

```sql
BEGIN READ ONLY;
SET LOCAL statement_timeout = '60s';
SET LOCAL row_security = off;
WITH shares AS (  -- tasdiqlangan ulushlar; belgi qaysilarini qoplagani bilan
    SELECT p.id, sum((s.row->>'amount')::numeric) AS decided,
           sum((s.row->>'amount')::numeric) FILTER (WHERE s.n <= coalesce((p.payload->>'refunded_manually_covers')::int, 0)) AS covered,
           min((s.row->>'approved_at')::timestamptz) AS approved_at
    FROM payments p CROSS JOIN LATERAL jsonb_array_elements(p.payload->'manual_refund_approved') WITH ORDINALITY AS s(row, n)
    WHERE p.status = 'paid' AND jsonb_typeof(p.payload->'manual_refund_approved') = 'array'
    GROUP BY p.id
), owed AS (
    SELECT o.id AS order_id, p.provider,
           CASE WHEN p.provider = 'cash' THEN 'ovqatxona, naqd' WHEN o.payment_owner = 'STORE' THEN 'ovqatxona, o''z hisobidan' ELSE 'RIZQIM' END AS kim,
           CASE WHEN p.payload->>'manual_refund_required' = 'true' THEN p.amount ELSE least(p.amount, coalesce(s.decided, 0)) END
             - CASE WHEN p.payload->>'refunded_manually_by' IS NULL THEN 0
                    WHEN p.payload->>'refunded_manually_amount' IS NOT NULL THEN least(p.amount, (p.payload->>'refunded_manually_amount')::numeric)
                    WHEN coalesce((p.payload->>'refunded_manually_covers')::int, 0) = 0 THEN p.amount
                    ELSE least(p.amount, coalesce(s.covered, 0)) END AS qolgan,
           coalesce((p.payload->>'manual_refund_flagged_at')::timestamptz, s.approved_at, o.updated_at AT TIME ZONE 'UTC') AS qachondan
    FROM payments p JOIN orders o ON o.id = p.order_id LEFT JOIN shares s ON s.id = p.id
    WHERE p.status = 'paid' AND p.provider <> 'keshbek' AND o.deleted_at IS NULL AND o.channel IN ('telegram', 'mobile')
      AND p.shift_id IS NULL  -- kassa olgan pulni faqat kassa qaytaradi, belgilanmaydi
      AND (p.payload->>'manual_refund_required' = 'true' OR p.payload->>'manual_refund_approved' IS NOT NULL)
      AND p.payload->>'manual_refund_settled' IS NULL
      AND (o.status IN ('canceled', 'rejected', 'refunded') OR p.payload->>'manual_refund_approved' IS NOT NULL
           OR p.payload->>'manual_refund_reason' = 'paylov_cancel_failed')
)
SELECT kim, provider, count(DISTINCT order_id) AS buyurtma, sum(qolgan) AS jami,
       to_char(min(qachondan) AT TIME ZONE 'Asia/Tashkent', 'YYYY-MM-DD') AS eng_eski,
       to_char(max(qachondan) AT TIME ZONE 'Asia/Tashkent', 'YYYY-MM-DD') AS eng_yangi
FROM owed WHERE qolgan > 0
GROUP BY kim, provider ORDER BY kim, provider;
COMMIT;
```

Bo'sh natija — hech narsa qilinmaydi. Qatorlar chiqsa:

1. **Joylashdan oldin** moliya xodimiga sonini va summasini ayting: birinchi kuni «Bugun»da shuncha qizil qator bo'ladi, bu
   yangi nosozlik emas. Payme qaytargan pul odatda chiqmaydi (uning o'zi xabar beradi); Click hech qachon xabar bermaydi.
2. **Joylangandan keyin** boshqaruv markazida **Buyurtmalar → «Qaytarilgani belgilanmagan pul»** ro'yxatini oching va har birini
   to'lov kabinetidan (ovqatxona qaytaradiganini — ovqatxonadan) tekshiring.
3. Puli avval qaytganlarini tanlab, **Avval qaytarilgan deb belgilash** ni bosing (bir martada 100 tagacha, sabab va 2FA kodi
   bilan). Mijozlarga xabar **bormaydi**; har bir buyurtma uchun jurnalga alohida `admin.orders.store_own_refund.settled_earlier`
   yozuvi tushadi. Belgini qaytarib bo'lmaydi, shuning uchun tekshirilmaganini belgilamang.
4. Puli hali qaytmagani haqiqiy qarz: qaytaring va buyurtma **kartasida** belgilang (bu mijozga xabar yuboradi).

Bazaga qo'lda yozmang: belgilanmagan pul mijoz hisobini o'chirishni ham ushlab turadi, noto'g'ri yozuv esa bu qarzni yo'qotadi.
So'rov matnini `RefundsSettledEarlierTest` shu fayldan o'qib, panel ro'yxati bilan solishtiradi.

## 51. `APP_KEY` almashtirilsa: telefon bog'lanishlari

`APP_KEY` ni rejasiz almashtirmang: u bilan shifrlangan sozlamalar (to'lov, SMS, soliq kalitlari) eski kalitsiz o'qilmaydi.
Almashtirish shart bo'lsa eskisini `APP_PREVIOUS_KEYS` ga qo'ying, shunda ular o'qilaveradi.

Bittasiga `APP_PREVIOUS_KEYS` **yordam bermaydi** (8-bosqich): bir odamning turli do'konlardagi hisoblari orasidagi bog'lanish.
Hamkor ilovasida bir do'konga kirgan telefon o'sha odamning boshqa do'kondagi hisobi signalida ham chaladi, agar raqam
SMS kod bilan isbotlangan bo'lsa. Isbot bazada raqamning o'zi emas, `APP_KEY` bilan hisoblangan belgisi
(`devices.sms_proof`, `users.phone_sms_proof`). Kalit o'zgargan zahoti hamma belgi mos kelmay qoladi:

- **boshqa do'konning** signallari bog'langan telefonda jim bo'ladi va ilovaning «bog'langan do'konlar» ro'yxati bo'shaydi;
- o'z do'konining signali, kirgan sessiyalar va buyurtmalar o'zgarmaydi. Faqat bog'langan telefoni bo'lgan filial
  telefonsiz filial hisoblanadi: eslatma darhol, SMS 30 soniyada ketadi (SMS ko'payadi);
- bog'lanish odam SMS kod bilan **qayta kirganda** o'zi tiklanadi (ikkala hisobga bir martadan). Boshqa yo'l yo'q va kerak emas.

Kalitdan qat'i nazar, `users.phone_sms_proof` hisobning raqami o'zgarganda, olib tashlanganda, qayta yozilganda va odam
do'kondan chiqqanda (`User::retireFromStore`) ham o'chadi: do'kon yozib qo'ygan (`vouched`) raqam bilan yangi ish uchun kod
bilan yana kiriladi. Odam shu hisobda o'zi SMS bilan tasdiqlagan raqamga (`sms`) bu belgi kerak emas.

Kalit almashtirilgan kuni ikki va undan ko'p do'konda ishlaydigan ega va menejerlarga ayting: ilovadan chiqib, SMS kod bilan
qayta kirsin. Kalit sizib chiqqan bo'lsa bu yaxshi: eski kalit bilan yasalgan belgi ham ishlamaydi.

## 52. Pauzadagi filial vaqtida ochilmadi (8-bosqich, H2)

«Pauza» (hamkor ilovasi yoki panel) filialni `temporarily_closed` qiladi va `branch_pauses` ga qator yozadi. Uni `scheduler` har
daqiqada ishlatadigan `branches:end-pauses` ochadi. Bayroqqa bog'liq emas: `partner_app` o'chirilsa ham pauza vaqtida
tugaydi. Pauza kassaga tegmaydi (sotuv, to'lov, smena ishlayveradi).

Tezkor yordam: ega yoki menejer ilovada **Hozir ochish** ni bosadi (panelda ham bor). Keyin sababini toping (`12` — filial `id` si):

```bash
docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT b.name, b.status, b.is_active, b.open_time, b.close_time, p.started_at, p.until, p.ended_at, p.end_reason FROM branches b LEFT JOIN branch_pauses p ON p.branch_id = b.id WHERE b.id = 12 ORDER BY p.id DESC LIMIT 5"'
```

| Ko'rinish | Sabab | Nima qilish |
|---|---|---|
| `ended_at` bo'sh, `until` 2 daqiqadan ko'p oldin | `scheduler` ishlamayapti. Bu **hamma** do'konga tegadi | `docker compose ps scheduler`; `docker compose exec -u www-data scheduler php artisan health:scheduler`; `docker compose up -d scheduler`. Kutmasdan ochish: `docker compose exec -u www-data scheduler php artisan branches:end-pauses` (takror ishlatsa zarari yo'q) |
| `ended_at` bo'sh, `until` hali kelmagan | pauza davom etyapti: vaqtlar bazada UTC, Toshkent +5 soat | kuting yoki **Hozir ochish** |
| `end_reason` = `status_changed`, `status` `active` emas | pauza paytida kimdir filial holatini qo'lda o'zgartirgan (panel yoki Mini App) va u shunday qolgan | panel → Filiallar → **Holati**: **Faol**. Kim qilgani: jurnalda `branch.pause_ended` va `branch.updated` |
| pauza yo'q yoki tugagan, `status` = `temporarily_closed` | filial qo'lda **Vaqtincha yopiq** qilingan: bunda muddat yo'q, o'zi ochilmaydi | yuqoridagidek **Faol** |
| `end_reason` = `expired` yoki `resumed`, `status` = `active`, lekin buyurtma yo'q | filial o'chirilgan (`is_active` = `f`), hozir ish vaqti emas (`open_time`/`close_time`, Toshkent vaqti), yoki do'konning o'zi yopiq/qarz sababli qulflangan | filial ish vaqti, do'kon sozlamasi va balansni tekshiring |

Bazada `status` ni qo'lda `UPDATE` qilmang: ochiq pauza qatori qoladi, jurnal va Mini App keshi esa o'zgarishni bilmaydi.

### 52.1. Deploydan oldin: filial ish vaqtini tekshirish (bir marta, H2-F)

Shu relizdan mijoz buyurtmasi (Mini App, mijoz ilovasi) filialning **o'z ish vaqtida** olinadi. Avval olib ketish va radius bo'yicha
yetkazishda faqat do'kon vaqti tekshirilardi, filialga yozilgan vaqt esa hech narsani to'xtatmasdi: noto'g'ri yozilgan vaqt sezilmay
yotgan bo'lishi mumkin. Vaqti yozilmagan filial avvalgidek do'kon vaqtida ishlaydi. Kassa va zal soatga qaramaydi.

**O'chirilgan filial** ham shunday: paneldagi **Filial yoqilgan** belgisi olib tashlangan (`is_active` = `f`), **Holati** esa **Faol** bo'lsa, olib
ketish va radius bo'yicha yetkazishda filial shu paytgacha buyurtma olib kelgan. Shu relizdan bitta ham olmaydi, mijozga «yopiq» ko'rinadi.

Deploydan oldin ishlating (faqat o'qiydi). Ro'yxat tepasida o'chirilgan, lekin **Faol** filiallar (`0.`), keyin vaqti do'konnikidan boshqa yoki
shubhali filiallar, eng shubhalisi oldin:

```bash
docker compose exec -T postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"' <<'SQL'
BEGIN READ ONLY;
WITH hours AS (
  SELECT s.id AS store_id, s.name AS store, b.id AS branch_id, b.name AS branch, b.status, b.is_active,
         s.open_time AS s_open, s.close_time AS s_close, b.open_time AS b_open, b.close_time AS b_close,
         (EXTRACT(EPOCH FROM (b.close_time - b.open_time))::int / 60 + 1440) % 1440 AS minutes
  FROM branches b JOIN stores s ON s.id = b.store_id
  WHERE b.open_time IS NOT NULL OR b.close_time IS NOT NULL OR (b.status = 'active' AND NOT b.is_active)
), judged AS (
  SELECT *, CASE
    WHEN status = 'active' AND NOT is_active THEN '0. o''chirilgan filial: shu relizdan buyurtma olmaydi'
    WHEN b_open IS NULL OR b_close IS NULL THEN '1. faqat bitta vaqt yozilgan: hisobga olinmaydi, do''kon vaqti ishlaydi'
    WHEN minutes BETWEEN 1 AND 239 THEN '2. juda qisqa kun (4 soatdan kam)'
    WHEN b_close < b_open AND NOT (s_close < s_open) THEN '3. yopilish ochilishdan oldin: tungi filialmi yoki xato?'
    WHEN minutes = 0 AND s_open <> s_close THEN '4. sutka bo''yi: do''kon yopiq paytda ham buyurtma tushadi'
    ELSE '5. do''kon vaqtidan boshqa'
  END AS note
  FROM hours
  WHERE (b_open, b_close) IS DISTINCT FROM (s_open, s_close) OR minutes BETWEEN 1 AND 239 OR (status = 'active' AND NOT is_active)
)
SELECT note, store_id, store, branch_id, branch, status, is_active,
       to_char(s_open, 'HH24:MI') || '-' || to_char(s_close, 'HH24:MI') AS store_hours,
       to_char(b_open, 'HH24:MI') || '-' || to_char(b_close, 'HH24:MI') AS branch_hours
FROM judged ORDER BY note, store_id, branch_id;
ROLLBACK;
SQL
```

Har qatordagi do'konga qo'ng'iroq qiling, o'zingiz `UPDATE` qilmang. `0.` bilan boshlangan qatorda (deploydan **oldin**, birinchi navbatda):

> «{Filial} filialingiz panelda o'chirib qo'yilgan, lekin mijozlar undan hozirgacha buyurtma bera olardi. Yangilanishdan keyin bera olmaydi. Filial
> ishlamayotgan bo'lsa, hech narsa qilmang. Ishlayotgan bo'lsa, hoziroq: panel → **Filiallar** → qalam → **Filial yoqilgan** ni belgilang va saqlang.»

Shu qatorda `branch_hours` ham yozilgan bo'lsa, vaqtni ham so'rang: filial yoqilgach, o'sha vaqt ishlaydi. Qolgan qatorlarda:

> «{Filial} filialingizga {branch_hours} ish vaqti yozilgan, do'koningiz vaqti {store_hours}. Yangilanishdan keyin mijozlar bu filialga
> faqat {branch_hours} oralig'ida buyurtma bera oladi. To'g'ri bo'lsa, hech narsa qilmang. Noto'g'ri bo'lsa: panel → **Filiallar** →
> qalam → **Ish vaqti** ni to'g'rilang; sutka bo'yi ochiq bo'lsa **24 soat** ni belgilang; do'kon vaqti bo'yicha ishlasa ikkala vaqtni bo'sh qoldiring.»

Deploydan keyin «buyurtma tushmay qoldi» desa: panelda **Filial yoqilgan** belgilanganmi, filial **Hozir yopiq** deb turibdimi va ish vaqti to'g'rimi, avval shuni qarang.

## 53. Redis ishlamay qolganda: savdo davom etadi

Umumiy Redis (`redis` xizmati: kesh, limitlar, qulflar, navbat) bir necha daqiqa yo'q bo'lsa, kassalar buyurtma va to'lov oladi, smena ochadi va
yopadi, chek chiqaradi, pul qaytaradi; mijozlar buyurtma beradi. Kodi bitta joyda: `backend/app/Support/RedisAway`.
Kuryerlar joylashuvining `redis-geo` si boshqa server, unga bu bo'lim tegishli emas (49.6).

**Qanday ishlaydi.** Redis'ga ulana olmagan birinchi so'rov belgi qo'yadi (`backend/storage/framework/redis-*.away`, har konteynerda o'ziniki). Belgi
turgan paytda hech kim Redis'ni kutmaydi. Kutish faqat birinchi so'rovda: Redis o'chiq bo'lsa sezilmaydi, host javob bermasa 0,5 s,
ulanib jim tursa 1–2 s (bir vaqtda kelgan bir nechta so'rov birga kutishi mumkin). Redis yozuvni rad etsa ham (`maxmemory` to'lgan, disk
xatosi) shu yo'l ishlaydi. Har 5 soniyada bitta so'rov javobini berib bo'lgach (yoki bo'sh turgan navbat ishchisi, yoki har daqiqadagi
`redis:catch-up`) Redis'ga yozib ko'radi. Yozildi: avval qarzlar to'lanadi, keyin belgi olinadi. Qarzni bir vaqtda bitta jarayon to'laydi (qaysi konteynerda bo'lsa ham); qolganlari
belgisini saqlab, navbatini kutadi. Jarayon yarmida o'lsa, uning qatorlari bazada qoladi va keyingisi qaytadan olib boradi: yo'qolmaydi, ikki marta ham qo'shilmaydi.

### 53.1. Nima ishlaydi, nima kechikadi

| Narsa | Redis yo'q paytda | Redis qaytgach |
|---|---|---|
| Kassa, smena, Z, chek, qaytarish, oshxona, Mini App va mijoz ilovasi buyurtmasi | ishlaydi | — |
| Takror yuborilgan to'lov, qaytarish, oflayn paket | bir marta yoziladi: kalitlar bazada (`idempotency_keys`, `pos_sync_operations.op_id`) | — |
| Kesh (ruxsatlar, sozlamalar, menyu, hisobotlar) | bazadan o'qiladi: sekinroq, lekin to'g'ri. Olib qo'yilgan ruxsat darhol kuchda | shu paytda o'zgargan kalitlar Redis'dan o'chiriladi: belgisi bor konteyner **o'qishdan oldin**, yangi konteyner xizmatni boshlashdan oldin (`entrypoint.sh`). Uzilishni sezmagan konteyner eskisini bir daqiqagacha o'qishi mumkin (53.3) |
| Navbat: Telegram, SMS, push, signal (`alerts`), hisobot, sweep, real vaqt xabarlari | `jobs` jadvaliga yoziladi (`queue` = `parked:default:...`), o'sha ishchilar 3 soniya ichida oladi | qolgani Redis navbatiga o'tadi |
| Uzilishdan **oldin** Redis navbatida turgan vazifalar | kutadi | bajariladi. Redis ma'lumotini yo'qotgan bo'lsa ular ham yo'qoladi: 53.3 |
| PIN, admin paroli, SMS kodi urinishlari va qulflari | bazada sanaladi. Redis'dagi oldingi qulf ko'rinmaydi: urinishlar noldan | faqat sanoqlar Redis'dagisiga qo'shiladi; yozilgan qiymat (qulf, chipta, taklif qilganning raqami) o'zgarmay eskisining o'rnini oladi, tegilmagani joyida |
| Mijoz ilovasiga kirishning yarim qolgan qadami (hisob tanlash, tasdiqlash, raqam almashtirish) | uzilishdan oldin boshlangani topilmaydi: qaytadan boshlanadi | — |
| Qulflar, scheduler'ning `withoutOverlapping` i | `cache_locks` jadvalida | olishda bir soat davomida ikkala joy tekshiriladi (faqat uzilishni sezgan konteynerda); bo'shatishda bazadagi qator har doim o'chiriladi, belgi yo'q va `REDIS_AWAY_GUARD=false` bo'lsa ham |
| Jonli ekranlar (kassa, oshxona, panel) | ilovalar tez-tez so'raydi va to'liq o'qiydi: bazaga yuk oshadi | o'zi qaytadi |
| Web sessiya | ishlatilmaydi (kirish tokenlari bazada) | — |
| Monitoring: SMS va mijoz xatolari hisobi, navbat yoshi | ko'rinmaydi («noma'lum») | shu paytdagi hisob qo'shiladi |
| `cache:clear`, `queue:clear`, `queue:restart` | ishlamaydi | qayta bering |

**`/health` bu paytda 503 qaytaradi** (`redis: fail`): bu ataylab, tashqi kuzatuvchi shundan xabar beradi. `docker compose ps` da `backend` va `frontend`
`unhealthy` ko'rinadi: savdo to'xtagani emas, Redis'ni tiklash kerakligi. Shu sababli hech narsa qayta ishga tushmaydi va trafikdan chiqarilmaydi:
Docker `unhealthy` konteynerga tegmaydi (`restart: unless-stopped` faqat jarayon tugasa ishlaydi), autoheal yoki Swarm yo'q, Caddy va nginx'da
sog'liqni tekshirib uzib qo'yish sozlanmagan. Bularni qo'shsangiz, `/health` ga emas, `/up` ga bog'lang. Ta'siri faqat ikki joyda:

- `docker compose up` sog'lom Redis va `backend` ni kutadi (`service_healthy`): to'xtagan xizmat shu buyruq bilan ko'tarilmaydi;
- `infra/deploy/deploy.sh` relizni yaroqsiz deb orqaga qaytaradi. **Uzilish paytida deploy qilmang**.

Navbat ishchilari uzilish boshida va oxirida bir martadan qayta ishga tushishi mumkin (`queue:restart` belgisi ko'rinmay qoladi): bu xato emas.
Redis ulanib jim tursa, ishchi javobni 5 soniya kutadi, keyin bazadan ishlaydi: signal shuncha kechikadi (birinchi marta 10 soniyagacha).

Bir vazifa ikki marta bajarilishi mumkin (Redis aynan vazifa tugayotganda yoki navbatga qo'yilayotganda to'xtasa): navbatda avvaldan shunday, pul va
qaytarish vazifalari bazadagi holatga qaraydi, lekin xabar ikki marta borishi mumkin.

### 53.2. So'rov limitlari

| Redis yo'q paytda | Limitlar |
|---|---|
| **O'tkaziladi** (faqat yukni tekislaydi). Logda daqiqasiga bir marta: `Redis is still away: requests pass without their limit`, soni bilan | `api`, `terminal`, `devices`, `pos-sync`, `pos-releases`, `payment-webhooks`, `order-preview`, `order-payment-link`, `order-cancel`, `store-ratings`, `pickup-slots`, `delivery-zones`, `delivery-quote`, `geocode`, `checkout-attempts`, `customer-app-config`, `courier`, `order-tracking`, `broadcast-auth`, `analytics-events`, `landing-visits`, `client-errors`, `pos-client-errors`, `statement-view`, `audit-logs`, `admin-api`, `admin-search`; raqam bilan yozilgan, daqiqasiga 60 va undan ko'p (mijoz ekrani) |
| **Bazada sanaladi**: kirish, kod, PIN | `telegram-auth`, `otp-send`, `otp-verify`, `auth-refresh`, `auth-logout`, `admin-auth`, `device-pair`, `pairing-code`, `staff-session`, `pos-approvals`, `staff-admin`, `account-deletion-code`, `customer-phone-change` |
| **Bazada sanaladi**: topib olsa bo'ladigan kod va raqamlar | `promo`, `pos-promo`, `orders`, `pos-banquet-search` |
| **Bazada sanaladi**: odamlarga xabar, ochiq formalar, eksport | `partner-alert-test`, `store-applications`, `complaints`, `admin-store-broadcast`, `admin-complaint-reply`, `report-export`, `report-csv`, `admin-export`; raqam bilan yozilgan, daqiqasiga 60 dan kam |
| **Bazada sanaladi**: koddagi alohida hisoblagichlar | SMS umumiy va kunlik chegaralari, kunlik kod urinishlari, kirishni tasdiqlash, promokod ko'rish, to'lov kalitlarini saqlash, test SMS, analitika kunlik chegarasi |

Yangi limit qo'shilsa `ThrottleWithoutRedis` dagi ikki ro'yxatdan biriga yoziladi (`LimitersWithoutRedisTest` talab qiladi); yozilmagani bazada sanaladi.
Nginx'dagi limitlar Redis'ga bog'liq emas va ishlayveradi.

### 53.3. Nima qilish

1. `docker compose ps redis`, `docker compose logs --tail=50 redis`; `docker compose restart redis` yoki `docker compose up -d redis`. To'lgan bo'lsa: `REDIS_MAXMEMORY` ni oshiring.
2. Qaytganini tekshiring. Logda `Redis is back` (necha soniya yo'q bo'lgani bilan). Kutmasdan:

   ```bash
   docker compose exec -u www-data backend php artisan redis:catch-up     # "Redis ishlayapti; navbatga o'tkazildi: N"
   docker compose exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT queue, count(*), to_timestamp(min(created_at)) FROM jobs WHERE queue LIKE '"'parked:%'"' GROUP BY 1"'   # bo'sh bo'lishi kerak
   ```

   Buyruqni takror ishlatsa zarari yo'q. `scheduler` uni har daqiqada o'zi ishlatadi.
3. Redis **ma'lumotini yo'qotib** qaytgan bo'lsa (`redis-data` o'chgan), undan oldin navbatda turgan xabarlar yo'qolgan. Pul yo'qolmaydi: to'lov va
   qaytarishlar bazada, ularni scheduler'dagi tekshiruvlar davom ettiradi. Yuborilmay qolgan Telegram xabarlari tiklanmaydi.

Har konteyner (`backend`, ishchilar, `scheduler`) belgini o'zi qo'yadi va oladi. Shuning uchun Redis'ni faqat bittasi bir lahza yo'qotsa yoki biri uni qaytgan deb
bilib, boshqasi hali bazada ishlayotgan bo'lsa, keshdagi qiymat (olib qo'yilgan ruxsat ham) boshqalarida bir daqiqagacha eskirgan bo'lishi mumkin: qarz
`scheduler` ning keyingi `redis:catch-up` ida to'lanadi. Shu paytda bir limit yoki qulf ikki joyda alohida yurishi ham mumkin.

### 53.4. Sozlamalar (`backend/.env`)

| O'zgaruvchi | Standart | Ma'nosi |
|---|---|---|
| `REDIS_CONNECT_TIMEOUT` | `0.5` | ulanishni kutish, soniya |
| `REDIS_READ_TIMEOUT` | `1.0` | javobni kutish, soniya (veb so'rovlar) |
| `REDIS_COMMAND_READ_TIMEOUT` | `5.0` | ishchilar va buyruqlar uchun xuddi shu; navbatning `block_for` i bo'lsa, u ustiga qo'shiladi. Har bir buyruqqa alohida: bo'sh turgan ulanish uzilmaydi. `cache:clear` 5 soniyadan uzoq cho'zilsa oshiring |
| `REDIS_AWAY_RETRY_SECONDS` | `5` | qaytganini necha soniyada bir tekshirish |
| `REDIS_AWAY_GUARD` | `true` | `false`: belgi va qisqa kutish o'chadi. Har so'rov Redis'ni o'zi kutadi (javob bermasa 60 soniyagacha), limitlarning hammasi bazada sanaladi. Faqat belgi noto'g'ri qo'yilayotgan bo'lsa |

O'zgartirgach: `docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler`. Sinovlar: `tests/Feature/RedisAway` (Redis kerak emas) va
`tests/Redis/RedisAwayRecoveryRedisTest.php` (haqiqiy Redis bilan, `--testsuite=Redis`).

## 54. Rad etilgan yoki javobsiz chekdan chiqish yo'llari (`FISCAL_REFUSED_WAYS_OUT`)

Xulq: POS_SPEC 4.5, API: API.md «Fiskal cheklar». Standart **o'chiq**: javoblar avvalgidek (chekning qanday yiqilgani
baribir yozib boriladi).

### 54.1. Yoqish

Faqat shu kod bilan deploy **tugab**, hamma ishchi qayta ishga tushgandan keyin: eski koddagi ishchi urinish qanday
tugaganini yozmaydi va rad etilgan, keyin javobsiz qolgan chek «provayderda yo'q» bo'lib ko'rinib qoladi.

```bash
# backend/.env
FISCAL_REFUSED_WAYS_OUT=true
docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler
```

### 54.2. Haqiqiy fiskal provayderni yoqishdan oldin (hammasi shart)

- [ ] `FISCAL_REFUSED_WAYS_OUT` **yoqilgan** (54.1). O'chiq qolsa, soliq rejimi o'zgargan do'konda sotuv va avans
  qaytarish cheklari bugungi rejim va QQS bilan ketadi, sotuv kunidagisi bilan emas.
- [ ] Buxgalter tasdiqladi: (a) soliqqa tushmagan, puli to'liq qaytarilgan sotuvga sotuv va qaytarish cheki
  chiqarilmaydi; (b) kech tuzatilgan chekka sotuv kunidagi soliq rejimi va QQS qo'llanadi.
- [ ] Provayder javob berdi: (1) rad etilgandan keyin o'sha id tuzatilgan mazmun bilan qayta yuboriladimi va «shu id
  sizda bormi» so'rovi bormi (ikkalasi shart); (2) sotuv chekini qancha kechikib ro'yxatdan o'tkazish mumkin (kamida
  24–48 soat); (3) boshqa qurilmada ro'yxatdan o'tgan sotuvga qaytarish cheki chiqariladimi (yo'q deb hisoblaymiz: u
  ham qo'lda belgilanadi); (4) rad etish sababi kod va qator raqami bilan keladimi.
- [ ] Drayver «bu id sizda bormi»ga javob bersa, `FiscalStatusQuery` ni bajaradi; har so'rovida ulanish va umumiy
  timeout bor va bitta urinishning hamma so'rovlari `FISCAL_RETRY_LEASE_SECONDS` (120) ning **yarmidan** kam.
- [ ] Sandbox do'konida uchta holat oxirigacha o'tildi (`fiscal_settings.sandbox`): **rad etilgan** (`reject_mxik`) —
  tuzatib qayta yuborish; **yo'qolgan javob** (`lose_answer: registered` va `not_registered`, `status_down`) — ikki
  chek chiqmasligi; **kechikkan** (`fail_attempts`) — smena cheksiz yopiladi, chek keyin chiqadi, ikki marta sanalmaydi.
  Qo'lda belgilash ham kassada va panelda.

### 54.3. Buyruq va jurnal

- `php artisan pos:ask-missing-receipts` — scheduler har 10 daqiqada o'zi ishlatadi. Cheki umuman yozilmagan to'langan
  schyot va qaytarishlar uchun chek so'raydi, sotuv chekini kutayotgan (`waiting_sale`) qaytarishlarni ham yakunlaydi (har biri 3 soatda bir marta, oxirgi 10 daqiqada o'zgarganiga tegmaydi,
  bir yurishda ko'pi bilan 100). Bayroq o'chiq — hech narsa qilmaydi.
- Monitoring `fiscal_failures`, subject `never_asked` (kritik): bir kundan beri cheksiz. Odatda taomning MXIK kodi yo'q:
  do'kon panelda **Fiskal tayyorlik** da kiritadi, chek o'zi chiqadi.
- Audit: `fiscal.receipt_rebuilt` (ma'lumot tuzatildi), `fiscal.receipt_retried`, `pos.fiscal_manual_mark` (kassa va
  panel), `admin.pos.fiscal_receipt_marked`, `admin.pos.fiscal_receipt_retried`; `pos.shift_closed` da
  `accepted_unreceipted` (kassir cheklarsiz yopdi).


Cheki chiqmagan sotuvning puli qaytarilsa yangi audit nomi yo'q: odatdagi `pos.refund` / `pos.payment_reversed`.
RIZQIM xodimi chekni tuzatib yuborsa, do'kon jurnalidagi `fiscal.receipt_rebuilt` da xodim o'rniga `by_rizqim` turadi.

### 54.4. `critical` log qatorlari

Har birida `store_id` va `receipt` (chek uuid). `docker compose logs backend queue queue-sweep scheduler | grep -i "fiscal receipt"`.

| Qator | Nima bo'lgan | Nima qilish |
|---|---|---|
| `The provider registered a fiscal receipt that was withdrawn or marked by hand meanwhile` | Biz bekor qilgan yoki boshqa kassada chiqqan deb belgilagan sotuvni provayder ham ro'yxatdan o'tkazgan: ikki chek yoki qaytarilgan sotuvning cheki | Do'kon va buxgalterga: provayder kabinetida (`receipt_number`, `fiscal_sign`) ortiqcha chek uchun qaytarish/tuzatish rasmiylashtiriladi |
| `The provider registered a fiscal receipt otherwise than it is stored` | Saqlangan raqam, belgi yoki mazmun (`stored_revision`) javobdagidan (`registered_revision`) boshqa | Provayder kabinetida qaysi biri turganini tekshiring; ikkitasi bo'lsa yuqoridagidek |
| `A fiscal receipt was registered with a content that is not kept` | Ro'yxatdan o'tgan mazmun (`registered_revision`) tarixda yo'q | Bo'lmasligi kerak: log va `fiscal_receipt_revisions` ni dasturchiga bering, chekning haqiqiy mazmunini provayderdan oling |
| `A fiscal receipt was registered under a number that is marked by hand for another sale` | Bizning chek raqami boshqa sotuvga qo'lda yozilgan raqam bilan bir xil (`marked_receipt`) | O'sha belgidagi kassa/raqam xato yozilgan yoki bir qog'oz chek ikki sotuvga hisoblangan: do'kon bilan qog'oz chekni solishtiring |

Ogohlantirish (`warning`) `A fiscal receipt was registered with the content it had before it was put right` — kutilgan
holat: chek eski mazmuni bilan ro'yxatdan o'tgan ekan, qator shunga moslandi.


## 55. Restoran o'zi yetkazadi va kilometr narxi (yetkazish, 1-bosqich)

Ikkalasi ham har do'konga alohida yoqiladi: boshqaruv markazi → Tizim → Tizim sozlamalari → **Funksiyalar**. Yangi versiyada o'chiq;
o'chiq do'konda hech narsa o'zgarmaydi. Avval bitta do'konda bir necha kun sinang.

| Bayroq | Yoqilganda | O'chirilsa |
|---|---|---|
| `self_delivery` («Restoran o'zi yetkazadi») | Kuryer biriktirilmagan tayyor buyurtmada **Yo'lga chiqdi** ishlaydi: kim bossa, o'sha yetkazadi. Tayyor buyurtma 5 daqiqa turib qolsa, menejer va egaga bitta xabar boradi. Sozlamalarda **Kim yetkazadi** chiqadi | Yo'ldagi buyurtma oxirigacha shunday yetkaziladi, naqd puli smena hisobotidan yo'qolmaydi. Yangi buyurtmada yana kuryer kerak |
| `delivery_by_distance` («Km bo'yicha yetkazish narxi») | Panelda **Yetkazish narxi** sahifasida «Km bo'yicha» tanlovi chiqadi; ega raqamlarni yozib saqlagach ishlaydi | Narx yana zonalardan yoki bitta narxdan olinadi. Berilgan buyurtmalarning narxi o'zgarmaydi. Do'konlar ro'yxati 2 daqiqagacha eski holatda turishi mumkin |

Xodim olib kelgan naqd pul kassa hisobiga **kirmaydi**: X va Z hisobotda alohida qatorda turadi («Yetkazishdan naqd»), kassir uni
xodimdan o'zi qabul qiladi. Qoidasi: xodimning shu filialda bugun ochgan o'z smenasi bo'lsa, o'sha smenaga; bo'lmasa, birinchi
yopilgan smenaga. Smena ochilishidan 3 kundan oldinroq yetkazilgan pul hisobotga kirmaydi.

Joylashda qo'shimcha ish yo'q: migratsiyalar qisqa, eski kod bilan ham ishlaydi.

## 56. RIZQIM kuryerlarini o'chirish (`FLEET_ENABLED`)

O'chirsa bo'ladi, yo'lda buyurtma bo'lsa ham: ovqat restorandan chiqqan bo'lsa oxirigacha yetkaziladi.

1. `backend/.env` da `FLEET_ENABLED=false`, keyin `docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler`
   (hammasi: biri eski qiymatda qolsa taklif davom etadi).
2. Bir daqiqada `fleet:tick` o'zi: taklif qilingan va qabul qilingan, lekin **olinmagan** buyurtmalarni restoranga qaytaradi (restoran xabar oladi va
   o'zi yetkazadi), bo'sh kuryerlarning smenasini yopadi. Ilovasi ular uchun yopiladi.
3. Ovqati **qo'lida** bo'lgan kuryer shu yetkazishni topshiradi yoki restoranga qaytaradi; yangi buyurtma ololmaydi. Tugagach uning ham smenasi yopiladi.
4. Tekshirish (ikkalasi 0 bo'lsa tugagan, `fleet:tick` ham o'zi to'xtaydi):

```sql
SELECT count(*) FROM fleet_assignments WHERE state IN ('offered', 'accepted', 'carrying', 'returning');
SELECT count(*) FROM fleet_shifts WHERE ended_at IS NULL;
```

`carrying` uzoq tursa (kuryer telefoni o'chgan, ilovadan chiqib ketgan: o'chiq paytda qayta kirib bo'lmaydi): restoran buyurtmani o'z sahifasida
«Topshirildi» yoki «Bekor qilish» bilan tugatadi. Kod yoki migratsiyani orqaga qaytarishdan oldin ikkala son 0 bo'lsin.

Bitta kuryerni bloklash ham shunday: olinmagan buyurtma darhol restoranga qaytadi, qo'lidagi ovqat oxirigacha boradi. Qabul qilgan
buyurtmasi bo'lgan bo'lsa telefoni yana 60 daqiqa faqat internetsiz bosilgan "Oldim" ni yubora oladi (FLEET_API.md). Telefoni yo'qolgan yoki
begona qo'lda bo'lsa bloklash yetmaydi: hamma seanslarini ham tugating, shunda mijoz manzili ham darhol yopiladi.

Boshqaruv markazida: Yetkazish → Kuryerlar → kuryer → **Bloklash**. U hamma telefonlardan ham chiqaradi, lekin qo'lida ovqat bo'lsa, faqat
topshirib yoki qaytarib bo'lgach. O'chiq paytda bo'limdan faqat **To'lovlar** qoladi: kuryerlarga qarz to'lanib bo'lguncha
(BILLING.md, "Kuryerga to'lov"). Kod orqaga qaytarilsa ham `fleet_payout*` jadvallari o'chirilmasin: kimga nima to'langani shu yerda.

### Qidiruv ishlayaptimi

Muddatlar `backend/config/fleet.php` → `search` da (taklif 40 s, hammasi 180 s, yetib kelish 15 daqiqa, kechikish 5 daqiqa, "Tayyor" bosilmasa ko'pi bilan 60 daqiqa); ekranda sozlanmaydi, o'zgartirsa
server va navbatlar qayta ishga tushiriladi. Aniq soniyada `queue` navbati qaraydi, u to'xtab qolsa `fleet:tick` har daqiqa tugatadi: buyurtma qolib
ketmaydi, faqat bir daqiqagacha kech o'tadi. `fleet:tick` ko'rib chiqqan qidiruv va kechikkan kuryer sonini chiqaradi; doim noldan katta bo'lsa navbat ishlamayapti.

```sql
-- Hozir qidirilayotganlar (3 daqiqadan eskisi bo'lmasligi kerak)
SELECT order_id, state, offers_count, search_ends_at FROM deliveries WHERE current_provider = 'rizqim' AND state IN ('released', 'offered');
-- Oxirgi hafta nega restoranga o'tgan: nobody ko'p bo'lsa hududda kuryer kam
SELECT provider_reason, count(*) FROM deliveries WHERE current_provider = 'store' AND created_at > now() - interval '7 days' GROUP BY 1;
```

Kuryer taklif olmasa: u tasdiqlangan, smenada va `fleet_couriers.zone_id` si restoran hududiga teng bo'lishi kerak (bo'sh hududga taklif bormaydi).

## 57. Menyuni rasmdan kiritish (`AI_*`, `MENU_PHOTO_*`)

Sukut bo'yicha o'chiq. To'liq qo'llanma (yoqish, chegaralar, sarf, nosozliklar): [MENU_PHOTO.md](MENU_PHOTO.md). Qisqasi:

- **Yoqish:** ildizdagi `.env` da `AI_API_KEY`, `AI_MODEL` (hamma AI imkoniyatlar uchun bir marta) va `MENU_PHOTO_ENABLED=1`; `docker compose up -d --force-recreate backend queue
  queue-reports queue-sweep queue-photos scheduler`; `menu-photo:check` bilan bitta rasmni sinash; keyin restoranga **Funksiyalar** da `menu_photo`.
- **O'chirish:** `MENU_PHOTO_ENABLED=0` va o'sha buyruq. Menyudagi taomlarga tegmaydi.
- **Navbat:** `photos`, ishchisi `queue-photos`. U to'xtasa rasmlar o'qilmaydi, savdo va hisobotlarga ta'siri yo'q. Monitoring'da
  «Rasmlar o'qilmayapti yoki kechikmoqda» (`photos_queue_age`, 45-bo'lim). Ishchilar soni: `QUEUE_PHOTOS_WORKERS` (standart 2).
- **Zaxira:** rasmlar zaxira nusxaga kerak emas (30 kunda o'chadi), ro'yxatlar bazada.

## 58. Omborga kirimni qog'oz rasmidan kiritish (`STOCK_PHOTO_*`)

Sukut bo'yicha o'chiq. Qo'llanma: [STOCK_PHOTO.md](STOCK_PHOTO.md); AI kaliti, navbat va rasmlar 57-bo'limdagi bilan umumiy. Qisqasi:

- **Yoqish:** ildizdagi `.env` da `STOCK_PHOTO_ENABLED=1`, xizmatlarni o'sha buyruq bilan qayta yaratish, `stock-photo:check` bilan bitta qog'ozni
  sinash, keyin restoranga **Funksiyalar** da `stock_photo`.
- **O'chirish:** `STOCK_PHOTO_ENABLED=0`. Yozilgan kirimlarga tegmaydi; qo'lda kirim doim ishlaydi.
- **Navbat:** menyu rasmlari bilan bitta `photos`, ogohlantirishi ham bitta (`photos_queue_age`). Kirimlar ko'p kutib qolsa: `QUEUE_PHOTOS_WORKERS` ni oshiring.
- **Noto'g'ri kiritilgan kirim** oddiy kirimdek bekor qilinadi (Ombor → Kirimlar). Yangi qo'shilgan masalliq qoladi: kerak bo'lmasa arxivlanadi.

## 59. RIZQIM agentlari (`AGENTS_ENABLED`)

Sukut bo'yicha o'chiq. Nima ekani: [AGENTS.md](AGENTS.md). Kundalik ish (taklif, tekshirish, bloklash):
[qo'llanma](guides/boshqaruv-markazi.md#agentlar).

### 59.1. BotFather (RIZQIM egasi bir marta qiladi)

Agentlarning alohida boti kerak (mijozlar boti emas). Ilova manzili server sozlamasidagi `TELEGRAM_WEBAPP_URL` manzilidan olinadi:
`https://<ilova manzili>/agents/` (masalan `https://app.rizqim.uz/agents/`; oxiridagi `/` shart).

1. Telegram'da **@BotFather** ni oching va `/mybots` yozing.
2. Agentlar botini tanlang (yo'q bo'lsa avval `/newbot` bilan yarating).
3. **Bot Settings → Configure Mini App → Enable Mini App** (Main Mini App) ni bosing va `https://<ilova manzili>/agents/` manzilini yuboring.
   Busiz taklif havolasi ilovani ochmaydi.
4. Orqaga qayting: **Bot Settings → Menu Button → Configure menu button**. Manzil sifatida o'sha manzilni, nom sifatida `Ilova` yozing.
   (Server ham har ishga tushganda shu tugmani o'zi qo'yadi.)
5. Botning tokenini **API Token** bo'limidan olib, o'zingiz to'g'ridan-to'g'ri serverdagi `backend/.env` fayliga yozing
   ([DEPLOY.md](DEPLOY.md), 2-bo'lim).

### 59.2. Yoqish

1. BotFather qadamlari (59.1) bajarilgan.
2. `backend/.env` da: `AGENT_TELEGRAM_BOT_TOKEN`, `AGENT_TELEGRAM_BOT_USERNAME` (`@` siz), `AGENT_TELEGRAM_WEBHOOK_SECRET`.
3. Ildizdagi `.env` da `AGENTS_ENABLED=1` (compose shu qiymatni oladi, `backend/.env` dagisini bekor qiladi).
4. `docker compose up -d --build`. Yuqoridagilarning biri yetishmasa `app:check-production` konteynerni ishga tushirmaydi.
   Rollar ajratilgan bo'lsa (`DB_OWNER_USERNAME`) yangi jadvallardan keyin `docker compose run --rm db-roles`.
5. Backend ishga tushganda botning webhook'i o'zi o'rnatiladi; tekshirish 59.6.
6. Boshqaruv markazi → **Tizim sozlamalari → Agentlar**: kerakli qiymatlarni yozing (bo'sh bo'lsa ilova sonsiz matn ko'rsatadi).
7. Kim yangi joylarni tekshirishini belgilang. U xodimda `admin.agents.manage`, `admin.stores.manage` va restoran egasiga qo'ng'iroq
   qilish uchun to'liq telefonni ko'rish ruxsati bo'lsin («Sotuv» rolida telefon yashirin; standartda faqat Superadmin ko'radi).
8. Avval bitta agent (o'zingiz) va bitta sinov restorani bilan boshidan oxirigacha o'ting.
9. Haq qiymatlari va shartnomalar birinchi marta kiritilgach, birinchi to'liq hisobni qo'lda, ko'proq xotira bilan ishga tushiring
   (oldingi hamma buyurtmalar yoziladi, bir necha daqiqa olishi mumkin). Birinchi ro'yxatni shundan keyin tuzing:
   `docker compose exec backend php -d memory_limit=768M artisan agents:pay --all`

Agentlar yoqilishidan oldin `2027_01_27_100100_store_application_moments_in_utc` migratsiyasi yangi kod bilan birga chiqqan bo'lsin: u arizalarning
bosqich, yaratish, faollashtirish va rad etish vaqtlarini 5 soat orqaga suradi (ilgari UTC o'rniga Toshkent soati yozilgan). Chiqargandan
keyin tekshiring, natija 0 bo'lishi kerak: `SELECT count(*) FROM store_applications WHERE stage_changed_at > now() AT TIME ZONE 'UTC';`

### 59.3. O'chirish

1. Ildizdagi `.env` da `AGENTS_ENABLED=0`, keyin `docker compose up -d --force-recreate backend queue queue-reports queue-sweep queue-photos scheduler`.
2. Ilova, webhook va boshqaruv markazidagi bo'lim 404 bo'ladi, xabar ketmaydi, bandlar bo'shatilmaydi. Ma'lumotlar saqlanadi,
   faqat muddati o'tgan shaxsiy ma'lumotlar (telefon, ism, rasm) odatdagidek tozalanadi.
3. Tasdiqlangan, lekin ochilmagan restoranlar yashirin qoladi. Ochish kerak bo'lsa arizasini **Restoranlar → Ulash jarayoni** da
   odatdagidek oxirigacha olib boring (odatdagi ro'yxat qaytadi: bank hisob raqami va boshqalar). Ochilganlari ishlayveradi.
4. O'chirish paytida kutib turgan sinov buyurtmani (`SINOV BUYURTMA` izohli) server vaqti tugagach o'zi bekor qiladi: `agents:sweep`
   o'chiq paytda ham shu ishni qiladi. `scheduler` ishlab turgani yetarli.

**Bitta agent taklif qilingandan keyin kodni agentlar qo'shilgan versiyadan eskisiga qaytarmang** (`deploy.sh rollback` va eski tegga
`git checkout` ham). Eski kod `agent` rolini tanimaydi: shunday hisob uchragan har bir sahifa yoki vazifa xato bilan to'xtaydi. Agentni
bloklash yoki `AGENTS_ENABLED=0` buni o'zgartirmaydi, hisob bazada qoladi. Agentlarda nosozlik bo'lsa kodni qaytarmang: shu bo'limdagi
1-qadam bilan o'chirib qo'ying (bazaga tegish shart emas, qolgan hamma narsa oldingidek ishlaydi) va tuzatilgan versiyani chiqaring.
Agentlar bilan bog'liq bo'lmagan nosozlikda ham agentlarni taniydigan oxirgi yaxshi versiyaga qayting. Hali hech kim taklif qilinmagan
bo'lsa, kodni odatdagidek qaytarish mumkin ([DEPLOY.md](DEPLOY.md), 7-bo'lim).

Agentlar haqi yozilgan bo'lsa va ular butunlay to'xtatilayotgan bo'lsa, avval 59.9 ni bajaring.

### 59.4. Agentning telefoni yo'qolsa

1. **Agentlar → agent → Bloklash** (sabab). Hamma kirishlari darhol yopiladi.
2. Agent Telegram hisobini tiklagach (yangi telefonda), **Blokdan chiqarish**: shu raqamga yangi havola SMS bilan boradi. Havola
   yangi Telegram hisobini bog'laydi.
3. Telefon raqami ham o'zgargan bo'lsa: eski agent bloklangan qoladi, yangi raqam bilan **Agent taklif qilish**, keyin eskisining
   **Joylarini ko'chirish**. Agentning raqamini o'zgartirib bo'lmaydi. Telegram hisobi eski bo'lsa ham yangi havola ishlaydi: hisob
   eski agentdan yangisiga o'tadi. Ofisga keladigan xabar va taklif qilgan xodimning bugungi vazifasi bu hisob bloklangan
   agentniki bo'lganini aytadi. Kutilmagan bo'lsa (havola birovga o'tgan), yangi agentni bloklang. Ilgari joyi bo'lgan agentning
   havolasi bloklangan hisobda ishlamaydi.
4. Telefonda qolgan, serverga yuborilmagan yozuvlar yo'qoladi.

### 59.5. Bloklangan agent va qotib qolgan joy

- Bloklangan agentning ochilmagan joylari **Yangi joylar → Agentsiz qolgan** da turadi: **Boshqa agentga berish**. Agent kartasidagi
  **Joylarini ko'chirish** esa ochilgan joylarini ham o'tkazadi: ularning buyurtmalaridan foiz shu paytdan yangi agentga yoziladi.
- **«Tekshirilmoqda»** da turgan joy: **Tasdiqlash** yoki **Agentga qaytarish**. Butunlay rad etish: **Arizasini ochish → Rad etish**.
- **«Ochishga tayyor», lekin ochilmayapti:** agent ilovasidagi to'rt belgidan qaysi biri yo'qligini so'rang (o'qitish, signal, QR stend
  surati, sinov buyurtma). Sinov buyurtma faqat restoran ish vaqtida yuboriladi va restoran xodimi qabul qilishi kerak; ishlamayotgan
  taom yoki to'xtatilgan menyu ham sabab bo'lishi mumkin. Arizani qo'lda **Faol** ga o'tkazish ham mumkin, lekin avval to'rt narsani
  o'zingiz tekshiring.
- **Sinov buyurtma osilib qolsa:** `agents:sweep` (har daqiqa) va `queue` uni o'zi bekor qiladi. Qolsa: `docker compose logs scheduler queue`,
  qo'lda `docker compose exec backend php artisan agents:sweep`.
- **«Bu raqamda restoran bor»:** restoran egasining boshqa restorani bor. Bu yo'l bilan ulanmaydi: ofis qo'lda ulaydi.
- **Muddati tugagan band:** sweep joyni o'zi bo'shatadi, restoran egasi boshqa agentga rozilik bera oladi.

### 59.6. Bot webhook'ini tekshirish

```bash
docker compose exec backend php artisan telegram:set-webhook --bot=agents
```

Javob: `Agentlar boti tayyor. Webhook: …/api/v1/telegram/agents/webhook, ilova: …/agents/`. Xato bo'lsa matni sababini aytadi
(token, maxfiy kalit, HTTPS manzil). Keyin botga `/start` yuboring: agentga «Ilovani ochish» tugmasi, boshqalarga «faqat RIZQIM
agentlari uchun» javobi keladi. Javob bo'lmasa: `docker compose logs backend | grep "Agents' bot"` (yozuv bo'lmasa Telegram'dan so'rov kelmayapti).

### 59.7. Haq hisobi (`agents:pay`)

`scheduler` uni o'zi ishga tushiradi: har 10 daqiqada (yaqinda pul harakati bo'lgan buyurtmalar) va kechasi `--all` (hamma buyurtma va
tugagan oylarning kafolat farqi). «Ro'yxat tuzish» ham avval to'liq hisoblaydi. Hisob do'kon ledger'idan o'qiydi va faqat yetmaganini
yozadi, shuning uchun uni istalgan paytda qo'lda ishga tushirsa bo'ladi:

```bash
docker compose exec backend php artisan agents:pay --all
```

Birinchi to'liq hisob 59.2 dagi 9-qadam bilan qilinadi. «Ro'yxat tuzish» 280 soniyagacha kutadi; shu paytda yana bosilsa «Ro'yxat tuzilyapti,
bir daqiqadan keyin qarang» deb javob beradi. Server o'rtada to'xtab qolgan bo'lsa bu javob ko'pi bilan 280 soniyadan keyin yo'qoladi.

`AGENTS_ENABLED=0` bo'lsa hech narsa qilmaydi. Yoqilgach keyingi `--all` oraliqni to'ldiradi. Xato bersa boshqa joylar hisoblanadi, lekin
ro'yxat tuzilmaydi: `docker compose logs scheduler backend` ni tekshiring.

### 59.8. Agent «haqim yozilmadi» desa

Avval `agents:pay --all` ni ishga tushiring (kech kiritilgan shartnoma va eski buyurtmalar 10 daqiqalik hisobga kirmaydi), keyin
**Agentlar → agent → Haqi** dan oyni oching va tekshiring:

1. **Shartnoma** o'sha kunni qamrab oladimi. Ochilgan joy haqi uchun joy ochilgan kun ham, oxirgi kerakli mijozning kuni ham.
2. **Qiymatlar** kiritilganmi (Tizim sozlamalari → Agentlar). Bir turning bitta qiymati bo'sh bo'lsa, o'sha tur yozilmaydi. Bunday haq
   hali hech kimga yozilmagan bo'lsa, qiymat boshidan beri hisoblanadi, yozilgan bo'lsa, keyingi oydan.
3. **Buyurtma** yetkazilganmi va komissiyasi bormi: komissiyasiz kanal, to'liq qaytarilgan va joy ochilishidan
   oldin yetkazilgan buyurtmadan foiz yo'q.
4. **Yetkazilgan paytda joy kimda edi**: ko'chirilgan joyning oldingi buyurtmalari eski agentniki.
5. **Ochilgan joy haqi:** joyni kim ochgan (ofis restoran egasining roziligisiz ochgan joy uchun haq yo'q), nechta mijoz sanalgan, muddat
   tugaganmi. Takror mijoz va manzil hamda o'ziniki bo'lganlar sanalmaydi ([AGENTS.md](AGENTS.md)).
6. **Kafolat farqi:** oy tugaganmi, kafolat oylari o'tmaganmi, kerakli joy ochilganmi, agent shu oy tugamasidan bloklanmaganmi.
7. Yozuv bor, lekin ro'yxatda yo'q: davr tugamagan yoki agentning jami summasi noldan katta emas; keyingi ro'yxatga o'tadi.
   Kim qarzdorligi **To'lov** yorlig'ida yoziladi. Eski shartnoma bo'yicha qarz o'zi ushlanmaydi: kerak bo'lsa **Tuzatish** yozing.

Haqiqatan xato bo'lsa, bazaga tegmang: **Tuzatish** yozing.

### 59.9. Agentlarni butunlay to'xtatish

Tartib muhim: `AGENTS_ENABLED=0` bo'lsa haq hisoblanmaydi va ro'yxat sahifasi yopiladi.

1. Kafolat farqi tegishi mumkin bo'lsa, oy tugashini kuting: oy tugamasdan bloklangan agentga shu oy uchun u yozilmaydi.
2. Har bir agentni **bloklang** (shartnomasi shu kuni tugaydi, undan keyingi buyurtmalardan haq yozilmaydi).
3. Davr tugagach **oxirgi ro'yxatni** tuzing, tasdiqlang, pulni o'tkazing va hamma qatorni «To'landi» deb belgilang.
4. Kerakli Excel fayllarni yuklab oling.
5. Keyin o'chiring (59.3).
