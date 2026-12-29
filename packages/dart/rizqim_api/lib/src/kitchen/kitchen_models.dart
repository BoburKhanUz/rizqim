/// Oshxona chiptasi (`GET /v1/staff/kitchen/tickets`, docs/API.md 9.1). Yaratilgan `Data80`/`Data83` modellari
/// ustidagi barqaror, qo'lda yozilgan ko'rinish: yaratilgan nomlar spetsifikatsiya bilan o'zgarishi mumkin, ilovalar
/// shu sinflarga tayanadi.
library;

/// Qatorning oshxonadagi holati (`order_items.kitchen_status`). POS bosqichida yangi qiymatlar qo'shiladi
/// (`sent`, `served`, `void`), shuning uchun satr sifatida saqlanadi.
abstract final class KitchenLineStatus {
  static const String pending = 'pending';
  static const String ready = 'ready';

  /// POS qatori oshxonaga yuborildi (docs/API.md, P3-12).
  static const String sent = 'sent';

  /// POS qatori mehmonga berildi (ofitsiant belgilaydi; oshxona faqat ko'rsatadi).
  static const String served = 'served';

  /// POS qatori o'chirildi ("O'CHIRILDI").
  static const String voided = 'void';
}

/// Taomga qo'shilgan modifikator ("Qo'shimcha: pishloq").
class KitchenModifier {
  const KitchenModifier({
    required this.name,
    this.groupName,
    this.quantity = 1,
  });

  factory KitchenModifier.fromJson(Map<String, Object?> json) =>
      KitchenModifier(
        name: '${json['name'] ?? ''}',
        groupName: json['group_name'] as String?,
        quantity: (json['quantity'] as num?)?.toInt() ?? 1,
      );

  final String name;
  final String? groupName;
  final int quantity;

  /// "pishloq" yoki "pishloq ×2".
  String get label => quantity > 1 ? '$name ×$quantity' : name;
}

/// P6-31: kombo qismi qatorining konteksti — qaysi kombodan ("Lavash kombo ×2"). Kombo qatorining o'zi oshxonaga
/// chiqmaydi: har qism o'z sexiga ketadi, kombo nomi shu yerda.
class KitchenCombo {
  const KitchenCombo({required this.itemId, this.name, this.quantity});

  factory KitchenCombo.fromJson(Map<String, Object?> json) => KitchenCombo(
    itemId: (json['item_id'] as num?)?.toInt() ?? 0,
    name: json['name'] as String?,
    quantity: json['quantity'] as num?,
  );

  /// Kombo qatorining id si: bir kombo qismlarini guruhlash uchun.
  final int itemId;
  final String? name;
  final num? quantity;

  /// "Lavash kombo" yoki "Lavash kombo ×2".
  String get label {
    final String n = (name ?? '').trim().isEmpty ? 'Kombo' : name!.trim();
    final num q = quantity ?? 1;
    return q > 1 ? '$n ×$q' : n;
  }
}

/// P6-55 (`multi_brand`): qator sotilgan brend (chipta va yorliqdagi belgi: qisqa kod va rang). Brendsiz (asosiy
/// brend) qatorda yo'q.
class KitchenBrand {
  const KitchenBrand({
    required this.id,
    required this.name,
    required this.code,
    required this.color,
  });

  factory KitchenBrand.fromJson(Map<String, Object?> json) => KitchenBrand(
    id: (json['id'] as num?)?.toInt() ?? 0,
    name: '${json['name'] ?? ''}',
    code: '${json['code'] ?? ''}',
    color: (json['color'] as String?) ?? '#64748B',
  );

  static KitchenBrand? maybe(Object? json) =>
      json is Map ? KitchenBrand.fromJson(json.cast<String, Object?>()) : null;

  final int id;
  final String name;

  /// Qisqa kod ("BB"): chiptada katta harflar bilan.
  final String code;

  /// `#RRGGBB`.
  final String color;

  /// Rang ARGB butun son sifatida (`Color(argb)` uchun); noto'g'ri qiymatda kulrang.
  int get argb {
    final String hex = color.startsWith('#') ? color.substring(1) : color;
    final int? rgb = hex.length == 6 ? int.tryParse(hex, radix: 16) : null;
    return 0xFF000000 | (rgb ?? 0x64748B);
  }
}

/// P6-33: chiptadagi bitta sexning yig'ishdagi holati.
class KitchenAssemblyStation {
  const KitchenAssemblyStation({
    required this.name,
    required this.itemsTotal,
    required this.itemsReady,
    required this.done,
    this.stationId,
    this.kind,
  });

  factory KitchenAssemblyStation.fromJson(Map<String, Object?> json) =>
      KitchenAssemblyStation(
        stationId: (json['station_id'] as num?)?.toInt(),
        name: '${json['name'] ?? ''}',
        kind: json['kind'] as String?,
        itemsTotal: (json['items_total'] as num?)?.toInt() ?? 0,
        itemsReady: (json['items_ready'] as num?)?.toInt() ?? 0,
        done: json['done'] == true,
      );

  /// `null` — sexsiz qatorlar ("Umumiy").
  final int? stationId;
  final String name;

  /// [StationKind] qiymati; sexsiz bo'lsa `null`.
  final String? kind;
  final int itemsTotal;
  final int itemsReady;
  final bool done;
}

/// P6-33 (`kds_expo`): ko'p sexli buyurtmaning yig'ish ko'rinishi (chiptaning `assembly` maydoni; yig'ishdan
/// o'tmaydigan buyurtmada chiptada `null`).
class KitchenAssembly {
  const KitchenAssembly({
    required this.stationId,
    required this.waiting,
    this.assembledAt,
    this.stations = const <KitchenAssemblyStation>[],
  });

  factory KitchenAssembly.fromJson(Map<String, Object?> json) =>
      KitchenAssembly(
        stationId: (json['station_id'] as num?)?.toInt() ?? 0,
        waiting: json['waiting'] == true,
        assembledAt: _date(json['assembled_at']),
        stations: _list(json['stations'], KitchenAssemblyStation.fromJson),
      );

  /// Filialning faol `expo` sexi.
  final int stationId;

  /// Hamma sex tayyor, yig'ishni kutmoqda: "Yig'ildi" tugmasi shunda yoqiladi.
  final bool waiting;
  final DateTime? assembledAt;
  final List<KitchenAssemblyStation> stations;

  bool get isAssembled => assembledAt != null;

  /// Hamma sex tayyor (server `waiting` ni tayyor buyurtmada o'chiradi, shuning uchun sexlardan ham o'qiladi).
  bool get allStationsDone =>
      stations.isNotEmpty && stations.every((s) => s.done);
}

/// Chiptadagi bitta taom qatori.
class KitchenLine {
  const KitchenLine({
    required this.id,
    required this.productName,
    required this.quantityLabel,
    required this.status,
    this.variantName,
    this.quantity = 1,
    this.unit = 'pcs',
    this.modifiers = const <KitchenModifier>[],
    this.readyAt,
    this.roundNo,
    this.fireMode,
    this.stationId,
    this.sentAt,
    this.dueAt,
    this.seatNo,
    this.note,
    this.voidedAt,
    this.voidReason,
    this.productId,
    this.categoryId,
    this.courseNo,
    this.weightStatus,
    this.waitMinutes,
    this.targetSeconds,
    this.late = false,
    this.combo,
    this.brand,
    this.movedFrom,
    this.splitFromId,
  });

  factory KitchenLine.fromJson(Map<String, Object?> json) => KitchenLine(
    id: (json['id']! as num).toInt(),
    productName: '${json['product_name'] ?? ''}',
    variantName: json['variant_name'] as String?,
    quantity: (json['quantity'] as num?) ?? 1,
    unit: (json['unit'] as String?) ?? 'pcs',
    quantityLabel: '${json['quantity_label'] ?? json['quantity'] ?? ''}',
    modifiers: _list(json['modifiers'], KitchenModifier.fromJson),
    status: (json['kitchen_status'] as String?) ?? KitchenLineStatus.pending,
    readyAt: _date(json['ready_at']),
    roundNo: (json['round_no'] as num?)?.toInt(),
    fireMode: json['fire_mode'] as String?,
    stationId: (json['station_id'] as num?)?.toInt(),
    sentAt: _date(json['sent_at']),
    dueAt: _date(json['due_at']),
    seatNo: (json['seat_no'] as num?)?.toInt(),
    note: json['note'] as String?,
    voidedAt: _date(json['voided_at']),
    voidReason: json['void_reason'] as String?,
    productId: (json['product_id'] as num?)?.toInt(),
    categoryId: (json['category_id'] as num?)?.toInt(),
    courseNo: (json['course_no'] as num?)?.toInt(),
    weightStatus: json['weight_status'] as String?,
    waitMinutes: (json['wait_minutes'] as num?)?.toInt(),
    targetSeconds: (json['target_seconds'] as num?)?.toInt(),
    late: json['late'] == true,
    combo: json['combo'] is Map
        ? KitchenCombo.fromJson(
            (json['combo']! as Map<Object?, Object?>).cast<String, Object?>(),
          )
        : null,
    brand: KitchenBrand.maybe(json['brand']),
    movedFrom: json['moved_from'] as String?,
    splitFromId: (json['split_from_id'] as num?)?.toInt(),
  );

  final int id;

  /// Review L (LH 7): taom qaysi joydan ko'chirilgan ("Stol 5"); ko'chirilmagan bo'lsa `null`.
  final String? movedFrom;

  /// Bir qismi ko'chirilganda ajralgan yangi qator: qaysi qatordan. Oshpaz uni allaqachon ko'rgan: yangi emas.
  final int? splitFromId;
  final String productName;
  final String? variantName;

  /// Donali taomda butun son, kg/l da kasr.
  final num quantity;

  /// `pcs`, `kg`, `l` ...
  final String unit;

  /// Server yozgan miqdor: `"2"`, `"1.5 kg"`. Ekranda shu ko'rsatiladi.
  final String quantityLabel;
  final List<KitchenModifier> modifiers;

  /// [KitchenLineStatus] qiymatlaridan biri (yoki backend qo'shgan yangisi).
  final String status;
  final DateTime? readyAt;

  /// POS qatorining qo'shimcha maydonlari (P3-12); onlayn qatorda hammasi `null`.
  final int? roundNo;

  /// `now` yoki `hold`; onlayn qatorda `null`.
  final String? fireMode;
  final int? stationId;
  final DateTime? sentAt;

  /// Oldindan buyurtma: taom shu vaqtga pishib bo'lishi kerak.
  final DateTime? dueAt;
  final int? seatNo;

  /// Ofitsiant izohi ("achchiq", "piyozsiz").
  final String? note;
  final DateTime? voidedAt;
  final String? voidReason;

  /// Taom va uning kategoriyasi (POS qatori, server bersa): sexsiz ushlab turilgan qatorning sexini filial
  /// yo'naltirishlaridan ([KitchenStationRoutes]) topish uchun.
  final int? productId;
  final int? categoryId;

  /// P6-21: qator kursi ("2-kurs"); kurssiz buyurtmada `null`.
  final int? courseNo;

  /// P6-25: "og'irlikni keyin kiritish" qatori: `awaiting` (og'irlik hali kiritilmagan, miqdor taxminiy) yoki
  /// `weighed`; oddiy qatorda `null`.
  final String? weightStatus;

  /// P6-25: taom mangalda qancha pishadi (daqiqa), mahsulotda belgilangan bo'lsa.
  final int? waitMinutes;

  /// P6-33: qatorning vaqt maqsadi (soniya; taomniki, bo'lmasa sexniki); `null` — maqsad yo'q, qator kechikmaydi.
  final int? targetSeconds;

  /// P6-33: server hisobi: pishayotgan qatorda `hozir − boshlangan > maqsad`, tayyor qatorda `ready_at − boshlangan >
  /// maqsad`. Ekran pishayotgan qator uchun uni o'z soati bilan ham tekshiradi (so'rovlar orasida).
  final bool late;

  /// P6-31: kombo qismi bo'lsa, qaysi kombodan; oddiy qatorda `null`.
  final KitchenCombo? combo;

  /// P6-55: qator brendi (asosiy brendda `null`).
  final KitchenBrand? brand;

  /// Og'irligi hali tortilmagan qator (oshxona "og'irlik kutilmoqda" deb ko'rsatadi).
  bool get awaitingWeight => weightStatus == 'awaiting';

  bool get isReady => status == KitchenLineStatus.ready;

  bool get isServed => status == KitchenLineStatus.served;

  /// O'chirilgan qator ("O'CHIRILDI").
  bool get isVoid => status == KitchenLineStatus.voided;

  /// Oshxona ishini tugatgan: tayyor yoki mehmonga berilgan.
  bool get isDone => isReady || isServed;

  /// POS qatori (onlayn qatorda `fire_mode` yo'q).
  bool get isPos => fireMode != null;

  /// Hali oshxonaga yuborilmagan, ushlab turilgan qator (oldindan buyurtma navbati). Vaqti ([dueAt]) bo'lsa uni
  /// oshxona oldindan "tayyor" deya oladi (P3-26: tayyor — yuborilgan ham hisoblanadi), vaqtsizini — yo'q.
  bool get isHeld => fireMode == 'hold' && sentAt == null && !isVoid;

  /// "Tayyor" deb belgilash mumkin: pishayotgan qator yoki vaqti belgilangan oldindan buyurtma (P3-26).
  bool get canBeReady => !isDone && !isVoid && (!isHeld || dueAt != null);

  /// Donali taom (`piece`; eski/soxta qiymat `pcs`).
  bool get isPiece => unit == 'pcs' || unit == 'piece';

  /// "Osh (katta)" yoki "Osh".
  String get title {
    final String? variant = variantName?.trim();
    return variant == null || variant.isEmpty
        ? productName
        : '$productName ($variant)';
  }

  KitchenLine copyWith({
    String? status,
    DateTime? readyAt,
    DateTime? voidedAt,
    String? voidReason,
    int? stationId,
    int? productId,
    int? categoryId,
    int? courseNo,
    String? weightStatus,
    int? waitMinutes,
    int? targetSeconds,
    bool? late,
    KitchenCombo? combo,
    KitchenBrand? brand,
  }) => KitchenLine(
    id: id,
    productName: productName,
    variantName: variantName,
    quantity: quantity,
    unit: unit,
    quantityLabel: quantityLabel,
    modifiers: modifiers,
    status: status ?? this.status,
    readyAt: readyAt ?? this.readyAt,
    roundNo: roundNo,
    fireMode: fireMode,
    stationId: stationId ?? this.stationId,
    sentAt: sentAt,
    dueAt: dueAt,
    seatNo: seatNo,
    note: note,
    voidedAt: voidedAt ?? this.voidedAt,
    voidReason: voidReason ?? this.voidReason,
    productId: productId ?? this.productId,
    categoryId: categoryId ?? this.categoryId,
    courseNo: courseNo ?? this.courseNo,
    weightStatus: weightStatus ?? this.weightStatus,
    waitMinutes: waitMinutes ?? this.waitMinutes,
    targetSeconds: targetSeconds ?? this.targetSeconds,
    late: late ?? this.late,
    combo: combo ?? this.combo,
    brand: brand ?? this.brand,
    movedFrom: movedFrom,
    splitFromId: splitFromId,
  );
}

/// P6-34 / P6-39: keyinroq olib ketiladigan buyurtmaning vaqti (chiptaning `pickup` maydoni; vaqtsiz buyurtmada `null`).
/// Oshxona buyurtmani [kitchenFireAt] da oladi; server kutishni shu paytdan sanaydi (qabul qilingan paytdan emas).
class KitchenPickup {
  const KitchenPickup({
    required this.pickupAt,
    this.kitchenFireAt,
    this.kitchenFiredAt,
    this.waiting = false,
  });

  factory KitchenPickup.fromJson(Map<String, Object?> json) => KitchenPickup(
    pickupAt:
        _date(json['pickup_at']) ?? DateTime.fromMillisecondsSinceEpoch(0),
    kitchenFireAt: _date(json['kitchen_fire_at']),
    kitchenFiredAt: _date(json['kitchen_fired_at']),
    waiting: json['waiting'] == true,
  );

  /// Mijoz olib ketadigan vaqt.
  final DateTime pickupAt;

  /// Oshxona buyurtmani oladigan (olgan) vaqt: `pickup_at` − tayyorlash vaqti.
  final DateTime? kitchenFireAt;

  /// Buyurtma oshxonaga haqiqatan tushgan payt; `null` — hali tushmagan.
  final DateTime? kitchenFiredAt;

  /// Oshxona hali olmagan: chipta kutmoqda.
  final bool waiting;

  /// Oshxonaga tushgan.
  bool get isFired => kitchenFiredAt != null;
}

/// Bitta buyurtmaning oshxona chiptasi. Mijoz ma'lumoti va narxlar yo'q.
class KitchenTicket {
  const KitchenTicket({
    required this.uuid,
    required this.status,
    required this.type,
    required this.lines,
    required this.waitingSeconds,
    required this.receivedAt,
    this.shortCode,
    this.channel = '',
    this.branchId,
    this.hallRef,
    this.tableRef,
    this.guestsCount,
    this.notes,
    this.createdAt,
    this.acceptedAt,
    this.preparingAt,
    this.readyAt,
    this.canceledAt,
    this.queueNumber,
    this.pickupStatus,
    this.tableLabel,
    this.assembly,
    this.pickup,
    this.brands = const <KitchenBrand>[],
  });

  /// [receivedAt] — javob qurilmaga kelgan payt (qurilma soati bilan): kutish vaqti `waiting_seconds` dan shu paytdan
  /// boshlab sanaladi, shuning uchun planshet soati serverdan farq qilsa ham taymer to'g'ri.
  factory KitchenTicket.fromJson(
    Map<String, Object?> json, {
    required DateTime receivedAt,
  }) => KitchenTicket(
    uuid: json['uuid']! as String,
    shortCode: json['short_code'] as String?,
    status: (json['status'] as String?) ?? '',
    type: (json['type'] as String?) ?? '',
    channel: (json['channel'] as String?) ?? '',
    branchId: (json['branch_id'] as num?)?.toInt(),
    hallRef: json['hall_ref'] as String?,
    tableRef: json['table_ref'] as String?,
    guestsCount: (json['guests_count'] as num?)?.toInt(),
    notes: json['notes'] as String?,
    lines: _list(json['items'], KitchenLine.fromJson),
    createdAt: _date(json['created_at']),
    acceptedAt: _date(json['accepted_at']),
    preparingAt: _date(json['preparing_at']),
    readyAt: _date(json['ready_at']),
    canceledAt: _date(json['canceled_at']),
    queueNumber: (json['queue_number'] as num?)?.toInt(),
    pickupStatus: json['pickup_status'] as String?,
    tableLabel: json['table_label'] as String?,
    assembly: json['assembly'] is Map
        ? KitchenAssembly.fromJson(
            (json['assembly']! as Map<Object?, Object?>)
                .cast<String, Object?>(),
          )
        : null,
    pickup: json['pickup'] is Map
        ? KitchenPickup.fromJson(
            (json['pickup']! as Map<Object?, Object?>).cast<String, Object?>(),
          )
        : null,
    waitingSeconds: (json['waiting_seconds'] as num?)?.toInt() ?? 0,
    receivedAt: receivedAt,
    brands: _list(json['brands'], KitchenBrand.fromJson),
  );

  final String uuid;
  final String? shortCode;

  /// Buyurtma holati: `accepted`, `preparing`, tayyor bo'lmagan taomi bor `courier_assigned` (`include_ready=1` bilan
  /// `ready` va hamma `courier_assigned` ham; docs/API.md 9.1).
  final String status;

  /// `delivery`, `pickup`, `dine_in`.
  final String type;

  /// `telegram`, `mobile`, `pos_hall`, `pos_takeaway`, `aggregator`.
  final String channel;
  final int? branchId;
  final String? hallRef;
  final String? tableRef;
  final int? guestsCount;

  /// Mijoz izohi (telefon raqamlari niqoblangan).
  final String? notes;
  final List<KitchenLine> lines;
  final DateTime? createdAt;
  final DateTime? acceptedAt;
  final DateTime? preparingAt;
  final DateTime? readyAt;

  /// P6-14: tezkor kassa navbat raqami (`queue_number`) va uning holati (`pickup_status`: `preparing`, `ready`,
  /// `handed`). Raqamsiz buyurtmada `null`.
  final int? queueNumber;
  final String? pickupStatus;

  /// P6-25 (kafe "stolga olib kelish"): kassada to'langan buyurtmaning stol tablichkasi raqami ("12"); yo'q bo'lsa `null`.
  final String? tableLabel;

  /// P6-33 (`kds_expo`): yig'ish ekrani ko'rinishi; buyurtma yig'ishdan o'tmasa `null`.
  final KitchenAssembly? assembly;

  /// P6-34: olib ketish vaqti tanlangan buyurtmaning vaqti; vaqtsizda `null`.
  final KitchenPickup? pickup;

  /// P6-55 (`multi_brand`): chiptadagi brendlar (qatorlar tartibida); brendsiz buyurtmada bo'sh.
  final List<KitchenBrand> brands;

  /// Bekor qilingan yoki rad etilgan payt (P3-26: `canceled_within` bilan so'ralgan ro'yxatda; tirik chiptada `null`).
  final DateTime? canceledAt;

  /// Buyurtma bekor qilingan yoki rad etilgan (oshxona uni chizib ko'rsatadi).
  bool get isCanceled =>
      status == 'canceled' || status == 'cancelled' || status == 'rejected';

  /// Server hisoblagan kutish vaqti (qabul qilingandan, bo'lmasa yaratilgandan; olib ketish vaqti bor buyurtmada
  /// kechroqqa qarab: oshxonaga tushgan paytdan) javob paytida.
  final int waitingSeconds;
  final DateTime receivedAt;

  /// Server [waitingSeconds] ni sanaydigan boshlanish payti (`KitchenTargets::orderStart`): qabul (bo'lmasa yaratilish),
  /// olib ketish vaqti bor buyurtmada esa oshxona vaqti kechroq bo'lsa shu. Oshxonaga hali tushmagan chiptada kutish 0
  /// va boshlanish kelajakda — soatni undan chiqarib bo'lmaydi, shuning uchun `null`.
  DateTime? get waitingStart {
    final DateTime? accepted = acceptedAt ?? createdAt;
    final KitchenPickup? p = pickup;
    final DateTime? fire = p?.kitchenFireAt;
    if (p != null && p.waiting) return null;
    if (fire == null) return accepted;
    return accepted == null || fire.isAfter(accepted) ? fire : accepted;
  }

  /// `#E101` (qisqa kod) yoki uuid boshi: Mini App va web panel bilan bir xil (`formatOrderCode`).
  String get code {
    final String? short = shortCode?.trim();
    if (short != null && short.isNotEmpty) return '#$short';
    return '#${uuid.substring(0, uuid.length < 8 ? uuid.length : 8).toUpperCase()}';
  }

  /// Tayyor (yoki berilgan) qatorlar soni; o'chirilganlar sanalmaydi.
  int get readyCount => lines.where((KitchenLine l) => l.isDone).length;

  /// O'chirilmagan qatorlar.
  int get activeCount => lines.where((KitchenLine l) => !l.isVoid).length;

  bool get allLinesReady => activeCount > 0 && readyCount == activeCount;

  /// Oshxonada hali pishirilayotgan (server `accepted` yoki `preparing` deb yuborgan) chipta. P6-14: avval to'langan
  /// kassa buyurtmasi yopilgan (`delivered`), lekin raqami hali `preparing` — u ham pishirilayotgan chipta.
  /// Wave X: erta to'langan zal buyurtmasi (stol) ham — yuborilgan qatori hali pishayotgan ekan.
  bool get isCooking =>
      status == 'accepted' ||
      status == 'preparing' ||
      isClosedPickupCooking ||
      isPaidTableCooking;

  /// Avval to'langan kassa buyurtmasi: schyot yopilgan (`delivered`), raqami hali oshxonada (`preparing`).
  bool get isClosedPickupCooking =>
      status == 'delivered' && pickupStatus == 'preparing';

  /// Wave X: stol erta to'langan — buyurtma yopilgan (`delivered`), navbat holati yo'q (kassa buyurtmasi emas), lekin
  /// oshxonaga yuborilgan qatori hali tayyor emas. Server bunday chiptani qatorlari tayyor bo'lguncha (yoki to'lovdan
  /// keyin 240 daqiqa o'tguncha) ro'yxatda qoldiradi.
  bool get isPaidTableCooking =>
      status == 'delivered' &&
      pickupStatus == null &&
      lines.any((KitchenLine l) => !l.isVoid && !l.isDone && !l.isHeld);

  /// Yopilgan (to'langan), lekin oshxonada hali ishi bor chipta: kassa raqami yoki erta to'langan stol.
  bool get isPaidCooking => isClosedPickupCooking || isPaidTableCooking;

  /// Navbat raqami bor va u oshxonada yoki tayyor: KDS raqamni katta ko'rsatadi va "Raqam tayyor" tugmasi bor.
  bool get isQueueOrder =>
      queueNumber != null &&
      (pickupStatus == 'preparing' || pickupStatus == 'ready');

  /// [now] paytidagi kutish vaqti. Tayyor bo'lgan buyurtmada server vaqti to'xtagan.
  Duration waitingAt(DateTime now) {
    final Duration server = Duration(seconds: waitingSeconds);
    if (!isCooking) return server;
    final Duration since = now.difference(receivedAt);
    return since.isNegative ? server : server + since;
  }

  KitchenTicket copyWith({
    List<KitchenLine>? lines,
    String? status,
    int? queueNumber,
    String? pickupStatus,
    String? tableLabel,
    KitchenAssembly? assembly,
    bool clearAssembly = false,
    KitchenPickup? pickup,
    List<KitchenBrand>? brands,
  }) => KitchenTicket(
    uuid: uuid,
    shortCode: shortCode,
    status: status ?? this.status,
    type: type,
    channel: channel,
    branchId: branchId,
    hallRef: hallRef,
    tableRef: tableRef,
    guestsCount: guestsCount,
    notes: notes,
    lines: lines ?? this.lines,
    createdAt: createdAt,
    acceptedAt: acceptedAt,
    preparingAt: preparingAt,
    readyAt: readyAt,
    canceledAt: canceledAt,
    queueNumber: queueNumber ?? this.queueNumber,
    pickupStatus: pickupStatus ?? this.pickupStatus,
    tableLabel: tableLabel ?? this.tableLabel,
    assembly: clearAssembly ? null : (assembly ?? this.assembly),
    pickup: pickup ?? this.pickup,
    waitingSeconds: waitingSeconds,
    receivedAt: receivedAt,
    brands: brands ?? this.brands,
  );
}

/// `GET /staff/kitchen/tickets` natijasi: eskisidan yangisiga, ko'pi bilan 200 ta.
class KitchenTicketList {
  const KitchenTicketList({
    required this.tickets,
    this.truncated = false,
    this.skipped = const <KitchenTicketSkip>[],
    this.serverTime,
    this.receivedAt,
  });

  /// Javobning `Date` sarlavhasi (server soati, soniya aniqligida); sarlavha yo'q yoki o'qilmasa `null`.
  final DateTime? serverTime;

  /// Javob qurilmaga kelgan payt (qurilma soati): [serverTime] bilan farqi — server soati ofseti.
  final DateTime? receivedAt;

  final List<KitchenTicket> tickets;

  /// 200 tadan ko'p: ro'yxat to'liq emas.
  final bool truncated;

  /// O'qib bo'lmagan chiptalar: ro'yxatdan tushirildi (qolganlari ko'rsatiladi). Ilova buni bildirishi va log'ga
  /// yozishi kerak: odatda ilova versiyasi serverdan eski.
  final List<KitchenTicketSkip> skipped;
}

/// Ro'yxatdagi o'qib bo'lmagan bitta chipta.
class KitchenTicketSkip {
  const KitchenTicketSkip({required this.index, this.uuid, this.error});

  /// Javobdagi o'rni (0 dan).
  final int index;

  /// Chiptada `uuid` bo'lsa.
  final String? uuid;
  final Object? error;

  @override
  String toString() => 'KitchenTicketSkip(#$index, $uuid): $error';
}

List<T> _list<T>(Object? raw, T Function(Map<String, Object?>) parse) =>
    raw is List
    ? raw
          .whereType<Map<Object?, Object?>>()
          .map((Map<Object?, Object?> e) => parse(e.cast<String, Object?>()))
          .toList()
    : <T>[];

DateTime? _date(Object? raw) => raw is String ? DateTime.tryParse(raw) : null;
