import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_lan/pos_lan.dart';
import 'package:rizqim_api/rizqim_api.dart';

/// P6 lokal ko'prik (docs/POS_SPEC.md 5.5): filialning markaz kassasi bo'lsa, ilova ochiq turguncha ofitsiant, KDS va
/// mijoz ekrani uchun LAN serverini ([LanHub]) va beacon'ni yuritadi.
///
/// * Kalitlar bootstrap'ning `lan` qismidan; xavfsiz xotirada ([store]) saqlanadi — internetsiz qayta ochilganda ham
///   markaz ishlaydi. Oddiy oflayn nusxaga yozilmaydi.
/// * Bootstrap `lan: null` desa (markaz boshqa kassa, terminal filialdan chiqqan) yoki terminal uzilsa — to'xtaydi va
///   kalitlar o'chiriladi.
/// * Ekran uchun: [running], [peers] ("Lokal tarmoq: 3 qurilma"), [link] (IP/QR zaxirasi), [error].
class CashierLanHub extends ChangeNotifier {
  CashierLanHub({
    required this.session,
    required this.auth,
    required this.offline,
    this.store,
    this.hubFactory,
    this.printsBill,
    this.kitchenTickets,
    this.fetchLan,
  });

  /// Review P6 S5: `GET /pos/lan` (terminal tokeni bilan) — markaz qurilmalar ro'yxati va kalitlarni bootstrap'ni
  /// kutmasdan yangilaydi (uzilgan qurilma darhol chiqariladi). `null` — faqat bootstrap'dan.
  final Future<Map<String, Object?>?> Function()? fetchLan;

  final PosSession session;
  final AuthSession auth;
  final PosOffline? offline;

  /// Xavfsiz xotira (`null`: faqat shu ishga tushish davomida).
  final SecureKeyValueStore? store;

  /// Testlar uchun: markazni boshqa manzil/port bilan yaratish.
  final LanHub Function(LanCredentials credentials, LanOpApplier applier)?
  hubFactory;

  /// P6 B: markaz LAN orqali olgan `bill.request` ning pre-check'ini o'zi chiqaradimi ([PosOfflineLanApplier.printsBill]).
  final FutureOr<bool> Function(LanRemoteOp op)? printsBill;

  /// L sharh 2 #1: internetsiz paytda ofitsiant yuborgan taomlarning markalari ([PosOfflineLanApplier.kitchenTickets]).
  final LanKitchenTickets? Function()? kitchenTickets;

  static const String storageKey = 'pos_lan.credentials';

  LanHub? _hub;
  PosOfflineLanApplier? _applier;
  LanCredentials? _credentials;
  String? _error;
  final List<StreamSubscription<Object?>> _subs =
      <StreamSubscription<Object?>>[];
  Future<void> _work = Future<void>.value();
  bool _disposed = false;
  final StreamController<LanEvent> _events =
      StreamController<LanEvent>.broadcast();

  bool get running => _hub?.running ?? false;

  /// P6 B: markaz kassada o'zgargan buyurtmalar va oshxona hodisalari (`order.changed`, `kitchen.*`), qurilmalarga
  /// ketgani bilan bir xil ([LanPublisher] `queue.ready` ni shulardan chiqaradi).
  Stream<LanEvent> get events => _events.stream;

  /// Markaz tinglayotgan port (ishlamayotgan bo'lsa — bootstrap'dagi).
  int? get port => _hub?.port ?? _credentials?.port;

  /// Markaz manzili (beacon'dagi IP).
  String? get host => running ? _hub!.host : null;

  /// P6 B: kassaning o'z hodisasini (`cart.display`, `queue.*`) ulangan qurilmalarga yuboradi ([to] — faqat bittasiga).
  /// Markaz ishlamasa hech narsa qilmaydi; hech qachon xato bermaydi.
  void publish(String type, Map<String, Object?> payload, {String? to}) {
    final LanHub? hub = _hub;
    if (hub == null || !hub.running) return;
    try {
      hub.publish(type, payload, to: to);
    } on Object {
      // A device that went away mid-send: the till carries on
    }
  }

  /// Ulangan qurilmalar.
  List<LanPeerInfo> get peers => _hub?.peers ?? const <LanPeerInfo>[];

  /// Shu kassa filialning markazi (kalitlari bor).
  bool get isHub => _credentials?.isHub ?? false;

  /// Bootstrap'da lokal tarmoq bor (kalitlar olingan).
  bool get configured => _credentials != null;

  /// Filialning markaz kassasi nomi (bootstrap `lan.hub.name`).
  String? get hubName => _credentials?.hubName;

  /// Qurilmalar qo'lda kiritadigan manzil (`rizqim-lan://192.168.1.20:18480?...`).
  String? get link => running ? _hub!.beacon().link : null;

  /// Server ishga tushmadi (port band va h.k.).
  String? get error => _error;

  /// Kuzatishni boshlaydi: saqlangan kalitlar bilan darhol, keyin har bootstrap'da yangilanadi.
  Future<void> start() async {
    _subs
      ..add(session.changes.listen((_) => _schedule(_fromBootstrap)))
      ..add(
        auth.events.listen((AuthEvent e) {
          if (e.kind == AuthEventKind.terminalForgotten ||
              e.kind == AuthEventKind.terminalRevoked) {
            _schedule(_forget);
          }
        }),
      );
    _schedule(() async {
      final LanCredentials? known = await _stored();
      if (known != null && _credentials == null) await _apply(known);
      await _fromBootstrap();
    });
    await _work;
  }

  /// Review P6 S5: kalitlar va qurilmalar ro'yxatini `GET /pos/lan` dan qayta o'qiydi (`pos.lan_changed`, real-time
  /// qayta ulanganda va internet bor paytda har 5 daqiqada — ulangan terminal ekrani, [TerminalHome]): bekor qilingan qurilma darhol uziladi, almashgan kalit qo'llanadi, markaz
  /// boshqa kassaga o'tsa bu kassa to'xtaydi. Server javob bermasa — eski holat qoladi; hech qachon xato bermaydi.
  Future<void> refresh() {
    final Future<Map<String, Object?>?> Function()? fetch = fetchLan;
    if (fetch == null || auth.terminal == null) return Future<void>.value();
    _schedule(() async {
      final Map<String, Object?>? section;
      try {
        section = await fetch();
      } on Object {
        return;
      }
      // No section (a store-wide terminal, an older server): the bootstrap decides, as before
      if (section == null) return;
      final LanCredentials? creds = LanCredentials.fromJson(section);
      if (creds == null) return;
      await _save(creds);
      await _apply(creds);
    });
    return _work;
  }

  void _schedule(Future<void> Function() step) {
    _work = _work
        .then((_) => _disposed ? null : step())
        .catchError((Object _) {});
  }

  Future<void> _fromBootstrap() async {
    final PosBootstrap? b = session.bootstrap;
    if (b == null || !b.raw.containsKey('lan')) return;
    final LanCredentials? creds = LanCredentials.fromBootstrap(b.raw);
    if (creds == null) {
      await _forget();
      return;
    }
    await _save(creds);
    await _apply(creds);
  }

  Future<void> _apply(LanCredentials creds) async {
    _credentials = creds;
    final PosOffline? o = offline;
    if (!creds.isHub || o == null) {
      await _stop();
      return;
    }
    final LanHub? hub = _hub;
    if (hub != null && hub.running && hub.credentials.port == creds.port) {
      hub.updateCredentials(creds);
      _notify();
      return;
    }
    await _stop();
    final PosOfflineLanApplier applier = PosOfflineLanApplier(
      offline: o,
      printsBill: printsBill,
      kitchenTickets: kitchenTickets?.call(),
    );
    final LanHub next =
        hubFactory?.call(creds, applier) ??
        LanHub(credentials: creds, applier: applier);
    try {
      await next.start();
      _error = null;
    } on Object catch (e) {
      await applier.dispose();
      _error = "Lokal tarmoq ishga tushmadi (port ${creds.port}): $e";
      _notify();
      return;
    }
    _applier = applier;
    _hub = next;
    _subs
      ..add(next.changes.listen((_) => notifyListeners()))
      ..add(
        applier.events.listen((LanEvent e) {
          if (!_events.isClosed) _events.add(e);
        }),
      );
    _notify();
  }

  Future<void> _stop() async {
    final LanHub? hub = _hub;
    _hub = null;
    await hub?.dispose();
    await _applier?.dispose();
    _applier = null;
    _notify();
  }

  Future<void> _forget() async {
    _credentials = null;
    await _stop();
    try {
      await store?.delete(storageKey);
    } on Object {
      // Nothing stored
    }
  }

  Future<LanCredentials?> _stored() async {
    try {
      final String? text = await store?.read(storageKey);
      if (text == null) return null;
      final Object? json = jsonDecode(text);
      return json is Map
          ? LanCredentials.fromJson(json.cast<String, Object?>())
          : null;
    } on Object {
      return null;
    }
  }

  Future<void> _save(LanCredentials creds) async {
    try {
      await store?.write(storageKey, jsonEncode(creds.toJson()));
    } on Object {
      // Not kept: the hub still runs until the app closes
    }
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    for (final StreamSubscription<Object?> s in _subs) {
      unawaited(s.cancel());
    }
    _subs.clear();
    unawaited(_stop());
    unawaited(_events.close());
    super.dispose();
  }
}
