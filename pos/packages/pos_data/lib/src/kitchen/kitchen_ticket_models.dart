import '../json.dart';
import '../orders/order_models.dart';

/// Marka nima deydi (server: `KitchenTicketKind`).
enum KitchenTicketKind {
  /// Pishiriladigan taomlar.
  sent('sent'),

  /// "O'CHIRILDI".
  voided('void'),

  /// "STOL O'ZGARDI" yoki "KO'CHIRILDI" ([KitchenTicketRequest.dishMoved]); [KitchenTicketRequest.note] — oldingi joy.
  moved('moved');

  const KitchenTicketKind(this.wire);

  final String wire;

  /// Noma'lum tur (yangiroq server): `null` — kassa uni chiqarmaydi.
  static KitchenTicketKind? fromWire(String? value) {
    for (final KitchenTicketKind k in values) {
      if (k.wire == value) return k;
    }
    return null;
  }
}

/// L sharh 2 #1: hech bir kassa o'zi chiqarmagan oshxona markasi (ofitsiant telefoni, onlayn buyurtma, vaqtiga
/// rejalangan buyurtma, boshqa joydan o'chirilgan taom yoki ko'chirilgan stol): bitta sexga bitta marka. Tarkibi
/// so'rov o'qilgan paytdagi holat ([order], [itemIds]).
class KitchenTicketRequest {
  const KitchenTicketRequest({
    required this.requestId,
    required this.kind,
    required this.order,
    required this.itemIds,
    required this.requestedAt,
    this.stationId,
    this.targetDevice,
    this.targetName,
    this.takenDevice,
    this.takenName,
    this.sourceKey,
    this.note,
    this.orderLabel,
    this.orderNote,
  });

  /// `null` — noma'lum tur (yangiroq server).
  static KitchenTicketRequest? tryParse(PosJson j) {
    final KitchenTicketKind? kind = KitchenTicketKind.fromWire(
      j.strOrNull('kind'),
    );
    if (kind == null) return null;
    return KitchenTicketRequest(
      requestId: j.str('request_id'),
      kind: kind,
      order: PosOrder.fromJson(j.obj('order')),
      itemIds: <int>{
        for (final Object? id
            in (j.map['item_ids'] as List<Object?>?) ?? const <Object?>[])
          if (id is num) id.toInt(),
      },
      requestedAt: j.date('requested_at'),
      stationId: j.intOrNull('station_id'),
      targetDevice: j.strOrNull('target_device'),
      targetName: j.strOrNull('target_name'),
      takenDevice: j.strOrNull('taken_device'),
      takenName: j.strOrNull('taken_name'),
      sourceKey: j.strOrNull('source_key'),
      note: j.strOrNull('note'),
      orderLabel: j.strOrNull('order_label'),
      orderNote: j.strOrNull('order_note'),
    );
  }

  final String requestId;
  final KitchenTicketKind kind;
  final PosOrder order;

  /// Buyurtmaning shu markadagi qatorlari.
  final Set<int> itemIds;
  final DateTime requestedAt;

  /// Sex; `null` — umumiy oshxona printeri.
  final int? stationId;

  /// Kimdan kutilmoqda (printeri bor yoki "chop etuvchi" kassa).
  final String? targetDevice;
  final String? targetName;

  /// Kim olgan (server: oxirgi `claim`); qog'ozga chiqqani noma'lum. Hech kim olmagan yoki eski server — `null`.
  final String? takenDevice;
  final String? takenName;

  /// LAN orqali kelgan amalning `op_id` si: markaz kassa uni o'zi chiqarganini shundan biladi.
  final String? sourceKey;

  /// [KitchenTicketKind.moved]: taom kimga atalgan edi; [KitchenTicketKind.voided]: sabab, qatorlar aytmasa.
  final String? note;

  /// Onlayn buyurtma: "Onlayn, olib ketish".
  final String? orderLabel;

  /// Onlayn buyurtmada mijoz yozgan izoh.
  final String? orderNote;

  List<PosOrderItem> get items => <PosOrderItem>[
    for (final PosOrderItem i in order.items)
      if (itemIds.contains(i.id)) i,
  ];

  /// [KitchenTicketKind.moved]: butun stol emas, taomning o'zi boshqa stoldan kelgan (qatorning `moved_from` i bor).
  bool get dishMoved {
    final List<PosOrderItem> lines = items;
    return kind == KitchenTicketKind.moved &&
        lines.isNotEmpty &&
        lines.every((PosOrderItem i) => i.movedFrom != null);
  }
}

/// `GET /pos/kitchen-tickets`: [requests] — shu kassa hozir chiqaradi; [missed] — o'zi chiqmagan (20 daqiqadan eski
/// yoki printeri ulangan kassa javob bermayapti): kassirga ko'rsatiladi.
class KitchenTicketInbox {
  const KitchenTicketInbox({
    this.requests = const <KitchenTicketRequest>[],
    this.missed = const <KitchenTicketRequest>[],
    this.full = false,
  });

  factory KitchenTicketInbox.fromJson(PosJson j) {
    List<KitchenTicketRequest> list(String key) => <KitchenTicketRequest>[
      for (final Object? e
          in (j.map[key] as List<Object?>?) ?? const <Object?>[])
        if (e is Map)
          ?KitchenTicketRequest.tryParse(PosJson(e.cast<String, Object?>())),
    ];
    final List<KitchenTicketRequest> requests = list('requests');
    final List<KitchenTicketRequest> missed = list('missed');
    return KitchenTicketInbox(
      requests: requests,
      missed: missed,
      full: requests.length >= limit || missed.length >= limit,
    );
  }

  /// Serverdagi eng ko'p qatorlar soni (`KitchenTicketInbox::LIMIT`).
  static const int limit = 20;

  final List<KitchenTicketRequest> requests;
  final List<KitchenTicketRequest> missed;

  /// Ro'yxat to'la: undan tashqarida qolgani ham bo'lishi mumkin.
  final bool full;
}

/// Sexning taomlari qayerda chiqadi (`kitchen_output`): ekran, printer, ikkalasi yoki hech biri.
class PosStationOutput {
  const PosStationOutput({
    this.stationId,
    this.name,
    this.screen = false,
    this.printer,
    this.printerId,
    this.tillUuid,
    this.tillName,
  });

  factory PosStationOutput.fromJson(PosJson j) {
    final Object? till = j.map['till'];
    return PosStationOutput(
      stationId: j.intOrNull('station_id'),
      name: j.strOrNull('name'),
      screen: j.map['screen'] == true,
      printer: j.strOrNull('printer'),
      printerId: j.intOrNull('printer_id'),
      tillUuid: till is Map ? till['uuid'] as String? : null,
      tillName: till is Map ? till['name'] as String? : null,
    );
  }

  /// `null` — sexsiz taomlar.
  final int? stationId;
  final String? name;

  /// Oshxona ekrani (KDS) ulangan va bu sexni ko'rsatadi.
  final bool screen;

  /// Printer nomi va unga chiqaradigan kassa.
  final String? printer;

  /// Shu printerning bootstrapdagi id'si (eski server aytmaydi).
  final int? printerId;
  final String? tillUuid;
  final String? tillName;

  /// Marka chiqadimi: printer ham, unga chiqaradigan kassa ham bor.
  bool get paper => printer != null && tillUuid != null;

  /// Bu sex buyurtmani hech qayerdan ko'rmaydi.
  bool get silent => !screen && !paper;

  String get label => name ?? 'Oshxona';
}
