import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_hardware/pos_hardware.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../printing/printing_service.dart';
import '../settings/cashier_prefs.dart';
import 'order_format.dart';

/// Sex markalari: oshxonaga yuborilgan qatorlar sex (`station_id`) va bosqich bo'yicha markaga bo'linib, shu sexning
/// printeriga ([CashierPrinting.kitchenPrinterFor]) chiqadi; yuborilgan qator o'chirilsa — "O'CHIRILDI" markasi. Kombo
/// qatorining o'z sexi yo'q: u har tarkibi pishadigan sexning markasida, faqat o'sha sexning tarkibi bilan (LR sharhi C1).
///
/// Chop etish sotuvni hech qachon to'xtatmaydi: navbatga qo'yiladi, xato bo'lsa [issues] ga tushadi (ekranda
/// "Qayta urinish" bilan banner). Sexning printeri bo'lmasa marka chiqmaydi (taom KDS'da ko'rinadi).
class KitchenTickets {
  KitchenTickets({
    required this.printing,
    required this.bootstrap,
    required this.now,
  });

  final CashierPrinting printing;
  final PosBootstrap? Function() bootstrap;
  final DateTime Function() now;

  /// Shu kassaning xato bilan qolgan markalari.
  KitchenPrintIssues get issues => KitchenPrintIssues.of(printing);

  /// [before] da yuborilmagan (yoki yo'q), [after] da yuborilgan qatorlar markasi. Qaytaradi: navbatga qo'yilgan
  /// markalar soni.
  Future<int> printSent(PosOrder? before, PosOrder after) {
    final Set<int> alreadySent = <int>{
      for (final PosOrderItem i in before?.items ?? const <PosOrderItem>[])
        if (i.wasSent) i.id,
    };
    final List<PosOrderItem> fresh = <PosOrderItem>[
      for (final PosOrderItem i in after.items)
        if (i.wasSent && !i.isVoid && !alreadySent.contains(i.id)) i,
    ];
    return _count(_print(after, fresh, isVoid: false));
  }

  /// Yuborilgan qator o'chirildi: o'sha sexga "O'CHIRILDI".
  Future<int> printVoid(PosOrder after, PosOrderItem voided) =>
      _count(_print(after, <PosOrderItem>[voided], isVoid: true));

  /// L sharh 2 #1: ofitsiantning LAN orqali kelgan, internetsiz yuborilgan qatorlari; [printed] — shu kassadan allaqachon
  /// chiqqan sexlar. Qaytaradi: markasi printerga ketgan sexlar.
  Future<Set<int?>> printLines(
    PosOrder order,
    List<PosOrderItem> items, [
    Set<int?> printed = const <int?>{},
  ]) async => <int?>{
    for (final (int? station, _) in await _print(
      order,
      items,
      isVoid: false,
      except: printed,
    ))
      station,
  };

  /// L sharh 2 #1: hech bir kassa o'zi chiqarmagan marka ([KitchenTicketRequest]): sexi so'rovda aytilgan. Qaytaradi:
  /// navbatdagi hujjatlar (bo'sh — bu kassada shu sexga printer yo'q yoki chizib bo'lmadi).
  Future<List<PrintJob>> printRequest(KitchenTicketRequest request) async =>
      <PrintJob>[
        for (final (_, PrintJob job) in await _print(
          request.order,
          request.items,
          isVoid: request.kind == KitchenTicketKind.voided,
          request: request,
        ))
          job,
      ];

  static Future<int> _count(Future<List<(int?, PrintJob)>> printed) async =>
      (await printed).length;

  Future<List<(int?, PrintJob)>> _print(
    PosOrder order,
    List<PosOrderItem> items, {
    required bool isVoid,
    KitchenTicketRequest? request,
    Set<int?> except = const <int?>{},
  }) async {
    final List<(int?, PrintJob)> queued = <(int?, PrintJob)>[];
    if (items.isEmpty) return queued;
    final Map<(int?, int?), List<PosOrderItem>> groups =
        <(int?, int?), List<PosOrderItem>>{};
    for (final PosOrderItem i in items) {
      // An online order's line has no station of its own: the request says where it cooks
      final Set<int?> stations = request != null
          ? <int?>{request.stationId}
          : _stationsOf(i);
      for (final int? station in stations) {
        if (except.contains(station)) continue;
        (groups[(station, i.roundNo)] ??= <PosOrderItem>[]).add(i);
      }
    }
    final CashierPrefs prefs = CashierPrefs.instance;
    final bool tellStation = _severalStations(order, groups, request);
    for (final MapEntry<(int?, int?), List<PosOrderItem>> g in groups.entries) {
      final PrinterConfig? config = printing.kitchenPrinterFor(g.key.$1);
      if (config == null) continue;
      final PrinterConfig printer = prefs.apply(config);
      final StationTicket ticket = buildStationTicket(
        order,
        g.value,
        stationName: _stationName(g.key.$1),
        sentAt: now(),
        isVoid: isVoid,
        request: request,
        partsOf: (PosOrderItem i) => _partsAt(i, g.key.$1),
      );
      try {
        final PrintJob job = await printing.printers.print(
          printer,
          layoutStationTicket(
            ticket,
            printer.paper,
            look: prefs.kitchenLook,
            tellStation: tellStation,
          ),
        );
        issues.watch(printing.printers.queue, job);
        queued.add((g.key.$1, job));
      } on Object catch (e) {
        // Chizib bo'lmadi (masalan, rasm rejimi): sotuv davom etadi, xato bannerda
        issues.reportRender(ticket.stationName, '$e');
      }
    }
    return queued;
  }

  /// Buyurtma bir necha sexga ketganmi: "Sodda" ko'rinishda ham markalarda sex nomi bo'ladi, aks holda ularni
  /// ajratib bo'lmaydi.
  static bool _severalStations(
    PosOrder order,
    Map<(int?, int?), List<PosOrderItem>> groups,
    KitchenTicketRequest? request,
  ) {
    final Set<int?> stations = <int?>{
      for (final (int? station, _) in groups.keys) station,
    };
    for (final PosOrderItem i in order.items) {
      if (!i.wasSent && !(request?.itemIds.contains(i.id) ?? false)) continue;
      // An online order's line has no station of its own ([_print]): the one on this very paper cooks where it says
      if (request != null &&
          i.stationId == null &&
          request.itemIds.contains(i.id) &&
          (i.comboParts ?? const <PosComboPart>[]).isEmpty) {
        continue;
      }
      stations.addAll(_stationsOf(i));
    }
    return stations.length > 1;
  }

  /// Where a line cooks: its own station; a combo's parts, each at its own (an older server does not say where).
  static Set<int?> _stationsOf(PosOrderItem i) {
    final List<PosComboPart> parts = i.comboParts ?? const <PosComboPart>[];
    return parts.any((PosComboPart p) => p.stationKnown)
        ? <int?>{for (final PosComboPart p in parts) p.stationId}
        : <int?>{i.stationId};
  }

  /// The combo's parts on this station's ticket; all of them when none is said to cook there (its dishes were routed
  /// elsewhere meanwhile, an older server): rather too much on the paper than a dish nobody cooks.
  static List<PosComboPart> _partsAt(PosOrderItem i, int? stationId) {
    final List<PosComboPart> parts = i.comboParts ?? const <PosComboPart>[];
    final List<PosComboPart> here = <PosComboPart>[
      for (final PosComboPart p in parts)
        if (p.stationKnown && p.stationId == stationId) p,
    ];
    return here.isEmpty ? parts : here;
  }

  String _stationName(int? stationId) {
    final PosStation? s = bootstrap()?.station(stationId);
    if (s != null) return s.name;
    return stationId == null ? 'Oshxona' : 'Sex $stationId';
  }
}

/// Buyurtma qatorlaridan sex markasi (bitta sex, bitta bosqich).
StationTicket buildStationTicket(
  PosOrder order,
  List<PosOrderItem> items, {
  required String stationName,
  required DateTime sentAt,
  bool isVoid = false,
  KitchenTicketRequest? request,
  List<PosComboPart> Function(PosOrderItem item)? partsOf,
}) {
  final PosChannel? channel = order.posChannel;
  final DateTime? due = items
      .map((PosOrderItem i) => i.dueAt)
      .whereType<DateTime>()
      .fold<DateTime?>(
        null,
        (DateTime? a, DateTime b) => a == null || b.isBefore(a) ? b : a,
      );
  final PosOrderItem first = items.first;
  return StationTicket(
    stationName: stationName,
    sentAt: sentAt.toStoreTime(),
    // P6-25: a counter order carried to the guest's table plate
    tableLabel:
        order.table?.name ??
        (order.tableLabel?.trim().isNotEmpty ?? false
            ? 'Stol ${order.tableLabel!.trim()}'
            : null),
    orderLabel: order.table == null
        ? request?.orderLabel ??
              (channel == PosChannel.takeaway
                  ? 'Olib ketish'
                  : 'Zalda, stolsiz')
        : null,
    orderNote: request?.orderNote,
    movedFrom: request?.kind == KitchenTicketKind.moved
        ? request!.note ?? 'Stolsiz'
        : null,
    dishMoved: request?.dishMoved ?? false,
    orderCode: order.shortCode,
    orderNumber: order.dailyNumber,
    waiter: order.waiter?.name,
    round: first.roundNo,
    guests: order.guestsCount == null || order.guestsCount == 0
        ? null
        : order.guestsCount,
    // An order taken for later says when the guest comes
    dueAt: (due ?? (request == null ? null : order.pickup?.pickupAt))
        ?.toStoreTime(),
    isVoid: isVoid,
    voidReason: isVoid ? first.voidReason ?? request?.note : null,
    voidedBy: isVoid ? first.voidedBy?.name : null,
    items: <StationTicketItem>[
      for (final PosOrderItem i in items)
        StationTicketItem(
          name: i.displayName,
          quantity: ItemQuantity(
            i.quantity,
            unit: i.unit,
            unitLabel: itemUnitLabel(i),
          ),
          modifiers: itemModifierLabels(i),
          note: i.note,
          seat: i.seatNo,
          // P6-55: the brand the line was sold under (a short code on the paper ticket)
          brandCode: i.brand?.code,
          // P6-31: a combo's parts: the ones this station cooks ([partsOf])
          parts: <String>[
            for (final PosComboPart p
                in partsOf?.call(i) ?? i.comboParts ?? const <PosComboPart>[])
              p.label.isNotEmpty ? p.label : p.name,
          ],
        ),
    ],
  );
}

/// Chop etilmagan sex markalari (kassa bo'yicha bitta): banner shu ro'yxatni ko'rsatadi, "Qayta urinish" navbatni
/// davom ettiradi, chiqqan marka ro'yxatdan o'zi tushadi.
class KitchenPrintIssues extends ChangeNotifier {
  KitchenPrintIssues._();

  static final Expando<KitchenPrintIssues> _byPrinting =
      Expando<KitchenPrintIssues>();

  static KitchenPrintIssues of(CashierPrinting printing) =>
      _byPrinting[printing] ??= KitchenPrintIssues._();

  static final Expando<KitchenPrintIssues> _receiptsByPrinting =
      Expando<KitchenPrintIssues>();

  /// Chek printeriga ketgan hujjatlar (sotuv, qaytarish, schyot, hisobot): qog'oz tugasa yoki printer javob bermasa
  /// ish ekranlarida banner ko'rinadi (sotuv cheki "jim" yo'qolmasin).
  static KitchenPrintIssues receiptsOf(CashierPrinting printing) =>
      _receiptsByPrinting[printing] ??= KitchenPrintIssues._();

  static final Expando<KitchenPrintIssues> _labelsByPrinting =
      Expando<KitchenPrintIssues>();

  /// P6-32: stiker printeriga ketgan yorliqlar (stakan stikeri, paket yorlig'i): to'lovni to'xtatmaydi, chiqmasa
  /// ish ekranlarida "Stiker chop etilmadi" banneri.
  static KitchenPrintIssues labelsOf(CashierPrinting printing) =>
      _labelsByPrinting[printing] ??= KitchenPrintIssues._();

  final Map<String, PrintJob> _failed = <String, PrintJob>{};
  final Set<String> _watched = <String>{};
  final List<String> _renderErrors = <String>[];
  static const int _keepRenderErrors = 20;
  PrintQueue? _queue;
  StreamSubscription<PrintJob>? _sub;

  List<PrintJob> get failed => _failed.values.toList();
  List<String> get renderErrors => List<String>.unmodifiable(_renderErrors);
  bool get isEmpty => _failed.isEmpty && _renderErrors.isEmpty;

  void watch(PrintQueue queue, PrintJob job) {
    if (!identical(_queue, queue)) {
      unawaited(_sub?.cancel());
      _queue = queue;
      _sub = queue.jobUpdates.listen(_onJob);
    }
    _watched.add(job.id);
    _onJob(job);
  }

  void _onJob(PrintJob job) {
    if (!_watched.contains(job.id)) return;
    final bool changed;
    if (job.status == PrintJobStatus.failed) {
      changed = !_failed.containsKey(job.id);
      _failed[job.id] = job;
    } else if (job.dropped) {
      // Audit F8: the printer's queue was full and this one was taken out unprinted: said in the banner
      _failed.remove(job.id);
      _watched.remove(job.id);
      _renderErrors.add(
        "${job.title.isEmpty ? 'Hujjat' : job.title}: chop etish navbati to'lgani uchun tashlandi. Printerni "
        'tekshiring.',
      );
      if (_renderErrors.length > _keepRenderErrors) {
        _renderErrors.removeRange(0, _renderErrors.length - _keepRenderErrors);
      }
      changed = true;
    } else {
      changed = _failed.remove(job.id) != null;
      if (job.status.isFinal) _watched.remove(job.id);
    }
    if (changed) notifyListeners();
  }

  void reportRender(String station, String error) {
    _renderErrors.add('$station: $error');
    notifyListeners();
  }

  /// Hamma xato markalarni qayta yuborish.
  void retryAll() {
    final PrintQueue? q = _queue;
    if (q != null) {
      for (final String id in _failed.keys.toList()) {
        q.retry(id);
      }
    }
    _renderErrors.clear();
    notifyListeners();
  }

  /// Bannerni yopish: xato markalar bekor qilinadi (oshxonaga og'zaki aytildi).
  void dismissAll() {
    final PrintQueue? q = _queue;
    if (q != null) {
      for (final String id in _failed.keys.toList()) {
        q.cancel(id);
      }
    }
    _failed.clear();
    _renderErrors.clear();
    notifyListeners();
  }
}

/// "Oshxona cheki chop etilmadi" banneri: sotuvni to'xtatmaydi, "Qayta urinish" va "Yopish" bilan.
class KitchenPrintBanner extends StatelessWidget {
  const KitchenPrintBanner({
    super.key,
    required this.issues,
    this.title = 'Oshxona cheki chop etilmadi',
  });

  final KitchenPrintIssues issues;

  /// Sarlavha (soni qavsda qo'shiladi).
  final String title;

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: issues,
    builder: (BuildContext context, _) {
      if (issues.isEmpty) return const SizedBox.shrink();
      final RzColors c = context.rz;
      final List<String> lines = <String>[
        for (final PrintJob j in issues.failed)
          '${j.title}${j.lastError == null ? '' : ' — ${j.lastError}'}',
        ...issues.renderErrors,
      ];
      return Semantics(
        liveRegion: true,
        child: Material(
          color: Color.alphaBlend(c.warningSoft, c.surface),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
            child: Row(
              children: <Widget>[
                Icon(Icons.print_disabled_outlined, color: c.warningSoftFg),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: <Widget>[
                      Text(
                        '$title (${lines.length})',
                        style: RzType.headline.copyWith(color: c.warningSoftFg),
                      ),
                      for (final String l in lines.take(3))
                        Text(
                          l,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: RzType.footnote.copyWith(color: c.fg),
                        ),
                    ],
                  ),
                ),
                RzButton(
                  label: 'Qayta urinish',
                  icon: Icons.refresh,
                  variant: RzButtonVariant.secondary,
                  onPressed: issues.retryAll,
                ),
                const SizedBox(width: 4),
                RzButton(
                  label: 'Yopish',
                  variant: RzButtonVariant.ghost,
                  onPressed: issues.dismissAll,
                ),
              ],
            ),
          ),
        ),
      );
    },
  );
}
