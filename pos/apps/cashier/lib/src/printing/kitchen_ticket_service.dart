import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_hardware/pos_hardware.dart';

import '../features/order/kitchen_tickets.dart';
import 'printing_service.dart';

/// L sharh 2 #1 (docs/POS_SPEC.md 2.8, 2.11): hech bir kassa o'zi chiqarmagan oshxona markalari — ofitsiant telefonidan
/// yuborilgan taom, qayerda qabul qilinganidan qat'i nazar onlayn buyurtma, vaqti kelgan buyurtma, boshqa joydan
/// o'chirilgan taom va ko'chirilgan stol. Server ularni saqlaydi, kassa [catchUp] bilan oladi va bir marta chiqaradi:
///
/// * avval olinadi (`claim`; server javob bermasa chiqmaydi, keyingi o'qishda yana so'raladi), hozirgi tarkibi bilan;
/// * qog'ozga chiqqach tasdiqlanadi (`printed`). Chiqqani diskda ham yoziladi: tasdiq yetib bormagan yoki kassa qayta
///   ishga tushgan bo'lsa, marka ikkinchi marta chiqmaydi;
/// * printer chiqarmasa — oddiy marka kabi "Oshxona cheki chop etilmadi" banneri ([KitchenPrintIssues]) va "Qayta urinish";
/// * o'zi chiqmagani [missed] da: 20 daqiqadan eski (kassa o'chiq turgan), chiqaradigan kassa javob bermayapti (olmadi
///   yoki olib, chiqdi demadi) yoki shu kassadagi printerni ishlatib bo'lmaydi. Kassir "Chiqarish" yoki "Yopish"ni bosadi.
///
/// Hech qachon sotuv, to'lov yoki yopishni to'xtatmaydi. Xodim kirmagan (qulflangan) kassa ham chiqaradi.
class KitchenTicketService extends ChangeNotifier {
  KitchenTicketService({
    required this.data,
    required this.tickets,
    this.printedOnLan,
    this.onPaper,
  });

  final PosData data;
  final KitchenTickets tickets;

  /// Markaz kassa LAN orqali kelgan amal markasini internetsiz o'zi chiqarganmi (`source_key`, sex).
  final bool Function(String opId, int? stationId)? printedOnLan;

  /// LR sharhi C5: shu marka qog'ozda (`source_key`, sex): ofitsiant javobsiz qolgan so'rovini LAN orqali qayta
  /// yuborsa, markaz kassa uni yana chiqarmaydi.
  final void Function(String key, int? stationId)? onPaper;

  CashierPrinting get _printing => tickets.printing;
  PrintQueue get _queue => _printing.printers.queue;

  /// Chiqqan markalar id'lari (kassa navbati hujjati).
  static const String docKey = 'kitchen.tickets_printed';
  static const int _keep = 200;

  /// Printerga ketgan, hali qog'ozga chiqmagan: so'rov id'si → hujjatlari.
  final Map<String, List<PrintJob>> _inFlight = <String, List<PrintJob>>{};
  final Set<String> _memory = <String>{};

  /// Which request of the waiter's a ticket in flight came from: `source_key` and the station.
  final Map<String, (String, int?)> _keys = <String, (String, int?)>{};

  /// Could not be drawn (the image mode failed): the cashier tries again by hand, not the poll every minute.
  final Set<String> _undrawn = <String>{};
  List<KitchenTicketRequest> _missed = const <KitchenTicketRequest>[];
  StreamSubscription<PrintJob>? _jobs;
  Future<void>? _reading;
  bool _again = false;
  bool _disposed = false;

  /// O'zi chiqmagan markalar (banner).
  List<KitchenTicketRequest> get missed => _missed;

  /// Shu markani bu kassadan chiqarsa bo'ladimi.
  bool canPrint(KitchenTicketRequest r) =>
      _printing.kitchenPrinterFor(r.stationId) != null;

  /// Serverdagi ro'yxat (ishga tushganda, qayta ulanganda, qulfdan ochilganda, hodisada va har daqiqada). Xato bermaydi;
  /// bir vaqtda bittasi ishlaydi.
  Future<void> catchUp() {
    final Future<void>? running = _reading;
    if (running != null) {
      _again = true;
      return running;
    }
    return _reading = _catchUp().whenComplete(() => _reading = null);
  }

  Future<void> _catchUp() async {
    do {
      _again = false;
      final KitchenTicketInbox? inbox;
      try {
        inbox = await data.kitchenTickets.pending();
      } on Object {
        // No answer: the next reconnect or poll reads it again
        return;
      }
      if (inbox == null || _disposed) return;
      _forgetGone(inbox);
      final List<KitchenTicketRequest> missed = <KitchenTicketRequest>[
        for (final KitchenTicketRequest r in inbox.missed)
          if (!_inFlight.containsKey(r.requestId) && !await _confirmed(r)) r,
      ];
      for (final KitchenTicketRequest r in inbox.requests) {
        if (_disposed) return;
        if (_inFlight.containsKey(r.requestId) || await _confirmed(r)) continue;
        if (!canPrint(r) || _undrawn.contains(r.requestId)) {
          // The server's printer is one this device cannot use (Bluetooth on Windows, no address): never silent
          missed.add(r);
          continue;
        }
        try {
          await _take(r);
        } on Object {
          // One ticket never stops the others
        }
        if (_undrawn.contains(r.requestId)) missed.add(r);
      }
      _show(missed);
    } while (_again && !_disposed);
  }

  /// "Chiqarish" ([missed]). `null` — chiqdi; aks holda kassirga aytiladigan sabab.
  Future<String?> printMissed(KitchenTicketRequest r) async {
    if (!canPrint(r)) return "Bu kassada shu sexning printeri yo'q.";
    if (_inFlight.containsKey(r.requestId)) return null;
    try {
      _undrawn.remove(r.requestId);
      final bool taken = await _take(r, byHand: true);
      if (!_undrawn.contains(r.requestId)) _show(_without(r));
      return taken
          ? null
          : "Oshxona cheki endi kerak emas yoki uni boshqa kassa chiqardi.";
    } on PosException catch (e) {
      return e.message;
    }
  }

  /// "Yopish": chiqarilmaydi, kassir oshxonaga o'zi aytdi.
  Future<String?> dismissMissed(KitchenTicketRequest r) async {
    try {
      await data.kitchenTickets.dismiss(r.requestId);
    } on PosException catch (e) {
      return e.message;
    }
    _show(_without(r));
    return null;
  }

  Future<bool> _take(KitchenTicketRequest r, {bool byHand = false}) async {
    final KitchenTicketRequest? ticket = await data.kitchenTickets.claim(
      r.requestId,
      takeOver: byHand,
    );
    if (ticket == null || ticket.items.isEmpty) return false;
    _jobs ??= _queue.jobUpdates.listen(_onJob);
    final List<PrintJob> jobs = await tickets.printRequest(ticket);
    if (jobs.isEmpty) {
      // (the ticket banner says why)
      _undrawn.add(r.requestId);
      _show(<KitchenTicketRequest>[..._without(r), ticket]);
      return true;
    }
    _inFlight[r.requestId] = jobs;
    final String? key = ticket.sourceKey;
    if (key != null && ticket.kind == KitchenTicketKind.sent) {
      _keys[r.requestId] = (key, ticket.stationId);
    }
    jobs.forEach(_onJob);
    return true;
  }

  void _onJob(PrintJob job) {
    for (final MapEntry<String, List<PrintJob>> e in _inFlight.entries) {
      if (!e.value.any((PrintJob j) => j.id == job.id)) continue;
      if (e.value.every((PrintJob j) => j.status == PrintJobStatus.done)) {
        _inFlight.remove(e.key);
        unawaited(_done(e.key));
      } else if (e.value.every((PrintJob j) => j.status.isFinal)) {
        _inFlight.remove(e.key);
        // "Yopish" in the ticket banner: the kitchen was told. One dropped from a full queue is asked for again
        if (!e.value.any((PrintJob j) => j.dropped)) {
          unawaited(_quietly(() => data.kitchenTickets.dismiss(e.key)));
        }
      }
      return;
    }
  }

  Future<void> _done(String requestId) async {
    _memory.add(requestId);
    if (_keys.remove(requestId) case (final String key, final int? station)) {
      onPaper?.call(key, station);
    }
    final PosOffline? offline = data.offline;
    if (offline != null) {
      final List<String> ids = _printedIds()..add(requestId);
      if (ids.length > _keep) ids.removeRange(0, ids.length - _keep);
      await _quietly(() => offline.store.putDoc(docKey, ids));
    }
    await _quietly(() => data.kitchenTickets.printed(requestId));
  }

  /// On paper already (this till printed it and the confirmation was lost, or the hub printed it over the LAN): said to
  /// the server again, nothing printed.
  Future<bool> _confirmed(KitchenTicketRequest r) async {
    final String? key = r.sourceKey;
    final bool printed =
        _memory.contains(r.requestId) ||
        _printedIds().contains(r.requestId) ||
        (r.kind == KitchenTicketKind.sent &&
            key != null &&
            (printedOnLan?.call(key, r.stationId) ?? false));
    if (printed) {
      _memory.add(r.requestId);
      await _quietly(() => data.kitchenTickets.printed(r.requestId));
    }
    return printed;
  }

  /// A ticket still waiting for the printer (no paper) whose request is no longer on the server's list: another till
  /// printed it, the order was cancelled or its food served, or it is hours old: it does not come out any more. Nor does
  /// one that another till has taken over from this one.
  void _forgetGone(KitchenTicketInbox inbox) {
    if (inbox.full) return;
    final String? own = tickets.bootstrap()?.device?.uuid;
    final Set<String> known = <String>{
      for (final KitchenTicketRequest r in inbox.requests) r.requestId,
      for (final KitchenTicketRequest r in inbox.missed)
        if (own == null || r.takenDevice == null || r.takenDevice == own)
          r.requestId,
    };
    for (final String id in _inFlight.keys.toList()) {
      if (known.contains(id)) continue;
      final List<PrintJob> jobs = _inFlight[id]!;
      // Partly on paper already: let it finish
      if (jobs.any((PrintJob j) => j.status == PrintJobStatus.done)) continue;
      _inFlight.remove(id);
      for (final PrintJob j in jobs) {
        _queue.cancel(j.id);
      }
    }
  }

  List<String> _printedIds() {
    final Object? value = data.offline?.store.doc(docKey)?.value;
    return <String>[
      if (value is List)
        for (final Object? e in value)
          if (e is String) e,
    ];
  }

  List<KitchenTicketRequest> _without(KitchenTicketRequest r) =>
      <KitchenTicketRequest>[
        for (final KitchenTicketRequest m in _missed)
          if (m.requestId != r.requestId) m,
      ];

  void _show(List<KitchenTicketRequest> next) {
    if (_disposed) return;
    final bool same = listEquals(
      <String>[for (final KitchenTicketRequest r in _missed) r.requestId],
      <String>[for (final KitchenTicketRequest r in next) r.requestId],
    );
    _missed = List<KitchenTicketRequest>.unmodifiable(next);
    if (!same) notifyListeners();
  }

  static Future<void> _quietly(Future<Object?> Function() work) async {
    try {
      await work();
    } on Object {
      // The next read finds it again
    }
  }

  @override
  void dispose() {
    _disposed = true;
    unawaited(_jobs?.cancel());
    super.dispose();
  }
}
