import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../features/billing/cashier_ui.dart';
import 'destinations.dart';
import 'pos_scope.dart';
import 'sync_remainders.dart';
import 'unallocated_payments.dart';

/// Internetsiz rejimda bajarib bo'lmaydigan tugma ostidagi izoh.
const String offlineOnlyReason = "Internet yo'q: bu amal internet tiklangach.";

/// Kassa cheklangan rejimdami (aloqa yo'q yoki oflayn navbat hali serverga yetmagan).
bool limitedMode(BuildContext context) =>
    PosScope.maybeOf(context)?.data.offline?.active ?? false;

/// [PosOffline] holati o'zgarganda qayta chiziladi (oflayn rejimi yo'q ilovada — doim [OfflineStatus.initial]).
class OfflineStatusBuilder extends StatelessWidget {
  const OfflineStatusBuilder({super.key, required this.builder});

  final Widget Function(BuildContext context, OfflineStatus status) builder;

  @override
  Widget build(BuildContext context) {
    final PosOffline? offline = PosScope.of(context).data.offline;
    if (offline == null) return builder(context, OfflineStatus.initial);
    return StreamBuilder<OfflineStatus>(
      stream: offline.changes,
      initialData: offline.status,
      builder: (BuildContext context, AsyncSnapshot<OfflineStatus> snap) =>
          builder(context, snap.data ?? offline.status),
    );
  }
}

/// Ish ekranining tepasidagi lenta (docs/POS_SPEC.md 5.4): cheklangan rejim, navbat va uning yoshi (15 daqiqa —
/// sariq, 2 soat — qizil), fiskal cheklar navbati (24 / 40 / 48 soat), nima uchun YANGI buyurtma ochilmasligi
/// (24 soatlik chegara; to'lov hech qachon to'xtamaydi), "Yuborish" va "Tekshiriladigan yozuvlar".
///
/// M5 S1: kassa jurnalining o'qilmagan qatorlari va uzilgan ulanishdan qolgan, serverga yuborilmagan amallar
/// ([PosOffline.warnings]) ham shu yerda — menejer "Tushunarli" bosguncha.
class LimitedModeBanner extends StatelessWidget {
  const LimitedModeBanner({super.key});

  @override
  Widget build(BuildContext context) => OfflineStatusBuilder(
    builder: (BuildContext context, OfflineStatus s) {
      final PosScope scope = PosScope.of(context);
      final PosOfflineWarnings warnings =
          scope.data.offline?.warnings ?? const PosOfflineWarnings();
      // M5 S1-e: the PIN session ran out during the outage, the staff member goes on without a PIN. More than 12 h
      // after the PIN login the line says that only the bill, the payment and the close are left (owner answer 3)
      final String? continued = scope.data.offline?.continuedNotice;
      // Audit F9: a wrong or jumping device clock is told to the cashier also while online with an empty queue
      if (!s.active &&
          s.errorsCount == 0 &&
          warnings.isEmpty &&
          continued == null &&
          !s.clockWarning) {
        return const SizedBox.shrink();
      }
      // Audit F9 (review): the ages are counted on the clock the times were written by (the till's), not the tablet's
      final DateTime now =
          scope.data.offline?.store.clock.now() ?? scope.services.now();
      final List<String> lines = <String>[
        ?continued,
        ...limitedModeLines(s, now),
        ...offlineWarningLines(warnings),
      ];
      final StatusTone tone = !warnings.isEmpty
          ? StatusTone.danger
          : !s.active
          ? (s.clockWarning ? StatusTone.warning : StatusTone.info)
          : s.level == OfflineLevel.alert ||
                s.fiscalLevel.index >= FiscalQueueLevel.urgent.index ||
                !s.canOpenOrders
          ? StatusTone.danger
          : s.level == OfflineLevel.warning ||
                s.fiscalLevel == FiscalQueueLevel.notice ||
                continued != null ||
                s.clockWarning
          ? StatusTone.warning
          : StatusTone.info;
      final (Color bg, Color fg) = toneColors(context.rz, tone);
      final bool manager = scope.session.can('orders.cancel');
      return Semantics(
        liveRegion: true,
        container: true,
        label: 'Internetsiz rejim',
        child: Material(
          color: Color.alphaBlend(bg, context.rz.surface),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
            child: Row(
              children: <Widget>[
                Icon(
                  s.active
                      ? Icons.cloud_off_rounded
                      : Icons.sync_problem_rounded,
                  color: fg,
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: <Widget>[
                      Text(
                        limitedModeTitle(s),
                        style: RzType.headline.copyWith(color: fg),
                      ),
                      for (final String l in lines)
                        Text(l, style: RzType.footnote.copyWith(color: fg)),
                    ],
                  ),
                ),
                if (s.queueSize > 0)
                  TextButton.icon(
                    onPressed: s.syncing
                        ? null
                        : () => unawaited(scope.data.offline?.syncNow()),
                    icon: s.syncing
                        ? const SizedBox.square(
                            dimension: 16,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : const Icon(Icons.cloud_upload_outlined),
                    label: Text(s.syncing ? 'Yuborilmoqda' : 'Yuborish'),
                  ),
                if (s.errorsCount > 0 && manager)
                  TextButton.icon(
                    onPressed: () => scope.go(CashierDestination.settings),
                    icon: const Icon(Icons.report_outlined),
                    label: Text('Xatolar (${s.errorsCount})'),
                  ),
                if (!warnings.isEmpty && !warnings.held && manager)
                  TextButton(
                    key: const ValueKey<String>('offline-warnings-seen'),
                    onPressed: () =>
                        unawaited(scope.data.offline?.acknowledgeWarnings()),
                    child: const Text('Tushunarli'),
                  ),
              ],
            ),
          ),
        ),
      );
    },
  );
}

/// P3-35: sinxronlashdan keyin — offlayn sotilgan qator menyuda bo'lmagan narxda edi, server o'z narxini qo'ydi
/// (`offline_price_mismatch`). Kassadagi jami serverdagidan farq qilgan bo'lishi mumkin: buyurtma va schyot serverdan
/// yangilanadi, kassir buni ko'rib "Tushunarli" bosadi.
class SyncPriceBanner extends StatelessWidget {
  const SyncPriceBanner({
    super.key,
    required this.notices,
    required this.onDismiss,
  });

  final List<PosSyncPriceNotice> notices;
  final VoidCallback onDismiss;

  @override
  Widget build(BuildContext context) {
    final (Color bg, Color fg) = toneColors(context.rz, StatusTone.warning);
    return Semantics(
      liveRegion: true,
      container: true,
      label: 'Narx farqi',
      child: Material(
        key: const ValueKey<String>('sync-price-banner'),
        color: Color.alphaBlend(bg, context.rz.surface),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
          child: Row(
            children: <Widget>[
              Icon(Icons.price_change_outlined, color: fg),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: <Widget>[
                    Text(
                      'Narx serverda boshqacha: internetsiz sotuv server narxida yozildi',
                      style: RzType.headline.copyWith(color: fg),
                    ),
                    for (final PosSyncPriceNotice n in notices.take(5))
                      Text(
                        n.message,
                        style: RzType.footnote.copyWith(color: fg),
                      ),
                    if (notices.length > 5)
                      Text(
                        "Yana ${notices.length - 5} ta — Sozlamalar → Tekshiriladigan yozuvlar",
                        style: RzType.footnote.copyWith(color: fg),
                      ),
                  ],
                ),
              ),
              TextButton(onPressed: onDismiss, child: const Text('Tushunarli')),
            ],
          ),
        ),
      ),
    );
  }
}

/// Lenta sarlavhasi.
String limitedModeTitle(OfflineStatus s) {
  if (!s.active) {
    if (s.errorsCount == 0) {
      // (audit F9: online, an empty queue, and the device clock is wrong)
      if (s.clockWarning) return "Diqqat: qurilma soati noto'g'ri";
      return 'Diqqat: menejer tekshirsin';
    }
    return 'Tekshiriladigan yozuvlar: ${s.errorsCount} ta — menejer ko\'rib chiqsin';
  }
  if (s.online) {
    return 'Aloqa tiklandi: internetsiz sotuvlar serverga yuborilmoqda';
  }
  return switch (s.level) {
    OfflineLevel.alert =>
      "Internetsiz rejim: aloqa 2 soatdan ko'p yo'q — menejerga ayting",
    OfflineLevel.warning => "Internetsiz rejim: aloqa 15 daqiqadan ko'p yo'q",
    OfflineLevel.none => 'Internetsiz rejim: sotuv davom etadi',
  };
}

/// Lenta qatorlari: navbat, yoshi, chegaralar, fiskal navbat.
List<String> limitedModeLines(OfflineStatus s, DateTime now) {
  final DateTime? oldest = s.oldestPendingAt;
  final DateTime? since = s.offlineSince;
  return <String>[
    if (s.active)
      <String>[
        if (s.queueSize == 0)
          "Hammasi serverga yuborilgan"
        else
          'Hali yuborilmagan: ${s.queueSize} ta yozuv (${s.queuedOrders} ta yangi buyurtma)',
        if (oldest != null)
          'eng eskisi ${minutesLabel(now.difference(oldest).inMinutes)} oldin',
        if (!s.online && since != null) 'oxirgi aloqa ${hm(since)}',
      ].join(' · '),
    // The 24 h limit: only a NEW order is refused; the text itself says that open orders and payment go on
    if (s.active && !s.canOpenOrders && s.blockReason != null) s.blockReason!,
    if (s.newOrdersBlocked) "500 ta buyurtma hali serverga yuborilmagan: yangi buyurtma internet tiklangach ochiladi.",
    if (s.active) "Faqat naqd va karta. Smena yopish (Z), bo'lish, qaytarish, bron va nasiya — internet bilan.",
    switch (s.fiscalLevel) {
      FiscalQueueLevel.notice =>
        "Fiskal cheklar 24 soatdan beri serverga yetmagan: internetni tiklang.",
      FiscalQueueLevel.urgent => "Diqqat: fiskal cheklar 40 soatdan beri yuborilmagan — virtual kassa 48 soatda bloklanadi. Menejer va biznes egasiga xabar bering!",
      FiscalQueueLevel.limit =>
        "48 soatlik fiskal chegara o'tdi: kassani darhol internetga ulang.",
      FiscalQueueLevel.none => '',
    },
    if (s.clockWarning) clockWarningLine(s),
  ].where((String l) => l.isNotEmpty).toList();
}

/// Audit F9: kassa soati haqidagi ogohlantirish (faqat xabar: sotish, to'lov va yopish to'xtamaydi).
String clockWarningLine(OfflineStatus s) {
  final Duration? by = s.clockIssueBy;
  final String amount = by == null
      ? ''
      : ' (${minutesLabel(by.inMinutes < 1 ? 1 : by.inMinutes)})';
  // Review M3: while there is no connection the cashier is not told to change the clock (a change the server cannot
  // confirm only makes the times less certain); the server's first answer puts the till's time right by itself
  final String advice = s.online
      ? "Planshet soatini to'g'rilang."
      : "Internet qaytganda vaqt o'zi to'g'rilanadi — planshet soatini hozir o'zgartirmang.";
  return switch (s.clockIssue) {
    TillClockIssue.skew =>
      "Qurilma soati noto'g'ri: serverdan farqi$amount. Vaqtlar server soati bo'yicha yozilmoqda, sotish va to'lov "
          "ishlaydi. $advice",
    TillClockIssue.setBack =>
      "Qurilma soati orqaga surilgan$amount: kassa vaqtni uzmasdan davom ettirdi, sotish va to'lov ishlaydi. "
          "$advice",
    TillClockIssue.changed =>
      "Qurilma soati aloqa yo'q paytida o'zgargan$amount: internetsiz yozilgan sotuvlar vaqti noaniq bo'lishi mumkin "
          "(server tuzatadi). $advice",
    TillClockIssue.none =>
      "Qurilma soati serverdan 5 daqiqadan ko'p farq qiladi. $advice",
  };
}

/// M5 S1: menejer ko'rishi kerak bo'lgan ogohlantirishlar — jurnalning o'qilmagan qatorlari (tasdiqlangan sotuv
/// serverda yo'q bo'lishi mumkin) va uzilgan ulanishdan qolgan, yuborilmagan amallar.
List<String> offlineWarningLines(PosOfflineWarnings w) => <String>[
  if (w.damagedLines > 0)
    "Diqqat: kassa jurnalining ${w.damagedLines} ta qatori o'qilmadi. Tasdiqlangan sotuv serverga yetmagan "
        "bo'lishi mumkin: menejer kassadagi pul va cheklarni serverdagi sotuvlar bilan solishtirsin.",
  if (w.orphans.isNotEmpty)
    orphanQueueMessage(w.orphanOperations, w.orphanPayments),
  if (w.held) "Kassa serverdan uzilgan: yozuvlar o'chirilmadi, lekin serverga yuborilmayapti. Menejerga ayting.",
];

/// Kassa serverdan uzilganda (egasi panelda o'chirgan yoki ulanish muddati tugagan) yuborilmay qolgan amallar haqida.
String orphanQueueMessage(int operations, int payments) =>
    "Kassa serverdan uzilgan edi: serverga yetmagan $operations ta yozuv"
    "${payments > 0 ? " (shundan $payments ta to'lov)" : ''} o'chirilmadi — shu kassada saqlab qo'yildi, lekin "
    "serverga yuborilmadi: bu sotuvlar serverda yo'q. Menejerga ayting va RIZQIM yordamiga murojaat qiling. "
    "Ilovani o'chirmang va uning ma'lumotlarini tozalamang.";

/// M5 S1: ulash ekrani ustidagi ogohlantirish — kassa serverdan uzilgan (terminal tokeniga 401) va unda serverga
/// yetmagan amallar qolgan. Ular o'chirilmaydi ([PosOffline.orphans]); bu yerda kassirga aniq aytiladi.
class UnsentQueueNotice extends StatelessWidget {
  const UnsentQueueNotice({
    super.key,
    required this.offline,
    required this.child,
  });

  final PosOffline? offline;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final PosOffline? o = offline;
    if (o == null) return child;
    return StreamBuilder<OfflineStatus>(
      stream: o.changes,
      builder: (BuildContext context, AsyncSnapshot<OfflineStatus> _) {
        final List<PosOrphanQueue> orphans = o.orphans;
        final String? text = orphans.isNotEmpty
            ? orphanQueueMessage(
                orphans.fold(0, (int n, PosOrphanQueue q) => n + q.count),
                orphans.fold(0, (int n, PosOrphanQueue q) => n + q.payments),
              )
            : o.held
            ? "Kassa serverdan uzildi: ${o.store.pendingCount} ta yozuv o'chirilmadi, lekin serverga "
                  "yuborilmayapti. Menejerga ayting va RIZQIM yordamiga murojaat qiling. Ilovani o'chirmang."
            : null;
        if (text == null) return child;
        final (Color bg, Color fg) = toneColors(context.rz, StatusTone.danger);
        return Material(
          color: context.rz.surface,
          child: Column(
            children: <Widget>[
              Semantics(
                liveRegion: true,
                container: true,
                label: 'Yuborilmagan yozuvlar',
                child: Container(
                  key: const ValueKey<String>('unsent-queue-notice'),
                  width: double.infinity,
                  color: Color.alphaBlend(bg, context.rz.surface),
                  child: SafeArea(
                    bottom: false,
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: <Widget>[
                          Icon(Icons.report_outlined, color: fg),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Text(
                              text,
                              style: RzType.body.copyWith(color: fg),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
              Expanded(child: child),
            ],
          ),
        );
      },
    );
  }
}

/// Sozlamalardagi "Tekshiriladigan yozuvlar" (menejer va ega): serverda rad etilgan yoki farq bilan qo'llangan offlayn
/// amallar; "Hal qilindi" (qo'lda to'g'rilandi) yoki "Yopish" (hech narsa kerak emas).
class SyncErrorsCard extends StatefulWidget {
  const SyncErrorsCard({super.key});

  @override
  State<SyncErrorsCard> createState() => _SyncErrorsCardState();
}

class _SyncErrorsCardState extends State<SyncErrorsCard> {
  List<PosSyncError>? _errors;
  Object? _error;
  bool _loading = false;
  StreamSubscription<OfflineStatus>? _sub;
  int _lastCount = -1;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_sub == null) {
      final PosOffline? offline = PosScope.of(context).data.offline;
      _sub = offline?.changes.listen((OfflineStatus s) {
        if (s.errorsCount != _lastCount) unawaited(_load());
      });
      unawaited(_load());
    }
  }

  @override
  void dispose() {
    unawaited(_sub?.cancel());
    super.dispose();
  }

  Future<void> _load() async {
    final PosOffline? offline = PosScope.of(context).data.offline;
    if (offline == null || _loading) return;
    _lastCount = offline.status.errorsCount;
    setState(() => _loading = true);
    try {
      final List<PosSyncError> list = offline.active
          ? <PosSyncError>[
              for (final SyncOperation o in offline.store.errors) _local(o),
            ]
          : (await offline.serverErrors()).errors;
      if (mounted) setState(() => _errors = list);
    } on Object catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  static PosSyncError _local(SyncOperation o) => PosSyncError(
    opId: o.opId,
    seq: o.seq,
    type: o.type,
    typeLabel: SyncOpType.label(o.type),
    status: o.status.wire,
    reason: o.reason,
    message: o.message ?? PosSyncReasons.describe(o.reason),
    occurredAt: o.occurredAt,
    localNumber: o.payload['local_number'] as String?,
  );

  Future<void> _resolve(PosSyncError e, String resolution) async {
    final PosOffline offline = PosScope.of(context).data.offline!;
    await runGuarded(context, () async {
      await offline.resolveError(e.opId, resolution: resolution);
      if (mounted) {
        showPosMessage(
          context,
          resolution == 'resolved' ? 'Hal qilindi deb belgilandi.' : 'Yopildi.',
        );
      }
    });
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final List<PosSyncError>? errors = _errors;
    final bool canResolve =
        PosScope.of(context).session.can('orders.cancel') &&
        !limitedMode(context);
    return PosCard(
      title: 'Tekshiriladigan yozuvlar',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          if (_error != null && errors == null)
            InlineError(
              message: "Ro'yxatni yuklab bo'lmadi.",
              onRetry: () => unawaited(_load()),
            )
          else if (errors == null)
            const LoadingBox()
          else if (errors.isEmpty)
            Text(
              "Hammasi joyida: internetsiz sotuvlar serverga yetib bordi.",
              style: RzType.body.copyWith(color: c.fgMuted),
            )
          else
            for (final PosSyncError e in errors) ...<Widget>[
              _row(c, e, canResolve),
              if (e != errors.last) const Divider(height: 20),
            ],
        ],
      ),
    );
  }

  List<Widget> _unallocated(PosSyncError e) {
    final SyncRemainders remainders = PosScope.of(context)
        .services
        .syncRemainders;
    final Set<String> listed = <String>{
      for (final PosUnallocatedPayment p in e.unallocatedPayments) p.uuid,
    };
    // The server lists a split-off remainder too (so it survives a restart); the one this run of the app split
    // keeps its "Qoldiq" tile
    final Set<String> split = <String>{
      for (final PosUnallocatedPayment p in remainders.of(e.opId)) p.uuid,
    };
    return <Widget>[
      for (final PosUnallocatedPayment p in e.unallocatedPayments)
        if (p.isOpen)
          UnallocatedPaymentTile(
            key: ValueKey<String>('tile-${p.uuid}'),
            opId: e.opId,
            payment: p,
            remainders: remainders,
            remainder: p.remainder || split.contains(p.uuid),
            onChanged: () => unawaited(_load()),
          ),
      for (final PosUnallocatedPayment p in remainders.of(e.opId))
        if (!listed.contains(p.uuid))
          UnallocatedPaymentTile(
            key: ValueKey<String>('tile-${p.uuid}'),
            opId: e.opId,
            payment: p,
            remainders: remainders,
            remainder: true,
            onChanged: () => unawaited(_load()),
          ),
    ];
  }

  Widget _row(RzColors c, PosSyncError e, bool canResolve) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: <Widget>[
      Row(
        children: <Widget>[
          TonePill(
            label: e.isRejected ? 'Rad etildi' : 'Farq bilan',
            tone: e.isRejected ? StatusTone.danger : StatusTone.warning,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              <String>[
                e.typeLabel,
                ?e.localNumber,
                ?e.tableRef,
                if (e.amount != null) "${e.amount} so'm",
                if (e.occurredAt != null) hm(e.occurredAt!),
                ?e.staffName,
              ].join(' · '),
              style: RzType.headline.copyWith(color: c.fg),
            ),
          ),
        ],
      ),
      if (e.message != null)
        Padding(
          padding: const EdgeInsets.only(top: 4),
          child: Text(
            e.message!,
            style: RzType.body.copyWith(color: c.fgMuted),
          ),
        ),
      // Wave X: money that is on no bill: put on the bill or given back, here (never offline: both are the
      // server's own actions)
      if (!limitedMode(context)) ..._unallocated(e),
      if (canResolve)
        Wrap(
          spacing: 8,
          children: <Widget>[
            TextButton.icon(
              onPressed: () => unawaited(_resolve(e, 'resolved')),
              icon: const Icon(Icons.check_rounded),
              label: const Text('Hal qilindi'),
            ),
            TextButton.icon(
              onPressed: () => unawaited(_resolve(e, 'dismissed')),
              icon: const Icon(Icons.close_rounded),
              label: const Text('Yopish'),
            ),
          ],
        ),
    ],
  );
}
