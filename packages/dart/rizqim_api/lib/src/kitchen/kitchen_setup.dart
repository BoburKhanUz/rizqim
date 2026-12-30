/// Oshxona ekrani uchun sexlar va qozon (partiya) qoldig'i: qo'lda yozilgan, xom JSON bilan ishlaydigan ko'rinish.
///
/// Sexlar `GET /pos/bootstrap` dan (docs/API.md, P3-13), qozon `/owner/batches*` dan (docs/MENU.md §4). Yaratilgan klient
/// bu javoblarni qattiq modellar bilan o'qiydi (zallar, smena, printerlar ...): oshxona ekraniga ularning hammasi kerak
/// emas va bitta mos kelmagan maydon butun javobni yiqitmasligi kerak, shuning uchun bu yerda faqat kerakli maydonlar
/// yumshoq o'qiladi.
library;

import 'package:dio/dio.dart';

import '../auth/api_exception.dart';
import '../auth/auth_remote.dart';
import 'kitchen_models.dart';

/// Sex turlari (`kitchen_stations.kind`, docs/API.md P3-13).
abstract final class StationKind {
  static const String osh = 'osh';
  static const String mangal = 'mangal';
  static const String saladBar = 'salad_bar';
  static const String tea = 'tea';
  static const String kitchen = 'kitchen';
  static const String other = 'other';

  // P6-33 (KDS v2): fast food va qahvaxona sexlari
  static const String grill = 'grill';
  static const String fryer = 'fryer';
  static const String drinks = 'drinks';
  static const String barista = 'barista';

  /// Yig'ish sexi: taom pishirmaydi, ko'p sexli buyurtmani yig'adi.
  static const String expo = 'expo';

  /// Ichimlik sexlari: ko'p mayda chipta (ixcham ko'rinish).
  static bool isDrinkKind(String kind) => kind == drinks || kind == barista;
}

/// Filial sexi (oshxona ekrani tanlaydigan).
class KitchenStation {
  const KitchenStation({
    required this.id,
    required this.name,
    required this.kind,
    this.kindLabel = '',
    this.sortOrder = 0,
    this.showOnKds = true,
    this.isActive = true,
    this.targetSeconds,
  });

  factory KitchenStation.fromJson(Map<String, Object?> json) => KitchenStation(
    id: (json['id']! as num).toInt(),
    name: '${json['name'] ?? ''}',
    kind: (json['kind'] as String?) ?? StationKind.other,
    kindLabel: (json['kind_label'] as String?) ?? '',
    sortOrder: (json['sort_order'] as num?)?.toInt() ?? 0,
    showOnKds: json['show_on_kds'] is bool
        ? json['show_on_kds']! as bool
        : true,
    isActive: json['is_active'] is bool ? json['is_active']! as bool : true,
    targetSeconds: (json['target_seconds'] as num?)?.toInt(),
  );

  final int id;
  final String name;

  /// [StationKind] qiymatlaridan biri.
  final String kind;
  final String kindLabel;
  final int sortOrder;
  final bool showOnKds;
  final bool isActive;

  /// P6-33: sexning standart vaqt maqsadi (soniya); `null` — yo'q. `expo` sexida — yig'ish vaqti.
  final int? targetSeconds;

  bool get isMangal => kind == StationKind.mangal;

  /// Yig'ish (expo) sexi.
  bool get isExpo => kind == StationKind.expo;

  /// Ichimlik yoki barista sexi.
  bool get isDrink => StationKind.isDrinkKind(kind);
}

/// Filialning taom -> sex yo'naltirishlari (`/pos/bootstrap` `station_routes`, faqat faol sexlar): taomning o'z
/// yo'naltirishi, bo'lmasa kategoriyasiniki (backend `KitchenStationRouter` bilan bir qoida).
class KitchenStationRoutes {
  const KitchenStationRoutes({
    this.products = const <int, int>{},
    this.categories = const <int, int>{},
  });

  factory KitchenStationRoutes.fromJson(Object? raw) {
    if (raw is! Map) return const KitchenStationRoutes();
    Map<int, int> pairs(Object? list, String key) => <int, int>{
      if (list is List)
        for (final Object? e in list)
          if (e is Map && e[key] is num && e['station_id'] is num)
            (e[key]! as num).toInt(): (e['station_id']! as num).toInt(),
    };
    return KitchenStationRoutes(
      products: pairs(raw['products'], 'product_id'),
      categories: pairs(raw['categories'], 'category_id'),
    );
  }

  /// Taom id -> sex id.
  final Map<int, int> products;

  /// Kategoriya id -> sex id.
  final Map<int, int> categories;

  bool get isEmpty => products.isEmpty && categories.isEmpty;

  /// Taom ([productId], kategoriyasi [categoryId]) qaysi sexga boradi; yo'naltirilmagan bo'lsa `null`.
  int? stationFor({int? productId, int? categoryId}) =>
      (productId != null ? products[productId] : null) ??
      (categoryId != null ? categories[categoryId] : null);
}

/// `GET /pos/bootstrap` dan oshxona ekraniga kerak qismi.
class KitchenSetup {
  const KitchenSetup({
    required this.stations,
    this.serverTime,
    this.routes = const KitchenStationRoutes(),
    this.lan,
  });

  /// Faol va KDS'da ko'rsatiladigan sexlar (`sort_order` bo'yicha).
  final List<KitchenStation> stations;
  final DateTime? serverTime;

  /// Taom -> sex yo'naltirishlari: sexi hali yozilmagan qatorni (ushlab turilgan oldindan buyurtma) o'z sexida
  /// ko'rsatish uchun.
  final KitchenStationRoutes routes;

  /// P6 lokal ko'prik: bootstrap'ning `lan` qismi xomligicha (shu terminal kalitlari va xodimning oflayn granti; `pos_lan`
  /// `LanCredentials.fromJson` o'qiydi). `null` — yo'q (boshqa terminal, eski server).
  final Map<String, Object?>? lan;
}

/// Qozon (partiya): filialda bir taom (yoki variant) uchun pishirilgan va qolgan porsiyalar.
class KitchenBatch {
  const KitchenBatch({
    required this.id,
    required this.productId,
    required this.productName,
    required this.isOpen,
    this.productVariantId,
    this.variantName,
    this.unit,
    this.label,
    this.quantityProduced,
    this.quantityLeft,
    this.startedAt,
    this.closedAt,
    this.soldOutAt,
  });

  factory KitchenBatch.fromJson(Map<String, Object?> json) => KitchenBatch(
    id: (json['id']! as num).toInt(),
    productId: (json['product_id'] as num?)?.toInt() ?? 0,
    productName: '${json['product_name'] ?? ''}',
    productVariantId: (json['product_variant_id'] as num?)?.toInt(),
    variantName: json['variant_name'] as String?,
    unit: json['unit'] as String?,
    label: json['label'] as String?,
    quantityProduced: json['quantity_produced'] as num?,
    quantityLeft: json['quantity_left'] as num?,
    isOpen: json['is_open'] == true,
    startedAt: _date(json['started_at']),
    closedAt: _date(json['closed_at']),
    soldOutAt: _date(json['sold_out_at']),
  );

  final int id;
  final int productId;
  final String productName;
  final int? productVariantId;
  final String? variantName;
  final String? unit;
  final String? label;
  final num? quantityProduced;
  final num? quantityLeft;
  final bool isOpen;
  final DateTime? startedAt;
  final DateTime? closedAt;
  final DateTime? soldOutAt;

  /// "Osh (katta)" yoki "Osh".
  String get title {
    final String? variant = variantName?.trim();
    return variant == null || variant.isEmpty
        ? productName
        : '$productName ($variant)';
  }

  /// Ochiq, lekin taxmindagi son sotilgan. Qozonda osh qolgan bo'lishi mumkin: xodimlar "Tugadi" gacha sotaveradi.
  bool get isGuessSold => isOpen && (quantityLeft ?? 0) <= 0;

  /// Qolgan ulush 0..1 (ishlab chiqarilgan miqdor noma'lum bo'lsa `null`).
  double? get fractionLeft {
    final num? produced = quantityProduced;
    final num? left = quantityLeft;
    if (produced == null || left == null || produced <= 0) return null;
    return (left / produced).clamp(0, 1).toDouble();
  }

  /// Bir taom (variant) qozonlarini birga ko'rsatish uchun kalit.
  String get productKey => '$productId/${productVariantId ?? 0}';
}

/// Taomning oxirgi qozonidan haqiqatda chiqqan miqdor (`last_yields[]`: sotilgani va hisobdan chiqarilgani): yangi
/// qozonning taxmini shu sondan boshlanadi.
class LastYield {
  const LastYield({
    required this.productId,
    required this.actual,
    this.productVariantId,
    this.unit,
    this.startedAt,
  });

  factory LastYield.fromJson(Map<String, Object?> json) => LastYield(
    productId: (json['product_id']! as num).toInt(),
    productVariantId: (json['product_variant_id'] as num?)?.toInt(),
    actual: json['actual']! as num,
    unit: json['unit'] as String?,
    startedAt: _date(json['started_at']),
  );

  final int productId;
  final int? productVariantId;
  final num actual;
  final String? unit;
  final DateTime? startedAt;
}

/// `GET /owner/batches`: qozonlar (bir taomda bir nechta bo'lishi mumkin, eskisi birinchi) va oxirgi qozonlardan
/// chiqqani (eski server yubormaydi — bo'sh).
class KitchenBatches {
  const KitchenBatches({
    this.batches = const <KitchenBatch>[],
    this.lastYields = const <LastYield>[],
  });

  final List<KitchenBatch> batches;
  final List<LastYield> lastYields;

  /// [pot] dan boshqa ochiq qozon ham shu taomni beradimi (variantsiz qozon — taomning hamma variantlariga).
  bool hasOtherPot(KitchenBatch pot) => batches.any(
    (KitchenBatch b) =>
        b.isOpen &&
        b.id != pot.id &&
        b.productId == pot.productId &&
        (b.productVariantId == null ||
            b.productVariantId == pot.productVariantId),
  );

  /// Taomning oxirgi qozoni. Yagona variantli taomda ([onlyVariant]) variant bilan ham, variantsiz ham — shu taom.
  LastYield? lastOf(int productId, int? variantId, {bool onlyVariant = false}) {
    LastYield? last;
    for (final LastYield y in lastYields) {
      if (y.productId != productId || y.actual <= 0) continue;
      if (!onlyVariant && y.productVariantId != variantId) continue;
      final DateTime? at = y.startedAt;
      if (last == null ||
          (at != null &&
              (last.startedAt == null || at.isAfter(last.startedAt!)))) {
        last = y;
      }
    }
    return last;
  }
}

/// Qozon bo'yicha sotiladigan taom (`products.batch_tracked`): yangi qozon ochish uchun tanlanadi.
class BatchProduct {
  const BatchProduct({
    required this.id,
    required this.name,
    this.variants = const <BatchProductVariant>[],
  });

  final int id;
  final String name;
  final List<BatchProductVariant> variants;
}

class BatchProductVariant {
  const BatchProductVariant({required this.id, required this.name});

  final int id;
  final String name;
}

/// Sexlar va qozon so'rovlari (xodim PIN sessiyasi tokeni bilan).
class KitchenSetupService {
  KitchenSetupService(this._dio, {DateTime Function()? clock})
    : _clock = clock ?? DateTime.now;

  final Dio _dio;
  final DateTime Function() _clock;

  /// The store's zone (IANA name) from the last bootstrap (`branch.timezone`); `null` before it or from an older server.
  String? storeZone;

  static const String _bootstrapPath = '/v1/pos/bootstrap';
  static const String _batchesPath = '/v1/owner/batches';
  static const String _catalogPath = '/v1/catalog';

  /// P6 lokal ko'prik: server javob beryaptimi — `GET /health` tokensiz (hech qanday sessiyaga ta'sir qilmaydi). Har
  /// qanday javob (xato ham) — `true`, javob kelmasa — `false`.
  Future<bool> reachable() async {
    try {
      await _dio.get<Object?>('/v1/health', options: scoped(AuthScope.none));
      return true;
    } on DioException catch (e) {
      return e.response != null;
    }
  }

  /// `GET /pos/bootstrap`: faol sexlar. Oshxona ekrani faqat `show_on_kds` bo'lganlarini ko'rsatadi.
  Future<KitchenSetup> setup({int? branchId}) async {
    final Map<String, Object?> data = await _get(
      _bootstrapPath,
      <String, Object?>{'branch_id': ?branchId},
    );
    final Object? branch = data['branch'];
    if (branch is Map && branch['timezone'] is String) {
      storeZone = branch['timezone']! as String;
    }
    final List<KitchenStation> stations =
        _list(
            data['stations'],
            KitchenStation.fromJson,
          ).where((KitchenStation s) => s.isActive && s.showOnKds).toList()
          ..sort((KitchenStation a, KitchenStation b) {
            final int byOrder = a.sortOrder.compareTo(b.sortOrder);
            return byOrder != 0 ? byOrder : a.id.compareTo(b.id);
          });
    return KitchenSetup(
      stations: stations,
      serverTime: _date(data['server_time']),
      routes: KitchenStationRoutes.fromJson(data['station_routes']),
      lan: data['lan'] is Map
          ? (data['lan']! as Map<Object?, Object?>).cast<String, Object?>()
          : null,
    );
  }

  /// `GET /staff/orders/{uuid}`: chiptalar ro'yxatidan ketgan buyurtmaning oxirgi holati (masalan, bekor qilingan:
  /// oshxona "O'CHIRILDI" ni qisqa vaqt ko'rsatadi). Buyurtma tafsiloti chiptadagi maydonlarni ham beradi.
  Future<KitchenTicket?> orderAsTicket(String uuid) async {
    final Map<String, Object?> data = await _get(
      '/v1/staff/orders/$uuid',
      const <String, Object?>{},
    );
    try {
      return KitchenTicket.fromJson(data, receivedAt: _clock());
    } on Object {
      return null;
    }
  }

  /// `GET /owner/batches`: ochiq qozonlar, [includeClosed] bilan oxirgi yopilganlari ham.
  Future<KitchenBatches> batches({
    int? branchId,
    bool includeClosed = false,
  }) async {
    final Map<String, Object?> data = await _get(
      _batchesPath,
      <String, Object?>{
        'branch_id': ?branchId,
        if (includeClosed) 'include_closed': true,
      },
    );
    return KitchenBatches(
      batches: _list(data['batches'], KitchenBatch.fromJson),
      lastYields: _list(data['last_yields'], LastYield.fromJson),
    );
  }

  /// `GET /catalog?channel=pos_hall`: qozon bo'yicha sotiladigan taomlar (`batch_tracked`).
  Future<List<BatchProduct>> batchProducts({int? branchId}) async {
    final Map<String, Object?> data = await _get(
      _catalogPath,
      <String, Object?>{'channel': 'pos_hall', 'branch_id': ?branchId},
    );
    final Object? raw = data['products'];
    if (raw is! List) return const <BatchProduct>[];
    final List<BatchProduct> out = <BatchProduct>[];
    for (final Object? p in raw) {
      if (p is! Map || p['batch_tracked'] != true) continue;
      final Object? id = p['id'];
      if (id is! num) continue;
      final Object? variants = p['variants'];
      out.add(
        BatchProduct(
          id: id.toInt(),
          name: '${p['name'] ?? ''}',
          variants: <BatchProductVariant>[
            if (variants is List)
              for (final Object? v in variants)
                if (v is Map && v['id'] is num)
                  BatchProductVariant(
                    id: (v['id']! as num).toInt(),
                    name: '${v['name'] ?? ''}',
                  ),
          ],
        ),
      );
    }
    return out;
  }

  /// `POST /owner/batches`: yangi qozon. Javobi yo'qolgan so'rov o'sha [idempotencyKey] bilan qaytarilsa, qozon bitta bo'ladi. Taomning oldingi qozoni ochiq bo'lsa ham mumkin; bo'shaganini server yopadi.
  Future<KitchenBatch?> openBatch({
    int? branchId,
    required int productId,
    int? productVariantId,
    required num quantity,
    String? label,
    String? idempotencyKey,
  }) => _post(_batchesPath, <String, Object?>{
    'branch_id': ?branchId,
    'product_id': productId,
    'product_variant_id': ?productVariantId,
    'quantity': quantity,
    if (label != null && label.trim().isNotEmpty) 'label': label.trim(),
  }, idempotencyKey: idempotencyKey);

  /// `POST /owner/batches/{id}/adjust {quantity_left}`: qayta sanash, qolgan miqdorni o'rnatish.
  Future<KitchenBatch?> setLeft(int id, num left, {String? reason}) =>
      _post('$_batchesPath/$id/adjust', <String, Object?>{
        'quantity_left': left,
        if (reason != null && reason.isNotEmpty) 'reason': reason,
      });

  /// `POST /owner/batches/{id}/close {empty}`: "Tugadi" — qozon bo'shadi, taom keyingi qozongacha sotuvda bo'lmaydi.
  Future<KitchenBatch?> finishBatch(int id) =>
      _post('$_batchesPath/$id/close', const <String, Object?>{'empty': true});

  /// `POST /owner/batches/{id}/reopen`: adashib bosilgan "Tugadi" qaytadi — o'sha qozon, o'sha paytdagi soni bilan.
  /// Avvalgi kunning qozoni — 422 (tayyor gap); eski serverda bu yo'l yo'q: 404/405.
  Future<KitchenBatch?> reopenBatch(int id) =>
      _post('$_batchesPath/$id/reopen', null);

  /// Javobning `data` qismi (xarita).
  Future<Map<String, Object?>> _get(
    String path,
    Map<String, Object?> query,
  ) async {
    final Response<Object?> response;
    try {
      response = await _dio.get<Object?>(path, queryParameters: query);
    } on DioException catch (e) {
      throw ApiException.from(e);
    }
    final Object? body = response.data;
    final Object? data = body is Map ? body['data'] : null;
    if (data is! Map) throw _unexpected(response.statusCode, body);
    return data.cast<String, Object?>();
  }

  /// O'zgartirish: HTTP xatosi [ApiException]; 2xx javobni o'qib bo'lmasa — amal bajarilgan, natija `null`.
  Future<KitchenBatch?> _post(
    String path,
    Map<String, Object?>? body, {
    String? idempotencyKey,
  }) async {
    final Response<Object?> response;
    try {
      response = await _dio.post<Object?>(
        path,
        data: body,
        options: idempotencyKey == null
            ? null
            : Options(
                headers: <String, Object?>{'Idempotency-Key': idempotencyKey},
              ),
      );
    } on DioException catch (e) {
      throw ApiException.from(e);
    }
    final Object? raw = response.data;
    final Object? data = raw is Map ? raw['data'] : null;
    if (data is! Map || data['id'] is! num) return null;
    try {
      return KitchenBatch.fromJson(data.cast<String, Object?>());
    } on Object {
      return null;
    }
  }

  static ApiException _unexpected(int? statusCode, Object? cause) =>
      ApiException(
        message: "Server javobini o'qib bo'lmadi. Ilovani yangilang yoki administratorga ayting.",
        statusCode: statusCode,
        reason: ApiException.unexpectedResponse,
        cause: cause,
      );
}

List<T> _list<T>(Object? raw, T Function(Map<String, Object?>) parse) {
  if (raw is! List) return <T>[];
  final List<T> out = <T>[];
  for (final Object? e in raw) {
    if (e is! Map) continue;
    try {
      out.add(parse(e.cast<String, Object?>()));
    } on Object {
      // O'qib bo'lmagan yozuv tushiriladi, qolganlari ko'rsatiladi
    }
  }
  return out;
}

DateTime? _date(Object? raw) => raw is String ? DateTime.tryParse(raw) : null;
