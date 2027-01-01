<?php

namespace App\Services\Admin\Monitoring;

use App\Services\Admin\Monitoring\Checks\AlertCheck;
use App\Services\Admin\Monitoring\Checks\AlertsExpiredCheck;
use App\Services\Admin\Monitoring\Checks\BackupStaleCheck;
use App\Services\Admin\Monitoring\Checks\ClientErrorsCheck;
use App\Services\Admin\Monitoring\Checks\FailedJobsSpikeCheck;
use App\Services\Admin\Monitoring\Checks\FiscalFailuresCheck;
use App\Services\Admin\Monitoring\Checks\OfdCertificateCheck;
use App\Services\Admin\Monitoring\Checks\PosDeviceOfflineCheck;
use App\Services\Admin\Monitoring\Checks\PosSyncSignatureCheck;
use App\Services\Admin\Monitoring\Checks\QueueAgeCheck;
use App\Services\Admin\Monitoring\Checks\QueueBacklogCheck;
use App\Services\Admin\Monitoring\Checks\SchedulerStaleCheck;
use App\Services\Admin\Monitoring\Checks\SettlementFailuresCheck;
use App\Services\Admin\Monitoring\Checks\SmsFailuresCheck;
use App\Services\Admin\Monitoring\Checks\StatementUnbalancedCheck;
use App\Services\Admin\Monitoring\Checks\DbConnectionsCheck;
use App\Services\Admin\Monitoring\Checks\DbLongTransactionCheck;
use App\Services\Admin\Monitoring\Checks\DbLockWaitsCheck;
use App\Services\Admin\Monitoring\Checks\WalArchiveCheck;
use App\Services\Admin\Monitoring\Checks\PhotosQueueCheck;
use App\Services\Admin\Monitoring\Checks\PitrBackupStaleCheck;
use App\Services\Admin\Monitoring\Checks\RestoreDrillStaleCheck;
use App\Services\Admin\Monitoring\Checks\DiskUsageCheck;
use App\Services\Admin\Monitoring\Checks\RedisMemoryCheck;
use App\Services\Admin\Monitoring\Checks\QueueWorkerStaleCheck;
use App\Services\Admin\Monitoring\Checks\RealtimeDownCheck;
use App\Services\Admin\Monitoring\Checks\TableBloatCheck;
use App\Services\Admin\Monitoring\Checks\PartitionsCheck;
use App\Services\Admin\Monitoring\Checks\OwnerReportsCheck;
use App\Services\Admin\Monitoring\Checks\TlsExpiryCheck;

/**
 * P4-15: the built-in alert rule kinds (Monitoring → Qoidalar). Each kind has a check (what the evaluator measures),
 * a severity, the meaning and bounds of its thresholds and its defaults. The rule row (App\Models\AlertRule) holds
 * the values a superadmin or operator changed; a missing row is created from the defaults.
 *
 * M3 (docs/scale/M3_DESIGN.md section 7) adds the server-level kinds, from db_connections on. A finding may carry its
 * own severity (a disk at 80 % warns, at 90 % it is critical); severity() is the kind's highest.
 */
enum AlertKind: string
{
    case FAILED_JOBS_SPIKE = 'failed_jobs_spike';
    case QUEUE_BACKLOG = 'queue_backlog';
    case POS_DEVICE_OFFLINE = 'pos_device_offline';
    case FISCAL_FAILURES = 'fiscal_failures';
    case SETTLEMENT_FAILURES = 'settlement_failures';
    case BACKUP_STALE = 'backup_stale';
    case SCHEDULER_STALE = 'scheduler_stale';
    case DB_CONNECTIONS = 'db_connections';
    case DB_LONG_TRANSACTION = 'db_long_transaction';
    case DB_LOCK_WAITS = 'db_lock_waits';
    case WAL_ARCHIVE = 'wal_archive';
    case PITR_BACKUP_STALE = 'pitr_backup_stale';
    case RESTORE_DRILL_STALE = 'restore_drill_stale';
    case DISK_USAGE = 'disk_usage';
    case REDIS_MEMORY = 'redis_memory';
    case QUEUE_WORKER_STALE = 'queue_worker_stale';
    case REALTIME_DOWN = 'realtime_down';
    case TABLE_BLOAT = 'table_bloat';
    case PARTITIONS = 'partitions';
    case TLS_EXPIRY = 'tls_expiry';
    // Wave M5 S3-d: the signed offline queue of the tills (docs/scale/M5_DESIGN.md section 4)
    case POS_SYNC_SIGNATURE = 'pos_sync_signature';
    // Review 17: SMS (sign-in codes) that did not go out
    case SMS_FAILURES = 'sms_failures';
    // Wave H B2: the owners' nightly Telegram report (failed/unknown runs, a send time that was missed)
    case OWNER_REPORTS = 'owner_reports';
    // Wave P step 6: the apps' own error reports (Monitoring → Ilova xatolari)
    case CLIENT_ERRORS = 'client_errors';
    // T2: a store's money statement (Davr akti) refused itself: its ledger does not prove itself
    case STATEMENT_UNBALANCED = 'statement_unbalanced';
    // Wave F: RIZQIM's own marketplace receipts (OFD): the VFM certificate and key, refused signatures, komitents
    // that dropped out, daily reports that did not go through. Quiet while OFD_MARKETPLACE_ENABLED is off
    case OFD_MARKETPLACE = 'ofd_marketplace';
    // Wave S: how long the oldest job of the cost and stock sweep's queue, and of the reports queue, has waited
    // (each has a worker of its own: `queue-sweep`, `queue-reports`). Warning, then critical
    case SWEEP_QUEUE_AGE = 'sweep_queue_age';
    case REPORTS_QUEUE_AGE = 'reports_queue_age';
    // Phase 8, H1-I: the alarm of a new order (the partner app): nobody answered, and its own queue is behind
    case ALERTS_EXPIRED_SPIKE = 'alerts_expired_spike';
    case ALERTS_QUEUE_AGE = 'alerts_queue_age';
    // The photos to be read (worker `queue-photos`): none has begun for long, or one waits too long in a line that moves
    case PHOTOS_QUEUE_AGE = 'photos_queue_age';

    public function label(): string
    {
        return match ($this) {
            self::FAILED_JOBS_SPIKE => 'Yiqilgan vazifalar ko\'payishi',
            self::QUEUE_BACKLOG => 'Navbat to\'planishi',
            self::POS_DEVICE_OFFLINE => 'Ish vaqtida aloqasi yo\'q kassa',
            self::FISCAL_FAILURES => 'Fiskal cheklar yiqilishi',
            self::SETTLEMENT_FAILURES => 'Hisob-kitob xatolari',
            self::BACKUP_STALE => 'Zaxira nusxa eskirgan',
            self::SCHEDULER_STALE => 'Scheduler to\'xtagan',
            self::DB_CONNECTIONS => 'Bazaga ulanishlar ko\'p',
            self::DB_LONG_TRANSACTION => 'Uzoq davom etayotgan tranzaksiya',
            self::DB_LOCK_WAITS => 'Bazada qulf kutayotgan so\'rovlar',
            self::WAL_ARCHIVE => 'Uzluksiz zaxira (WAL) yuborilmayapti',
            self::PITR_BACKUP_STALE => 'Uzluksiz zaxira (PITR) eskirgan',
            self::RESTORE_DRILL_STALE => 'Tiklash mashqi',
            self::DISK_USAGE => 'Disk to\'lib bormoqda',
            self::REDIS_MEMORY => 'Redis xotirasi to\'lib bormoqda',
            self::QUEUE_WORKER_STALE => 'Navbat ishchisi to\'xtagan',
            self::REALTIME_DOWN => 'Real vaqt (Reverb) ishlamayapti',
            self::TABLE_BLOAT => 'Jadvallarda o\'lik qatorlar ko\'p',
            self::PARTITIONS => 'Jurnallarning oylik bo\'limlari',
            self::TLS_EXPIRY => 'HTTPS sertifikati muddati tugayapti',
            self::POS_SYNC_SIGNATURE => 'Kassa yozuvlari imzosi',
            self::SMS_FAILURES => 'SMS yuborilmayapti',
            self::OWNER_REPORTS => 'Kunlik hisobot yuborilmayapti',
            self::CLIENT_ERRORS => 'Ilova xatolari ko\'paydi',
            self::STATEMENT_UNBALANCED => 'Davr akti chiqmadi (ledger mos emas)',
            self::OFD_MARKETPLACE => 'OFD marketpleys: sertifikat va tayyorgarlik',
            self::SWEEP_QUEUE_AGE => 'Sweep navbati kechikmoqda (tannarx va ombor)',
            self::REPORTS_QUEUE_AGE => 'Hisobotlar navbati kechikmoqda',
            self::ALERTS_EXPIRED_SPIKE => 'Buyurtma signallariga javob berilmayapti',
            self::ALERTS_QUEUE_AGE => 'Signal navbati kechikmoqda (yangi buyurtma)',
            self::PHOTOS_QUEUE_AGE => 'Rasmlar o\'qilmayapti yoki kechikmoqda',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::FAILED_JOBS_SPIKE => 'Oxirgi daqiqalarda yiqilgan fon vazifalari soni chegaradan oshdi.',
            self::QUEUE_BACKLOG => 'Navbatda vazifalar to\'planib qoldi yoki eng eskisi juda uzoq kutmoqda (sweep, hisobotlar va rasmlar navbati bu qoidaga kirmaydi: ular alohida qoidalarda, kutish vaqti bo\'yicha).',
            self::POS_DEVICE_OFFLINE => 'Restoran ish vaqtida kassa yoki oshxona ekrani aloqada emas.',
            self::FISCAL_FAILURES => 'Fiskal chek soliq tizimida ro\'yxatdan o\'tmadi (yiqilgan cheklar).',
            self::SETTLEMENT_FAILURES => 'Yetkazilgan buyurtma puli hisobga yozilmadi.',
            self::BACKUP_STALE => 'Ma\'lumotlar bazasining oxirgi zaxira nusxasi belgilangan muddatdan eski.',
            self::SCHEDULER_STALE => 'Scheduler yurak urishi yo\'q yoki eskirgan: rejalashtirilgan ishlar ishlamayapti.',
            self::DB_CONNECTIONS => 'Postgres\'ga ochiq ulanishlar ruxsat etilgan eng ko\'p sonning belgilangan ulushidan oshdi: yangi so\'rovlar ulana olmay qolishi mumkin.',
            self::DB_LONG_TRANSACTION => 'Bazada bitta tranzaksiya juda uzoq ochiq turibdi: u jadvallarni tozalashni to\'xtatadi va boshqalarni qulflab qo\'yishi mumkin.',
            self::DB_LOCK_WAITS => 'Bir nechta so\'rov boshqa so\'rov qo\'ygan qulfni uzoq kutmoqda: kassalar va ilova sekinlashadi.',
            self::WAL_ARCHIVE => 'Bazaning o\'zgarishlar jurnali (WAL) zaxira omboriga yuborilmayapti: biror vaqtga qaytarib tiklash (PITR) zanjiri uzilmoqda.',
            self::PITR_BACKUP_STALE => 'Uzluksiz zaxiraning oxirgi nusxasi eski yoki zaxira xizmati holatini yozmay qo\'ydi.',
            self::RESTORE_DRILL_STALE => 'Zaxiradan tiklash mashqi uzoq vaqt o\'tkazilmagan yoki oxirgisi muvaffaqiyatsiz tugagan.',
            self::DISK_USAGE => 'Baza turgan disk to\'lib bormoqda yoki zaxira xizmati disk holatini yozmay qo\'ydi.',
            self::REDIS_MEMORY => 'Redis xotirasi chegaraga yaqin: to\'lsa navbatga vazifa qo\'shish va real vaqt hisoblagichlari ishlamay qoladi.',
            self::QUEUE_WORKER_STALE => 'Navbat ishchisi har daqiqalik tekshiruv vazifasini bajarmadi: Telegram xabarlari va fon vazifalari ketmayapti.',
            self::REALTIME_DOWN => 'Real vaqt yangilanishlari ishonchsiz: ilovalar tezroq so\'rov bilan ishlaydi, buyurtmalar yo\'qolmaydi.',
            self::TABLE_BLOAT => 'Asosiy jadvallarda o\'chirilgan, lekin tozalanmagan qatorlar ko\'p yoki uzoq vaqt tozalanmagan: so\'rovlar sekinlashadi.',
            self::PARTITIONS => 'Jurnallar (audit, fiskal, bildirishnoma) uchun oldindagi oylar tayyor emas, zaxira bo\'limda qatorlar bor yoki arxivlashda xato.',
            self::TLS_EXPIRY => 'Saytning HTTPS sertifikati muddati tugashiga oz qoldi: tugasa mijozlar ilovani ocholmaydi.',
            self::POS_SYNC_SIGNATURE => 'Kassadan kelgan internetsiz yozuvning imzosi noto\'g\'ri yoki ba\'zi yozuvlar yo\'qolgan: kassadagi fayl qo\'lda o\'zgartirilgan bo\'lishi mumkin.',
            self::SMS_FAILURES => 'SMS (kirish kodlari) yuborilmadi: SMS xizmati sozlanmagan, kalit rad etilgan, SMS o\'chiq (log), gateway javob bermayapti yoki kodlar uchun qo\'yilgan chegara tugagan.',
            self::OWNER_REPORTS => 'Biznes egalarining kechki Telegram hisobotlari ketmayapti: yuborilmagan (failed/unknown) hisobotlar ko\'paydi yoki vaqti kelgan hisobot kechikmoqda.',
            self::CLIENT_ERRORS => 'Bitta ilovadan (hamkor paneli, boshqaruv markazi, Mini App yoki kassa ilovalari) qisqa vaqt ichida ko\'p xato xabari keldi yoki bir nechta yangi xato paydo bo\'ldi.',
            self::STATEMENT_UNBALANCED => 'Restoranning davr akti (pul hisoboti) o\'zini isbotlamadi va ko\'rsatilmadi: hamyon yoki qarz yozuvlari zanjiri uzilgan, noma\'lum turdagi yozuv bor yoki qoldiq yozuvlarga mos emas.',
            self::OFD_MARKETPLACE => 'RIZQIM marketpleys cheklarini OFDga yuboradigan VFM sertifikati muddati tugayapti yoki tugagan, faol sertifikat yoki uning kaliti yo\'q, OFD imzoni rad etdi, restoran komitentlar ro\'yxatidan chiqib qolgan yoki kunlik hisobot ketmadi. Buyurtma va to\'lovlarga ta\'sir qilmaydi.',
            self::SWEEP_QUEUE_AGE => 'Sotilgan taomlarning tannarxi va ombor qoldig\'ini hisoblaydigan fon vazifalari (har 5 daqiqada) navbatda uzoq kutmoqda: foyda hisoboti va ombor qoldiqlari orqada qolmoqda. Sotuv, to\'lov va cheklarga ta\'sir qilmaydi.',
            self::REPORTS_QUEUE_AGE => 'Hisobotlar navbatidagi vazifalar (biznes egalarining kechki Telegram hisobotlari, CSV eksport, statistika yig\'malari) uzoq kutmoqda. Sotuv, to\'lov va cheklarga ta\'sir qilmaydi.',
            self::ALERTS_EXPIRED_SPIKE => 'Yangi buyurtma signali 10 daqiqa chalindi (telefonlar, Telegram, SMS), lekin hech kim javob bermadi, va bunday signallar ko\'paydi. Bir restoranda bo\'lsa u yerda signal eshitilmayapti; bir nechtasida birdan bo\'lsa signalning o\'zi yetib bormayapti.',
            self::ALERTS_QUEUE_AGE => 'Yangi buyurtma signalini telefonlarga yuboradigan vazifalar navbatda kutib qoldi. Signal 30 soniya yashaydi: navbat ikki daqiqa orqada bo\'lsa telefonlar jim. Birorta restoranda hamkor ilovasi yoqilmagan bo\'lsa tekshirilmaydi.',
            self::PHOTOS_QUEUE_AGE => 'Restoranlar yuborgan rasmlar (qog\'oz menyu, ombor kirimining qog\'ozi) navbatda kutmoqda va anchadan beri birortasini o\'qish boshlanmadi: ularga «rasm o\'qilmadi» deb ko\'rinadi. Navbat yurib tursa-yu, bitta rasm juda uzoq kutsa, bu faqat diqqat. Sotuv, to\'lov va cheklarga ta\'sir qilmaydi.',
        };
    }

    /**
     * M3: what the person on duty should do, one sentence (shown in the Telegram message and on the rules screen).
     */
    public function action(): string
    {
        return match ($this) {
            self::FAILED_JOBS_SPIKE => 'Monitoring → Yiqilgan vazifalar bo\'limida xatoni o\'qing va sababini tuzatib, vazifani qayta yuboring.',
            self::QUEUE_BACKLOG => 'Navbat ishchisi ishlayotganini tekshiring (docker compose ps queue) va kerak bo\'lsa qayta ishga tushiring.',
            self::POS_DEVICE_OFFLINE => 'Restoranga qo\'ng\'iroq qilib kassaning interneti va ilovasini tekshirtiring.',
            self::FISCAL_FAILURES => 'Yiqilgan cheklarni Kassalar bo\'limida ko\'ring va xato sababini (STIR, kassa raqami, OFD) tuzating.',
            self::SETTLEMENT_FAILURES => 'Moliya bo\'limida hisobga yozilmagan buyurtmalarni ko\'ring; tizim ularni har 10 daqiqada qayta urinadi.',
            self::BACKUP_STALE => 'backup xizmatini tekshiring: docker compose logs backup; so\'ng docker compose exec backup sh /usr/local/bin/backup.sh bilan zaxira oling.',
            self::SCHEDULER_STALE => 'scheduler xizmatini tekshiring va qayta ishga tushiring: docker compose restart scheduler.',
            self::DB_CONNECTIONS => 'Tafsilotlarda qaysi manzil ko\'p ulanish ochganini ko\'ring va o\'sha xizmatni qayta ishga tushiring.',
            self::DB_LONG_TRANSACTION => 'Tafsilotlardagi jarayon (pid) nima ekanini aniqlang; osilib qolgan bo\'lsa SELECT pg_terminate_backend(pid) bilan to\'xtating.',
            self::DB_LOCK_WAITS => 'Qulfni ushlab turgan uzoq tranzaksiyani toping (Uzoq davom etayotgan tranzaksiya ogohlantirishi) va uni to\'xtating.',
            self::WAL_ARCHIVE => 'Zaxira omborini (S3) va backup xizmati logini tekshiring; ishlay boshlagach to\'liq zaxira o\'zi olinadi.',
            self::PITR_BACKUP_STALE => 'backup xizmati ishlayotganini tekshiring (docker compose logs backup), so\'ng docker compose exec backup sh /usr/local/bin/backup.sh --pitr-backup bajaring.',
            self::RESTORE_DRILL_STALE => 'Serverda scripts/restore-drill.sh ni ishga tushiring va hisobotdagi xato qatorini o\'qing.',
            self::DISK_USAGE => 'Keraksiz fayllarni o\'chiring yoki diskni kengaytiring; pg_wal katta bo\'lsa WAL yuborilishini tekshiring.',
            self::REDIS_MEMORY => 'Navbatda to\'planib qolgan vazifalar bormi ko\'ring (navbat ishchisi), yoki Redis maxmemory ni oshiring.',
            self::QUEUE_WORKER_STALE => 'queue xizmatini qayta ishga tushiring: docker compose restart queue; logida xato bo\'lsa uni tuzating.',
            self::REALTIME_DOWN => 'reverb va queue xizmatlarini tekshiring: docker compose ps reverb queue; kerak bo\'lsa qayta ishga tushiring.',
            self::TABLE_BLOAT => 'Kechasi o\'sha jadvalga VACUUM (ANALYZE) bajaring; takrorlansa autovacuum sozlamasini ko\'rib chiqing.',
            self::PARTITIONS => 'php artisan db:partitions:ensure bajaring; xabar boshqa buyruqni aytsa, o\'shani bajaring.',
            self::TLS_EXPIRY => 'Sertifikatni yangilang (masalan certbot renew) va proksi serverni qayta yuklang.',
            self::SMS_FAILURES => 'Tizim → Sozlamalar → SMS bo\'limida SMS usuli va API kalitini tekshiring (kalit sms:send ruxsati bilan, muddati o\'tmagan); sms.onlinegroup.uz kabinetida limit va SIM paketlarini ko\'ring. Chegara tugagan bo\'lsa: docs/OPERATIONS.md, 28-bo\'lim, «Kod yuborish chegaralari».',
            self::OWNER_REPORTS => 'reports navbati ishchisi va scheduler ishlayotganini tekshiring (docker compose ps queue-reports scheduler); yiqilgan hisobotni biznes egasiga bot ulanganini tekshirib, panelda "Sinov" (sana bilan) orqali qayta yuboring.',
            self::CLIENT_ERRORS => 'Monitoring → Ilova xatolari bo\'limida shu ilovaning oxirgi xatolarini oching: qaysi versiyada va qaysi sahifada chiqayotganini ko\'ring. Yangi versiyadan keyin boshlangan bo\'lsa, versiyani qaytaring yoki tuzatish chiqaring; ma\'lum va zararsiz xatoni "Jim" qiling.',
            self::POS_SYNC_SIGNATURE => 'Qurilmalar bo\'limida kassani oching, restoran egasi bilan bog\'lanib o\'sha kungi sotuv va smena pulini solishtiring; kassa qayta o\'rnatilgan bo\'lsa bu kutilgan holat.',
            self::STATEMENT_UNBALANCED => 'Serverda php artisan finance:statement-check --store=<id> ni ishga tushiring: u qaysi yozuv (id) va qaysi tekshiruv buzilganini aytadi; Moliya → restoran kartasidagi aktda ham tafsilot bor. Pulni faqat Qo\'lda tuzatish orqali to\'g\'rilang.',
            self::OFD_MARKETPLACE => 'Sertifikat: php artisan ofd:csr bilan yangi so\'rov yarating, OFDdan sertifikat oling, ofd:cert:install va ofd:cert:activate bajaring; kalit fayli OFD_MARKETPLACE_KEY_DIR papkasida turganini tekshiring. Komitent: restoran my.soliq.uz da RIZQIMni komissioner qilib qayta ro\'yxatdan o\'tkazsin. Hisobot: php artisan ofd:daily-report --date=<sana> --force (docs/OPERATIONS.md, 43-bo\'lim).',
            self::SWEEP_QUEUE_AGE => 'queue-sweep xizmati ishlayotganini tekshiring (docker compose ps queue-sweep; docker compose logs --tail=100 queue-sweep) va kerak bo\'lsa qayta ishga tushiring: docker compose up -d queue-sweep. Navbat bo\'shagach hisob o\'zi yetib oladi.',
            self::REPORTS_QUEUE_AGE => 'queue-reports xizmati ishlayotganini tekshiring (docker compose ps queue-reports; docker compose logs --tail=100 queue-reports) va kerak bo\'lsa qayta ishga tushiring: docker compose restart queue-reports.',
            self::ALERTS_EXPIRED_SPIKE => 'Tafsilotdagi restoranga qo\'ng\'iroq qiling, buyurtmalarni ko\'rsin. Bir nechta restoran bo\'lsa: queue xizmati va Firebase sozlamasini tekshiring (docker compose ps queue; docs/PARTNER_APP.md, «Signal eshitilmadi»).',
            self::ALERTS_QUEUE_AGE => 'queue xizmati ishlayotganini va buyrug\'ida --queue=alerts,default,broadcasts borligini tekshiring (docker compose ps queue; docker compose logs --tail=100 queue), kerak bo\'lsa: docker compose up -d queue. Tuzalguncha pilot restoranlarni telefon orqali ogohlantiring.',
            self::PHOTOS_QUEUE_AGE => 'Kritik bo\'lsa queue-photos xizmati ishlayotganini tekshiring (docker compose ps queue-photos; docker compose logs --tail=100 queue-photos), kerak bo\'lsa: docker compose up -d queue-photos. Diqqat bo\'lsa ishchi yetishmayapti: ildizdagi .env da QUEUE_PHOTOS_WORKERS ni oshirib, shu buyruqni bajaring.',
        };
    }

    /**
     * critical | warning | info
     */
    public function severity(): string
    {
        return match ($this) {
            self::FAILED_JOBS_SPIKE, self::QUEUE_BACKLOG, self::POS_DEVICE_OFFLINE => 'warning',
            self::FISCAL_FAILURES, self::SETTLEMENT_FAILURES, self::BACKUP_STALE, self::SCHEDULER_STALE, self::STATEMENT_UNBALANCED => 'critical',
            self::DB_LONG_TRANSACTION, self::DB_LOCK_WAITS, self::REALTIME_DOWN, self::TABLE_BLOAT, self::POS_SYNC_SIGNATURE, self::OWNER_REPORTS, self::CLIENT_ERRORS => 'warning',
            // Its `delivery` findings warn, `config` and `disabled` (no code reaches anyone) are critical
            self::SMS_FAILURES => 'critical',
            // Their findings say warning or critical (restore_drill_stale: overdue warns, a failed drill is critical)
            self::DB_CONNECTIONS, self::WAL_ARCHIVE, self::PITR_BACKUP_STALE, self::RESTORE_DRILL_STALE, self::DISK_USAGE,
            self::REDIS_MEMORY, self::QUEUE_WORKER_STALE, self::PARTITIONS, self::TLS_EXPIRY, self::OFD_MARKETPLACE,
            self::SWEEP_QUEUE_AGE, self::REPORTS_QUEUE_AGE, self::ALERTS_EXPIRED_SPIKE, self::ALERTS_QUEUE_AGE,
            self::PHOTOS_QUEUE_AGE => 'critical',
        };
    }

    /**
     * @return array{threshold: int, threshold_secondary: int|null, window_minutes: int|null}
     */
    public function defaults(): array
    {
        return match ($this) {
            self::FAILED_JOBS_SPIKE => ['threshold' => 10, 'threshold_secondary' => null, 'window_minutes' => 15],
            self::QUEUE_BACKLOG => ['threshold' => 500, 'threshold_secondary' => 10, 'window_minutes' => null],
            self::POS_DEVICE_OFFLINE => ['threshold' => 15, 'threshold_secondary' => null, 'window_minutes' => null],
            self::FISCAL_FAILURES => ['threshold' => 1, 'threshold_secondary' => null, 'window_minutes' => 60],
            self::SETTLEMENT_FAILURES => ['threshold' => 1, 'threshold_secondary' => null, 'window_minutes' => null],
            self::BACKUP_STALE => ['threshold' => 26, 'threshold_secondary' => null, 'window_minutes' => null],
            self::SCHEDULER_STALE => ['threshold' => 180, 'threshold_secondary' => null, 'window_minutes' => null],
            self::DB_CONNECTIONS => ['threshold' => 80, 'threshold_secondary' => null, 'window_minutes' => null],
            self::DB_LONG_TRANSACTION => ['threshold' => 300, 'threshold_secondary' => 60, 'window_minutes' => null],
            self::DB_LOCK_WAITS => ['threshold' => 3, 'threshold_secondary' => 30, 'window_minutes' => null],
            self::WAL_ARCHIVE => ['threshold' => 10, 'threshold_secondary' => 5, 'window_minutes' => null],
            self::PITR_BACKUP_STALE => ['threshold' => 26, 'threshold_secondary' => 8, 'window_minutes' => 15],
            self::RESTORE_DRILL_STALE => ['threshold' => 35, 'threshold_secondary' => null, 'window_minutes' => null],
            self::DISK_USAGE => ['threshold' => 80, 'threshold_secondary' => 90, 'window_minutes' => 15],
            self::REDIS_MEMORY => ['threshold' => 80, 'threshold_secondary' => 90, 'window_minutes' => null],
            self::QUEUE_WORKER_STALE => ['threshold' => 180, 'threshold_secondary' => null, 'window_minutes' => null],
            self::REALTIME_DOWN => ['threshold' => 3, 'threshold_secondary' => null, 'window_minutes' => null],
            self::TABLE_BLOAT => ['threshold' => 20, 'threshold_secondary' => 24, 'window_minutes' => null],
            self::PARTITIONS => ['threshold' => 2, 'threshold_secondary' => null, 'window_minutes' => null],
            self::TLS_EXPIRY => ['threshold' => 14, 'threshold_secondary' => 3, 'window_minutes' => null],
            self::POS_SYNC_SIGNATURE => ['threshold' => 1, 'threshold_secondary' => null, 'window_minutes' => 1440],
            self::SMS_FAILURES => ['threshold' => 3, 'threshold_secondary' => null, 'window_minutes' => 15],
            self::OWNER_REPORTS => ['threshold' => 3, 'threshold_secondary' => 15, 'window_minutes' => 60],
            self::CLIENT_ERRORS => ['threshold' => 20, 'threshold_secondary' => 5, 'window_minutes' => 15],
            self::STATEMENT_UNBALANCED => ['threshold' => 1, 'threshold_secondary' => null, 'window_minutes' => 1440],
            self::OFD_MARKETPLACE => ['threshold' => 30, 'threshold_secondary' => 7, 'window_minutes' => null],
            // The sweep runs every 5 minutes: three missed runs warn, an hour is critical
            self::SWEEP_QUEUE_AGE => ['threshold' => 15, 'threshold_secondary' => 60, 'window_minutes' => null],
            // The nightly reports of 1000 recipe stores take 8-10 minutes on one worker (docs/scale/RESULTS_A.md 5):
            // a job may wait that long on a healthy queue, so the warning is at three times that
            self::REPORTS_QUEUE_AGE => ['threshold' => 30, 'threshold_secondary' => 120, 'window_minutes' => null],
            // One store asleep warns; three stores in an hour is the alarm itself
            self::ALERTS_EXPIRED_SPIKE => ['threshold' => 3, 'threshold_secondary' => 3, 'window_minutes' => 60],
            // As /health (HEALTH_ALERTS_AGE_WARN_MINUTES); at five the SMS of the third step are late too
            self::ALERTS_QUEUE_AGE => ['threshold' => 2, 'threshold_secondary' => 5, 'window_minutes' => null],
            // As config menu.photo: still_minutes, and well before queued_minutes
            self::PHOTOS_QUEUE_AGE => ['threshold' => 10, 'threshold_secondary' => 40, 'window_minutes' => null],
        };
    }

    /**
     * What each threshold means, for the rules screen and for validation: `threshold` always exists, the secondary
     * threshold and the window only for kinds that use them.
     *
     * @return array{threshold: array{label: string, unit: string, min: int, max: int}, threshold_secondary: array{label: string, unit: string, min: int, max: int}|null, window: array{label: string, unit: string, min: int, max: int}|null}
     */
    public function fields(): array
    {
        return match ($this) {
            self::FAILED_JOBS_SPIKE => [
                'threshold' => ['label' => 'Yiqilgan vazifalar soni', 'unit' => 'ta', 'min' => 1, 'max' => 10000],
                'threshold_secondary' => null,
                'window' => ['label' => 'Oxirgi qancha vaqt ichida', 'unit' => 'daqiqa', 'min' => 1, 'max' => 1440],
            ],
            self::QUEUE_BACKLOG => [
                'threshold' => ['label' => 'Navbatdagi vazifalar soni', 'unit' => 'ta', 'min' => 1, 'max' => 1000000],
                'threshold_secondary' => ['label' => 'Eng eski vazifa kutish vaqti', 'unit' => 'daqiqa', 'min' => 1, 'max' => 1440],
                'window' => null,
            ],
            self::POS_DEVICE_OFFLINE => [
                'threshold' => ['label' => 'Aloqasiz turgan vaqt (ish vaqti ichida)', 'unit' => 'daqiqa', 'min' => 5, 'max' => 720],
                'threshold_secondary' => null,
                'window' => null,
            ],
            self::FISCAL_FAILURES => [
                'threshold' => ['label' => 'Yiqilgan cheklar soni', 'unit' => 'ta', 'min' => 1, 'max' => 10000],
                'threshold_secondary' => null,
                'window' => ['label' => 'Oxirgi qancha vaqt ichida', 'unit' => 'daqiqa', 'min' => 5, 'max' => 10080],
            ],
            self::SETTLEMENT_FAILURES => [
                'threshold' => ['label' => 'Hisobga yozilmagan buyurtmalar soni', 'unit' => 'ta', 'min' => 1, 'max' => 10000],
                'threshold_secondary' => null,
                'window' => null,
            ],
            self::BACKUP_STALE => [
                'threshold' => ['label' => 'Oxirgi zaxiradan beri', 'unit' => 'soat', 'min' => 1, 'max' => 720],
                'threshold_secondary' => null,
                'window' => null,
            ],
            self::SCHEDULER_STALE => [
                'threshold' => ['label' => 'Yurak urishi eskirishi', 'unit' => 'soniya', 'min' => 60, 'max' => 3600],
                'threshold_secondary' => null,
                'window' => null,
            ],
            self::DB_CONNECTIONS => [
                'threshold' => ['label' => 'Band ulanishlar ulushi (max_connections dan)', 'unit' => '%', 'min' => 10, 'max' => 100],
                'threshold_secondary' => null,
                'window' => null,
            ],
            self::DB_LONG_TRANSACTION => [
                'threshold' => ['label' => 'Ishlayotgan tranzaksiya davomiyligi', 'unit' => 'soniya', 'min' => 30, 'max' => 86400],
                'threshold_secondary' => ['label' => 'Ochiq qolib, hech narsa qilmayotgan tranzaksiya', 'unit' => 'soniya', 'min' => 10, 'max' => 86400],
                'window' => null,
            ],
            self::DB_LOCK_WAITS => [
                'threshold' => ['label' => 'Qulf kutayotgan so\'rovlar soni', 'unit' => 'ta', 'min' => 1, 'max' => 1000],
                'threshold_secondary' => ['label' => 'Kutish vaqti', 'unit' => 'soniya', 'min' => 5, 'max' => 3600],
                'window' => null,
            ],
            self::WAL_ARCHIVE => [
                'threshold' => ['label' => 'Yuborilishini kutayotgan WAL fayllar', 'unit' => 'ta', 'min' => 1, 'max' => 100000],
                'threshold_secondary' => ['label' => 'Yuborish xato berib turgan vaqt', 'unit' => 'daqiqa', 'min' => 1, 'max' => 1440],
                'window' => null,
            ],
            self::PITR_BACKUP_STALE => [
                'threshold' => ['label' => 'Oxirgi zaxiradan beri (har qanday)', 'unit' => 'soat', 'min' => 1, 'max' => 720],
                'threshold_secondary' => ['label' => 'Oxirgi to\'liq zaxiradan beri', 'unit' => 'kun', 'min' => 1, 'max' => 60],
                'window' => ['label' => 'Zaxira xizmati holat yozmagan vaqt', 'unit' => 'daqiqa', 'min' => 5, 'max' => 1440],
            ],
            self::RESTORE_DRILL_STALE => [
                'threshold' => ['label' => 'Oxirgi muvaffaqiyatli mashqdan beri', 'unit' => 'kun', 'min' => 1, 'max' => 365],
                'threshold_secondary' => null,
                'window' => null,
            ],
            self::DISK_USAGE => [
                'threshold' => ['label' => 'Diqqat: band joy', 'unit' => '%', 'min' => 10, 'max' => 99],
                'threshold_secondary' => ['label' => 'Kritik: band joy', 'unit' => '%', 'min' => 10, 'max' => 99],
                'window' => ['label' => 'Zaxira xizmati disk holatini yozmagan vaqt', 'unit' => 'daqiqa', 'min' => 5, 'max' => 1440],
            ],
            self::REDIS_MEMORY => [
                'threshold' => ['label' => 'Diqqat: band xotira (maxmemory dan)', 'unit' => '%', 'min' => 10, 'max' => 99],
                'threshold_secondary' => ['label' => 'Kritik: band xotira', 'unit' => '%', 'min' => 10, 'max' => 99],
                'window' => null,
            ],
            self::QUEUE_WORKER_STALE => [
                'threshold' => ['label' => 'Navbat ishchisi javob bermagan vaqt', 'unit' => 'soniya', 'min' => 60, 'max' => 3600],
                'threshold_secondary' => null,
                'window' => null,
            ],
            self::REALTIME_DOWN => [
                'threshold' => ['label' => 'Ishonchsiz bo\'lib turgan vaqt', 'unit' => 'daqiqa', 'min' => 1, 'max' => 120],
                'threshold_secondary' => null,
                'window' => null,
            ],
            self::TABLE_BLOAT => [
                'threshold' => ['label' => 'O\'lik qatorlar ulushi (tirik qatorlardan)', 'unit' => '%', 'min' => 5, 'max' => 500],
                'threshold_secondary' => ['label' => 'Tozalanmagan vaqt (o\'lik qatorlar bor bo\'lsa)', 'unit' => 'soat', 'min' => 1, 'max' => 720],
                'window' => null,
            ],
            self::PARTITIONS => [
                'threshold' => ['label' => 'Oldindan tayyor turishi kerak bo\'lgan oylar', 'unit' => 'oy', 'min' => 1, 'max' => 3],
                'threshold_secondary' => null,
                'window' => null,
            ],
            self::TLS_EXPIRY => [
                'threshold' => ['label' => 'Diqqat: muddat tugashiga qolgan', 'unit' => 'kun', 'min' => 1, 'max' => 90],
                'threshold_secondary' => ['label' => 'Kritik: muddat tugashiga qolgan', 'unit' => 'kun', 'min' => 1, 'max' => 30],
                'window' => null,
            ],
            self::POS_SYNC_SIGNATURE => [
                'threshold' => ['label' => 'Bitta kassadan kelgan shubhali yozuvlar soni', 'unit' => 'ta', 'min' => 1, 'max' => 10000],
                'threshold_secondary' => null,
                'window' => ['label' => 'Oxirgi qancha vaqt ichida', 'unit' => 'daqiqa', 'min' => 5, 'max' => 10080],
            ],
            self::SMS_FAILURES => [
                'threshold' => ['label' => 'Yuborilmagan SMS soni (gateway xatolari)', 'unit' => 'ta', 'min' => 1, 'max' => 10000],
                'threshold_secondary' => null,
                'window' => ['label' => 'Oxirgi qancha vaqt ichida', 'unit' => 'daqiqa', 'min' => 1, 'max' => 1440],
            ],
            self::OWNER_REPORTS => [
                'threshold' => ['label' => 'Yuborilmagan (failed/unknown) hisobotlar soni', 'unit' => 'ta', 'min' => 1, 'max' => 10000],
                'threshold_secondary' => ['label' => 'Vaqti kelgan hisobot kechikishi', 'unit' => 'daqiqa', 'min' => 5, 'max' => 1440],
                'window' => ['label' => 'Oxirgi qancha vaqt ichida', 'unit' => 'daqiqa', 'min' => 5, 'max' => 1440],
            ],
            self::CLIENT_ERRORS => [
                'threshold' => ['label' => 'Bitta ilovadan kelgan xato xabarlari soni', 'unit' => 'ta', 'min' => 1, 'max' => 100000],
                'threshold_secondary' => ['label' => 'Bitta ilovadagi yangi xatolar soni', 'unit' => 'ta', 'min' => 1, 'max' => 1000],
                'window' => ['label' => 'Oxirgi qancha vaqt ichida', 'unit' => 'daqiqa', 'min' => 1, 'max' => 1440],
            ],
            self::STATEMENT_UNBALANCED => [
                'threshold' => ['label' => 'Bitta restoranda chiqmagan aktlar soni (soatiga ko\'pi bilan bitta yoziladi)', 'unit' => 'ta', 'min' => 1, 'max' => 1000],
                'threshold_secondary' => null,
                'window' => ['label' => 'Oxirgi qancha vaqt ichida', 'unit' => 'daqiqa', 'min' => 60, 'max' => 10080],
            ],
            self::OFD_MARKETPLACE => [
                'threshold' => ['label' => 'Diqqat: sertifikat muddati tugashiga qolgan', 'unit' => 'kun', 'min' => 1, 'max' => 180],
                'threshold_secondary' => ['label' => 'Kritik: sertifikat muddati tugashiga qolgan', 'unit' => 'kun', 'min' => 1, 'max' => 60],
                'window' => null,
            ],
            self::SWEEP_QUEUE_AGE, self::REPORTS_QUEUE_AGE, self::ALERTS_QUEUE_AGE => [
                'threshold' => ['label' => 'Diqqat: eng eski vazifa kutish vaqti', 'unit' => 'daqiqa', 'min' => 1, 'max' => 1440],
                'threshold_secondary' => ['label' => 'Kritik: eng eski vazifa kutish vaqti', 'unit' => 'daqiqa', 'min' => 1, 'max' => 10080],
                'window' => null,
            ],
            self::PHOTOS_QUEUE_AGE => [
                'threshold' => ['label' => 'Kritik: kutayotgan rasm bor, lekin shuncha vaqt birortasi boshlanmadi', 'unit' => 'daqiqa', 'min' => 6, 'max' => 1440],
                'threshold_secondary' => ['label' => 'Diqqat: navbat yuryapti, lekin bitta rasm shuncha kutmoqda', 'unit' => 'daqiqa', 'min' => 1, 'max' => 1440],
                'window' => null,
            ],
            self::ALERTS_EXPIRED_SPIKE => [
                'threshold' => ['label' => 'Diqqat: javobsiz qolgan signallar soni', 'unit' => 'ta', 'min' => 1, 'max' => 10000],
                'threshold_secondary' => ['label' => 'Kritik: nechta restoranda', 'unit' => 'ta', 'min' => 1, 'max' => 1000],
                'window' => ['label' => 'Oxirgi qancha vaqt ichida', 'unit' => 'daqiqa', 'min' => 5, 'max' => 1440],
            ],
        };
    }

    /**
     * @return class-string<AlertCheck>
     */
    public function check(): string
    {
        return match ($this) {
            self::FAILED_JOBS_SPIKE => FailedJobsSpikeCheck::class,
            self::QUEUE_BACKLOG => QueueBacklogCheck::class,
            self::POS_DEVICE_OFFLINE => PosDeviceOfflineCheck::class,
            self::FISCAL_FAILURES => FiscalFailuresCheck::class,
            self::SETTLEMENT_FAILURES => SettlementFailuresCheck::class,
            self::BACKUP_STALE => BackupStaleCheck::class,
            self::SCHEDULER_STALE => SchedulerStaleCheck::class,
            self::DB_CONNECTIONS => DbConnectionsCheck::class,
            self::DB_LONG_TRANSACTION => DbLongTransactionCheck::class,
            self::DB_LOCK_WAITS => DbLockWaitsCheck::class,
            self::WAL_ARCHIVE => WalArchiveCheck::class,
            self::PITR_BACKUP_STALE => PitrBackupStaleCheck::class,
            self::RESTORE_DRILL_STALE => RestoreDrillStaleCheck::class,
            self::DISK_USAGE => DiskUsageCheck::class,
            self::REDIS_MEMORY => RedisMemoryCheck::class,
            self::QUEUE_WORKER_STALE => QueueWorkerStaleCheck::class,
            self::REALTIME_DOWN => RealtimeDownCheck::class,
            self::TABLE_BLOAT => TableBloatCheck::class,
            self::PARTITIONS => PartitionsCheck::class,
            self::TLS_EXPIRY => TlsExpiryCheck::class,
            self::POS_SYNC_SIGNATURE => PosSyncSignatureCheck::class,
            self::SMS_FAILURES => SmsFailuresCheck::class,
            self::OWNER_REPORTS => OwnerReportsCheck::class,
            self::CLIENT_ERRORS => ClientErrorsCheck::class,
            self::STATEMENT_UNBALANCED => StatementUnbalancedCheck::class,
            self::OFD_MARKETPLACE => OfdCertificateCheck::class,
            self::SWEEP_QUEUE_AGE, self::REPORTS_QUEUE_AGE, self::ALERTS_QUEUE_AGE => QueueAgeCheck::class,
            self::PHOTOS_QUEUE_AGE => PhotosQueueCheck::class,
            self::ALERTS_EXPIRED_SPIKE => AlertsExpiredCheck::class,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $kind) => $kind->value, self::cases());
    }
}
