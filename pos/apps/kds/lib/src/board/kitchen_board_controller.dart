import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/foundation.dart';
import 'package:rizqim_api/rizqim_api.dart';

import '../realtime/branch_realtime.dart';
import '../settings/kds_settings.dart';
import '../sound/ticket_sound.dart';
import '../stations/station_selection.dart';
import 'board_view.dart';

/// "Tayyor" deb belgilangan qator: "Yaqinda tayyor" lentasida turadi, undan qaytarish mumkin.
@immutable
class RecentBump {
  const RecentBump({
    required this.orderUuid,
    required this.code,
    required this.lineId,
    required this.title,
    required this.quantityLabel,
    required this.at,
  });

  final String orderUuid;
  final String code;
  final int lineId;
  final String title;
  final String quantityLabel;
  final DateTime at;
}

/// Ekranga chiqadigan qisqa xabar (xato yoki ma'lumot).
@immutable
class BoardNotice {
  const BoardNotice(this.message, {this.error = true});

  final String message;
  final bool error;
}

/// Oshxona doskasi holati: chiptalarni yuklash (real-time hodisa, qayta ulanish va polling bo'yicha), qatorni
/// "tayyor" deb belgilash va qaytarish (optimistik: ekran darhol o'zgaradi, server rad etsa orqaga qaytadi).
///
/// Biznes qoidalari serverda: qaysi buyurtma doskada, qachon `ready` bo'lishi, kim nima qila olishi. Controller
/// faqat server javobini ko'rsatadi va xatoni o'zbekcha xabar qilib beradi.
class KitchenBoardController extends ChangeNotifier {
  KitchenBoardController({
    required this.service,
    required this.settings,
    required this.sound,
    this.realtime,
    this.branchId,
    this.canManage = true,
    this.setup,
    this.selection,
    this.voidWindow = const Duration(minutes: 2),
    DateTime Function()? clock,
    this.pollInterval = const Duration(seconds: 15),
    this.livePollInterval = const Duration(seconds: 60),
    this.recentWindow = const Duration(minutes: 10),
    this.recentMax = 12,
    this.newBadgeFor = const Duration(minutes: 1),
    this.eventDebounce = const Duration(milliseconds: 300),
    this.pacing = RefreshPacing.kitchen,
  }) : _clock = clock ?? DateTime.now;

  final KitchenService service;
  final KdsSettingsController settings;
  final TicketSound sound;
  final DateTime Function() _clock;

  /// `null` — real-time yo'q (kalit sozlanmagan yoki terminal filialsiz): faqat polling.
  final BranchRealtime? realtime;

  /// So'rovdagi `branch_id` (terminal filiali). `null` — server o'zi hal qiladi.
  final int? branchId;

  /// Xodimda `kitchen.manage` bor: "tayyor" va "qaytarish" tugmalari. Yo'q bo'lsa doska faqat ko'rish uchun.
  final bool canManage;

  /// Sexlar (`/pos/bootstrap`) va ketgan buyurtma tafsiloti. `null` — sexlar yo'q, hamma chipta ko'rsatiladi.
  final KitchenSetupService? setup;

  /// Oshpaz tanlagan sexlar. `null` — filtr yo'q.
  final StationSelectionController? selection;

  /// O'chirilgan qator ("O'CHIRILDI") doskada shuncha vaqt turadi, keyin yo'qoladi.
  final Duration voidWindow;

  final Duration pollInterval;
  final Duration livePollInterval;
  final Duration recentWindow;
  final int recentMax;
  final Duration newBadgeFor;

  /// The cook's own action (bump, recall, ready, assembled) re-reads after this, not paced.
  final Duration eventDebounce;

  /// M2 fix round 2: how event and heartbeat reads are paced (a kitchen ticket within ~2.5 s).
  final RefreshPacing pacing;

  // --- holat ------------------------------------------------------------------------------------------------------

  List<KitchenTicket> _server = <KitchenTicket>[];
  bool _loaded = false;
  bool _truncated = false;
  int _skipped = 0;
  ApiException? _error;
  DateTime? _lastSuccess;

  /// Javobi kutilayotgan amallar: qator id -> ko'rsatiladigan holat.
  final Map<int, String> _lineOverrides = <int, String>{};

  /// "Buyurtma tayyor" yuborilgan, javob kutilmoqda: doskada ko'rinmaydi.
  final Set<String> _hidden = <String>{};

  /// "Hammasi tayyor" bajarilmoqda.
  final Set<String> _busyOrders = <String>{};

  /// "Yig'ildi" yuborilgan buyurtmalar: server yig'ilganini ko'rsatguncha ([_hidden] bilan birga) yashirin turadi, keyin
  /// yig'ish bekor bo'lsa (qator qaytarilsa) buyurtma yana ko'rinishi uchun alohida kuzatiladi.
  final Set<String> _assembling = <String>{};

  final List<RecentBump> _recent = <RecentBump>[];

  /// Qator birinchi ko'ringan payt (qurilma soati; birinchi yuklashdagilar — "eski"): "Yangi" belgisi chiptaga emas,
  /// qatorga qarab (ochiq stolga keyingi bosqich qo'shilsa ham chipta o'sha, qatorlar yangi).
  final Map<int, DateTime> _lineSeen = <int, DateTime>{};

  /// Sexlar: `null` — hali yuklanmagan yoki serverda yo'q (eski server, ruxsat yo'q): filtr ishlamaydi.
  List<KitchenStation>? _stations;

  /// Taom -> sex yo'naltirishlari (`/pos/bootstrap`): sexi hali yozilmagan ushlab turilgan qator uchun.
  KitchenStationRoutes _routes = const KitchenStationRoutes();
  bool _stationsLoaded = false;
  bool _stationsRetry = false;
  Future<void>? _loadingStations;

  /// O'chirilgan qator birinchi ko'ringan payt (qurilma soati): [voidWindow] shundan sanaladi.
  final Map<int, DateTime> _voidSeen = <int, DateTime>{};

  /// Bekor qilingan yoki rad etilgan buyurtmalar (P3-26: server `canceled_within` bilan o'zi beradi): qisqa vaqt
  /// "O'CHIRILDI" bilan ko'rsatiladi.
  final Map<String, VoidedTicket> _voidedTickets = <String, VoidedTicket>{};
  DateTime? _boundary;

  /// Server soati − qurilma soati, oxirgi javobdan (pishayotgan chipta yoki `Date` sarlavhasi bo'yicha); `null` —
  /// hali ma'lum emas. Bekor qilingan buyurtma va o'chirilgan qatorning "yaqinda"ligi shu bilan tekshiriladi.
  Duration? _serverOffset;

  static final DateTime _longAgo = DateTime.fromMillisecondsSinceEpoch(0);

  final StreamController<BoardNotice> _notices =
      StreamController<BoardNotice>.broadcast();

  Future<void>? _refreshing;
  bool _refreshAgain = false;
  Timer? _pollTimer;
  Timer? _debounce;
  StreamSubscription<RealtimeEvent>? _eventSub;
  StreamSubscription<RealtimeEvent>? _heartbeatSub;
  StreamSubscription<void>? _resubSub;
  StreamSubscription<void>? _resumeSub;
  RealtimeStatusListener? _statusListener;
  bool _wasLive = false;
  bool _disposed = false;

  /// M2 fix round 2: events and heartbeats of the branch channel (`null` without realtime): every event feeds the
  /// board's revision, only kitchen ones read ([ScreenRelevance.kitchen]), paced ([pacing]).
  PacedRefresh? _paced;

  /// M2: poll time since the last read sent without `If-None-Match` (counted by the poll timer, not by a clock).
  Duration _sinceUnconditional = Duration.zero;
  bool _unconditionalNext = false;

  /// M2: the board's revision state (tests).
  ChannelRevision? get revision => _paced?.revision;

  /// M2 fix round 2: the paced reads (tests).
  PacedRefresh? get paced => _paced;

  /// M2: kitchen events not re-read because their `rev` was already on the board or already asked for (tests).
  int skippedEvents = 0;

  /// M2: reads sent without `If-None-Match` (tests).
  int unconditionalReads = 0;

  /// M2: a read without `If-None-Match` at least this often while polling, so a change the server failed to record
  /// cannot keep the board stale.
  static const Duration unconditionalEvery = Duration(seconds: 110);

  /// Doskadagi chiptalar: eskisidan yangisiga, javobi kutilayotgan amallar bilan.
  List<KitchenTicket> get tickets {
    final List<KitchenTicket> out = <KitchenTicket>[];
    for (final KitchenTicket t in _server) {
      if (_hidden.contains(t.uuid)) continue;
      if (_lineOverrides.isEmpty) {
        out.add(t);
        continue;
      }
      var changed = false;
      final List<KitchenLine> lines = <KitchenLine>[];
      for (final KitchenLine l in t.lines) {
        final String? status = _lineOverrides[l.id];
        if (status != null && status != l.status) {
          lines.add(l.copyWith(status: status));
          changed = true;
        } else {
          lines.add(l);
        }
      }
      out.add(changed ? t.copyWith(lines: lines) : t);
    }
    return out;
  }

  bool get loaded => _loaded;

  /// Tayyor: chiptalar va (kerak bo'lsa) sexlar yuklangan.
  bool get ready => _loaded && (setup == null || _stationsLoaded);
  bool get truncated => _truncated;

  /// Faol va KDS'da ko'rsatiladigan sexlar; `null` — ma'lumot yo'q.
  List<KitchenStation>? get stations => _stations;
  bool get stationsLoaded => _stationsLoaded;

  /// Sexlar bor, lekin oshpaz hali tanlamagan (yoki tanlagani endi yo'q): tanlash ekrani chiqadi.
  bool get needsStationChoice {
    final List<KitchenStation>? list = _stations;
    final StationSelectionController? sel = selection;
    if (list == null || list.isEmpty || sel == null) return false;
    return !sel.value.validFor(list);
  }

  /// Sex filtri ishlaydi: sexlar bor va oshpaz tanlagan (sexlar ro'yxati yuklanmasa ham saqlangan tanlov amal qiladi).
  bool get _filtering {
    final StationSelectionController? sel = selection;
    if (sel == null || !sel.value.chosen) return false;
    final List<KitchenStation>? list = _stations;
    return list == null || (list.isNotEmpty && sel.value.validFor(list));
  }

  /// Mangal ko'rinishi yoqilgan.
  bool get mangalView =>
      isMangalView(selection?.value ?? const StationSelection(), _stations);

  /// P6-33: ixcham ko'rinish (barista va ichimlik sexlari: ko'p mayda chipta).
  bool get compactView =>
      isCompactView(selection?.value ?? const StationSelection(), _stations);

  /// Ixcham ko'rinishni tanlash mumkin: tanlangan sexlar orasida ichimlik/barista bor (yoki u allaqachon yoqilgan).
  bool get canChooseCompact {
    final StationSelection sel = selection?.value ?? const StationSelection();
    return sel.mode == KitchenViewMode.compact ||
        (_stations ?? const <KitchenStation>[]).any(
          (KitchenStation s) => s.isDrink && sel.stationIds.contains(s.id),
        );
  }

  /// Ekranga chiqadigan doska: faol chiptalar va oldindan buyurtma navbati (sex tanloviga ko'ra).
  BoardView buildView() {
    final BoardView view = _build(tickets, _clock());
    _boundary = view.nextBoundary;
    return view;
  }

  BoardView _build(List<KitchenTicket> list, DateTime now) => buildBoardView(
    tickets: list,
    selection: selection?.value ?? const StationSelection(),
    filter: _filtering,
    stations: _stations,
    settings: settings.value,
    now: now,
    voidSeen: _voidSeen,
    voidWindow: voidWindow,
    voidedTickets: _voidedTickets.values,
    routes: _routes,
  );

  /// Soat yurganda ekran bergan signal: o'chirilgan qator yo'qolishi yoki oldindan buyurtma doskaga chiqishi vaqti
  /// kelgan bo'lsa qayta chizadi.
  void tick() {
    final DateTime? at = _boundary;
    if (at != null && !_clock().isBefore(at)) {
      _boundary = null;
      _notify();
    }
  }

  /// Oxirgi ro'yxatda o'qib bo'lmagan (doskaga chiqmagan) chiptalar soni: ilova versiyasi serverdan eski bo'lishi mumkin.
  int get skippedTickets => _skipped;

  /// Oxirgi yuklash xatosi (chiptalar baribir oxirgi holatda ko'rsatiladi).
  ApiException? get error => _error;

  /// Server bilan aloqa yo'q (tarmoq, vaqt tugashi, 5xx): "Aloqa yo'q" lentasi. Server javob berib, uni o'qib
  /// bo'lmagani ([ApiException.isUnexpectedResponse]) aloqa muammosi emas: u alohida xabar bilan ko'rsatiladi.
  bool get offline {
    final ApiException? e = _error;
    if (e == null || e.isUnexpectedResponse) return false;
    final int? code = e.statusCode;
    return code == null || code >= 500;
  }

  DateTime? get lastSuccess => _lastSuccess;
  List<RecentBump> get recent => List<RecentBump>.unmodifiable(_recent);
  Stream<BoardNotice> get notices => _notices.stream;

  bool isLineBusy(int lineId) => _lineOverrides.containsKey(lineId);
  bool isOrderBusy(String uuid) => _busyOrders.contains(uuid);

  /// Doskadagi chiptada yaqinda paydo bo'lgan qator bor ("Yangi" belgisi): yangi chipta yoki ochiq stolning yangi
  /// bosqichi. Faqat shu ekranda ko'rinadigan qatorlar sanaladi.
  bool isNew(BoardTicket entry, DateTime now) =>
      newRounds(entry, now).isNotEmpty;

  /// Chiptaning yaqinda qo'shilgan qatorlari bor bosqichlari (bosqichsiz qator — `null`).
  Set<int?> newRounds(BoardTicket entry, DateTime now) => <int?>{
    if (!entry.voided)
      for (final KitchenLine l in entry.ticket.lines)
        if (!l.isVoid && _isNewLine(l.id, now)) l.roundNo,
  };

  bool _isNewLine(int id, DateTime now) {
    final DateTime? seen = _lineSeen[id];
    return seen != null && now.difference(seen) < newBadgeFor;
  }

  // --- yuklash ------------------------------------------------------------------------------------------------------

  void start() {
    selection?.addListener(_onSelection);
    unawaited(loadStations());
    final BranchRealtime? rt = realtime;
    if (rt != null) {
      final PacedRefresh paced = PacedRefresh(
        channel: rt.channel,
        pacing: pacing,
        onRead: (PacedReason _) => unawaited(refresh()),
      );
      _paced = paced;
      // M2 fix round 2: every event feeds the board's revision; only kitchen changes read (not bills, payments,
      // fiscal, shift, bookings ...: ScreenRelevance.kitchen keeps the table), paced
      _eventSub = rt.events.listen((RealtimeEvent e) {
        final PacedVerdict v = paced.event(
          e.data,
          relevant: ScreenRelevance.kitchen(e.event),
        );
        if (v == PacedVerdict.skipped) skippedEvents++;
      });
      // A heartbeat ahead of what the board accounted for (an event was missed), or doubt: a paced read
      _heartbeatSub = rt.heartbeats.listen(
        (RealtimeEvent e) => paced.heartbeat(e.data),
      );
      // Obuna (qayta) tasdiqlandi: uzilish paytidagi hodisalar yo'qolgan, ro'yxat to'liq qayta yuklanadi
      _resubSub = rt.resubscribed.listen((_) => unawaited(refresh()));
      _wasLive = rt.isLive;
      void onStatus() {
        // "Jonli" = ulangan, kanal obunasi tasdiqlangan va (M2) real-time jim emas. Faqat ulanish (handshake) yetarli
        // emas: obuna hali yo'q yoki rad etilgan bo'lsa hodisalar kelmaydi.
        final bool live = rt.isLive;
        if (live == _wasLive) return;
        _wasLive = live;
        _schedulePoll();
        _notify();
      }

      _statusListener = onStatus;
      rt.changes.addListener(onStatus);
    }
    // M2: back in the foreground (the screen slept): re-read at once
    _resumeSub = AppResume.resumed.listen((_) => unawaited(refresh()));
    unawaited(refresh());
  }

  void _onSelection() => _notify();

  /// Sexlarni yuklaydi (`/pos/bootstrap`). Serverda yo'q yoki ruxsat yo'q (404, 403) bo'lsa sexlarsiz ishlaydi; tarmoq
  /// xatosida keyingi yangilashda yana uriniladi.
  Future<void> loadStations() {
    final KitchenSetupService? api = setup;
    if (api == null) return Future<void>.value();
    return _loadingStations ??= () async {
      try {
        final KitchenSetup result = await api.setup(branchId: branchId);
        if (_disposed) return;
        _stations = result.stations;
        _routes = result.routes;
        _stationsRetry = false;
      } on ApiException catch (e) {
        if (_disposed) return;
        _stationsRetry = e.isNetworkError || (e.statusCode ?? 0) >= 500;
      }
      _stationsLoaded = true;
      _notify();
    }().whenComplete(() => _loadingStations = null);
  }

  /// Chiptalarni qayta so'raydi. Bir vaqtda bittadan; ish paytida yana chaqirilsa, tugagach yana bir marta.
  Future<void> refresh() {
    if (_refreshing != null) {
      _refreshAgain = true;
      return _refreshing!;
    }
    return _refreshing = _refreshLoop().whenComplete(() => _refreshing = null);
  }

  Future<void> _refreshLoop() async {
    do {
      _refreshAgain = false;
      await _fetch();
    } while (_refreshAgain && !_disposed);
    _schedulePoll();
  }

  Future<void> _fetch() async {
    final bool unconditional = _unconditionalNext;
    _unconditionalNext = false;
    if (unconditional) unconditionalReads++;
    final PacedRefresh? paced = _paced;
    // Every full read shows what was asked so far: a paced read still due for it is dropped when covered
    paced?.readStarted();
    try {
      // M2: a conditional GET (a 304 keeps the body and its receive time); the capture proves which revision the
      // board now shows
      final CapturedRead<KitchenTicketList> captured =
          await ReadTracking.capture(
            () => service.tickets(
              branchId: branchId,
              // P3-26: yaqinda bekor qilinganlar ham (alohida so'rovsiz chizib ko'rsatish uchun)
              canceledWithin: math.max(1, (voidWindow.inSeconds / 60).ceil()),
            ),
            unconditional: unconditional,
          );
      if (_disposed) return;
      final String? scope = paced?.revision?.scope;
      paced?.readDone(scope == null ? null : captured.reads.revisionFor(scope));
      final KitchenTicketList list = captured.value;
      final DateTime now = _clock();
      final List<KitchenTicket> live = <KitchenTicket>[
        for (final KitchenTicket t in list.tickets)
          if (!t.isCanceled) t,
      ];
      final List<KitchenTicket> canceled = <KitchenTicket>[
        for (final KitchenTicket t in list.tickets)
          if (t.isCanceled) t,
      ];
      final List<KitchenTicket> before = _server;
      final BoardView seenBefore = _build(tickets, now);
      final bool firstLoad = !_loaded;
      for (final KitchenTicket t in live) {
        for (final KitchenLine l in t.lines) {
          // Birinchi yuklashdagilar "yangi" emas
          // Review L (LH 7): boshqa stolga ko'chirilgan taomning ajralgan qismi ham yangi emas: oshpaz uni ko'rgan
          _lineSeen.putIfAbsent(
            l.id,
            () => firstLoad ? _longAgo : (_lineSeen[l.splitFromId] ?? now),
          );
        }
      }
      final Set<int> present = <int>{
        for (final KitchenTicket t in live)
          for (final KitchenLine l in t.lines) l.id,
      };
      _lineSeen.removeWhere(
        (int id, DateTime at) =>
            !present.contains(id) && now.difference(at) > recentWindow,
      );
      // "Buyurtma tayyor" javob kutayotgan bo'lsa ham, serverda yo'q bo'lsa endi yashirish shart emas
      final Set<String> liveUuids = <String>{
        for (final KitchenTicket t in live) t.uuid,
      };
      _hidden.removeWhere((String uuid) => !liveUuids.contains(uuid));
      _assembling.removeWhere((String uuid) => !liveUuids.contains(uuid));
      // Server buyurtmani yig'ilgan (yoki yig'ishdan o'tmaydigan) deb ko'rsatdi: yashirish shart emas
      for (final KitchenTicket t in live) {
        if (_assembling.contains(t.uuid) &&
            (t.assembly == null || t.assembly!.isAssembled)) {
          _assembling.remove(t.uuid);
          _hidden.remove(t.uuid);
        }
      }
      _serverOffset = _offsetOf(list) ?? _serverOffset;
      _server = live;
      final Set<int> voidedLines = _trackVoids(before, live, now, firstLoad);
      final Set<String> canceledOrders = _trackCanceled(
        canceled,
        now,
        firstLoad,
      );
      // Ovoz faqat shu ekranda (sex tanlovi bo'yicha) ko'rinadigan o'zgarishga: yangi qator doskaga chiqdi, ko'rinadigan
      // qator o'chirildi yoki ko'rinadigan buyurtma bekor qilindi
      final BoardView seenNow = _build(tickets, now);
      final Set<int> visibleBefore = _lineIds(seenBefore);
      // P6-33: yig'ish ekranida yangi buyurtma yig'ishga tayyor bo'ldi (hamma sex tayyor): oshpazga ovoz
      final Set<String> waitingBefore = _expoWaiting(seenBefore);
      var fresh =
          !firstLoad &&
          _expoWaiting(seenNow).any((String u) => !waitingBefore.contains(u));
      var voided = false;
      for (final BoardTicket e in seenNow.active) {
        if (e.voided) {
          if (canceledOrders.contains(e.ticket.uuid)) voided = true;
          continue;
        }
        for (final KitchenLine l in e.ticket.lines) {
          if (l.isVoid) {
            if (voidedLines.contains(l.id)) voided = true;
          } else if (!firstLoad &&
              !visibleBefore.contains(l.id) &&
              !visibleBefore.contains(l.splitFromId)) {
            fresh = true;
          }
        }
      }
      _truncated = list.truncated;
      if (list.skipped.isNotEmpty && list.skipped.length != _skipped) {
        for (final KitchenTicketSkip skip in list.skipped) {
          debugPrint('KDS: chiptani o\'qib bo\'lmadi, tushirildi: $skip');
        }
      }
      _skipped = list.skipped.length;
      _error = null;
      _lastSuccess = now;
      _loaded = true;
      if (voided && !settings.value.muted) {
        unawaited(sound.playVoid());
      } else if (fresh && !settings.value.muted) {
        unawaited(sound.play());
      }
      if (_stationsRetry) unawaited(loadStations());
    } on ApiException catch (e) {
      if (_disposed) return;
      paced?.readFailed();
      _error = e;
    }
    _pruneRecent();
    _notify();
  }

  /// Yig'ish ekranida yig'ishni kutayotgan (hamma sex tayyor) buyurtmalar.
  static Set<String> _expoWaiting(BoardView view) => <String>{
    for (final BoardTicket e in view.expo)
      if (e.ticket.assembly?.waiting ?? false) e.ticket.uuid,
  };

  /// Doskadagi (bekor qilinmagan) chiptalarning qator id lari.
  static Set<int> _lineIds(BoardView view) => <int>{
    for (final BoardTicket e in view.active)
      if (!e.voided)
        for (final KitchenLine l in e.ticket.lines) l.id,
  };

  /// Javobdan server soati ofseti: pishayotgan chiptaning kutish vaqti (server soati = kutish boshlanishi + kutish;
  /// oldindan buyurtmada boshlanish oshxonaga tushish vaqti), bo'lmasa HTTP `Date` sarlavhasi. Oshxonaga hali tushmagan
  /// oldindan buyurtmadan soat chiqmaydi.
  static Duration? _offsetOf(KitchenTicketList list) {
    for (final KitchenTicket t in list.tickets) {
      if (t.isCooking && t.waitingStart != null) {
        return serverNowAt(t, t.receivedAt).difference(t.receivedAt);
      }
    }
    final DateTime? server = list.serverTime;
    final DateTime? received = list.receivedAt;
    return server != null && received != null
        ? server.difference(received)
        : null;
  }

  /// [at] (qurilma soati) payti server soati bo'yicha; ofset noma'lum bo'lsa [fallback] yoki qurilma soati. Devorga
  /// ko'rsatiladigan va serverga yuboriladigan vaqt shundan: planshet soati qo'lda noto'g'ri qo'yilgan bo'lishi mumkin.
  DateTime serverNow(DateTime at, {DateTime? fallback}) {
    final Duration? offset = _serverOffset;
    return offset != null ? at.add(offset) : (fallback ?? at);
  }

  /// Yangi o'chirilgan qatorlarni qayd qiladi ([voidWindow] shundan sanaladi). Qaytaradi: ish paytida endi o'chirilgan
  /// qatorlar (ovoz uchun). Birinchi yuklashda yaqinda o'chirilganlar ko'rsatiladi, lekin ovoz chalinmaydi.
  Set<int> _trackVoids(
    List<KitchenTicket> before,
    List<KitchenTicket> now,
    DateTime at,
    bool firstLoad,
  ) {
    final Set<int> wasLive = <int>{
      for (final KitchenTicket t in before)
        for (final KitchenLine l in t.lines)
          if (!l.isVoid) l.id,
    };
    final Set<int> cue = <int>{};
    final Set<int> present = <int>{};
    for (final KitchenTicket t in now) {
      for (final KitchenLine l in t.lines) {
        if (!l.isVoid) continue;
        present.add(l.id);
        if (_voidSeen.containsKey(l.id)) continue;
        // Server soati bo'yicha qachon o'chirilgan: eskisi (restartdan oldingi) qayta ko'rsatilmaydi
        final DateTime? voidedAt = l.voidedAt;
        final bool recent = voidedAt != null
            ? serverNow(at, fallback: serverNowAt(t, at)).difference(voidedAt) <
                  voidWindow
            : wasLive.contains(l.id);
        if (!recent) {
          _voidSeen[l.id] = _longAgo;
          continue;
        }
        _voidSeen[l.id] = at;
        if (!firstLoad) cue.add(l.id);
      }
    }
    _voidSeen.removeWhere(
      (int id, DateTime seen) =>
          !present.contains(id) && at.difference(seen) > voidWindow,
    );
    return cue;
  }

  /// Server bergan bekor qilingan buyurtmalar ([KitchenTicket.canceledAt] [voidWindow] ichida, server soati bo'yicha):
  /// pishmagan qatorlari "O'CHIRILDI" bilan qisqa vaqt ko'rsatiladi. Qaytaradi: ish paytida yangi bekor qilinganlar
  /// (ovoz uchun).
  Set<String> _trackCanceled(
    List<KitchenTicket> canceled,
    DateTime at,
    bool firstLoad,
  ) {
    _voidedTickets.removeWhere(
      (String uuid, VoidedTicket v) => at.difference(v.seenAt) > voidWindow,
    );
    final Set<String> cue = <String>{};
    for (final KitchenTicket t in canceled) {
      if (_voidedTickets.containsKey(t.uuid)) continue;
      final DateTime? when = t.canceledAt;
      if (when != null && serverNow(at).difference(when) >= voidWindow) {
        continue;
      }
      // Bekor qilingan buyurtmaning pishmagan qatorlari o'chirilgan sanaladi (server ularni `void` qiladi; onlayn
      // buyurtmada qatorlar `pending` qolishi mumkin)
      final KitchenTicket shown = t.copyWith(
        lines: <KitchenLine>[
          for (final KitchenLine l in t.lines)
            if (l.isDone || l.isVoid)
              l
            else
              l.copyWith(
                status: KitchenLineStatus.voided,
                voidReason: l.voidReason ?? 'Buyurtma bekor qilindi',
              ),
        ],
      );
      if (!shown.lines.any((KitchenLine l) => l.isVoid)) continue;
      _voidedTickets[t.uuid] = VoidedTicket(shown, at);
      if (!firstLoad) cue.add(t.uuid);
    }
    return cue;
  }

  /// The cook's own action: re-read shortly (not paced).
  void _scheduleEventRefresh() {
    _debounce?.cancel();
    _debounce = Timer(eventDebounce, () => unawaited(refresh()));
  }

  void _schedulePoll() {
    _pollTimer?.cancel();
    if (_disposed) return;
    final bool live = realtime?.isLive ?? false;
    final Duration every = live && !offline ? livePollInterval : pollInterval;
    _pollTimer = Timer(every, () {
      _sinceUnconditional += every;
      if (_sinceUnconditional >= unconditionalEvery) {
        _sinceUnconditional = Duration.zero;
        _unconditionalNext = true;
      }
      unawaited(refresh());
    });
  }

  // --- amallar ------------------------------------------------------------------------------------------------------

  /// Qator tayyor ("bump").
  Future<void> bumpLine(KitchenTicket ticket, KitchenLine line) async {
    if (!canManage || _lineOverrides.containsKey(line.id) || !_canBump(line)) {
      return;
    }
    final RecentBump entry = _recentFor(ticket, line);
    _lineOverrides[line.id] = KitchenLineStatus.ready;
    _addRecent(entry);
    _notify();
    try {
      final KitchenTicket? updated = await service.bumpLine(
        ticket.uuid,
        line.id,
      );
      _replace(updated);
    } on ApiException catch (e) {
      _recent.remove(entry);
      _fail(e);
    } finally {
      _lineOverrides.remove(line.id);
      _afterChange();
    }
  }

  /// Xato bosilgan "tayyor"ni qaytarish (doskadan yoki "Yaqinda tayyor" lentasidan).
  Future<void> recallLine(String orderUuid, int lineId) async {
    if (!canManage || _lineOverrides.containsKey(lineId)) return;
    final int index = _recent.indexWhere((RecentBump r) => r.lineId == lineId);
    final RecentBump? entry = index < 0 ? null : _recent.removeAt(index);
    _lineOverrides[lineId] = KitchenLineStatus.pending;
    _notify();
    try {
      final KitchenTicket? updated = await service.recallLine(
        orderUuid,
        lineId,
      );
      _replace(updated);
    } on ApiException catch (e) {
      if (entry != null) {
        // Server rad etdi: tarmoq yoki server xatosida lentaga qaytadi (keyin yana urinish mumkin). Oxirgi "tayyor"
        // buyurtmani o'zi `ready` qilgan bo'lsa ham qaytarish ishlaydi (P2-30: buyurtma yana `preparing` bo'ladi);
        // 422 faqat kuryer biriktirilgan, yo'lda yoki topshirilgan buyurtmada — u lentadan olib tashlanadi
        if (e.statusCode == null || e.statusCode! >= 500) {
          _recent.insert(index.clamp(0, _recent.length), entry);
        }
      }
      _fail(e);
    } finally {
      _lineOverrides.remove(lineId);
      _afterChange();
    }
  }

  /// Chiptaning qolgan hamma qatorlari tayyor. Qatorlar ketma-ket yuboriladi (oxirgisida server buyurtmani o'zi
  /// `ready` qilishi mumkin); bittasi rad etilsa qolganlari orqaga qaytadi.
  Future<void> bumpAll(KitchenTicket ticket) async {
    if (!canManage || _busyOrders.contains(ticket.uuid)) return;
    final List<KitchenLine> pending = ticket.lines
        .where(
          (KitchenLine l) => _canBump(l) && !_lineOverrides.containsKey(l.id),
        )
        .toList();
    if (pending.isEmpty) return;
    _busyOrders.add(ticket.uuid);
    final Map<int, RecentBump> entries = <int, RecentBump>{
      for (final KitchenLine l in pending) l.id: _recentFor(ticket, l),
    };
    for (final KitchenLine l in pending) {
      _lineOverrides[l.id] = KitchenLineStatus.ready;
      _addRecent(entries[l.id]!);
    }
    _notify();
    try {
      for (final KitchenLine l in pending) {
        final KitchenTicket? updated = await service.bumpLine(
          ticket.uuid,
          l.id,
        );
        _replace(updated);
        _lineOverrides.remove(l.id);
      }
    } on ApiException catch (e) {
      for (final KitchenLine l in pending) {
        if (_lineOverrides.remove(l.id) != null) _recent.remove(entries[l.id]);
      }
      _fail(e);
    } finally {
      for (final KitchenLine l in pending) {
        _lineOverrides.remove(l.id);
      }
      _busyOrders.remove(ticket.uuid);
      _afterChange();
    }
  }

  /// P6-21: bitta kursning qolgan hamma qatorlari tayyor. Yangi endpoint yo'q: qatorlar [bumpAll] kabi ketma-ket
  /// tayyor qilinadi; kursning oxirgi taomi tayyor bo'lganda server o'zi `order.course_ready` yuboradi
  /// (`KitchenService` -> `CourseTracker`) va ofitsiant "N-kurs tayyor" deb eshitadi.
  Future<void> bumpCourse(KitchenTicket ticket, int courseNo) => bumpAll(
    ticket.copyWith(
      lines: ticket.lines
          .where((KitchenLine l) => l.courseNo == courseNo)
          .toList(),
    ),
  );

  /// Butun buyurtma tayyor (`status = ready`). Masalan, zal buyurtmasi: qatorlar tayyor bo'lsa ham server uni o'zi
  /// `ready` qilmaydi (docs/API.md 9.1).
  Future<void> markOrderReady(KitchenTicket ticket) async {
    if (!canManage || _hidden.contains(ticket.uuid)) return;
    _hidden.add(ticket.uuid);
    _notify();
    try {
      // P6-14: navbat raqamli kassa buyurtmasi (avval to'langan, yopilgan bo'lishi mumkin): raqam tayyor, e'lon qilinadi
      if (ticket.isQueueOrder) {
        await service.markQueueReady(ticket.uuid);
      } else {
        await service.markOrderReady(ticket.uuid);
      }
      // Yangilangan ro'yxat kelguncha yashirin turadi
    } on ApiException catch (e) {
      _hidden.remove(ticket.uuid);
      _fail(e);
    } finally {
      _afterChange();
    }
  }

  /// P6-33: yig'ish (expo) "Yig'ildi": `POST /staff/orders/{uuid}/assembled`. Buyurtma darhol ekrandan ketadi, server
  /// rad etsa (`stations_not_ready`, boshqa joyda yig'ilgan) qaytadi. Navbat raqami serverda chaqiriladi (`queue.ready`:
  /// raqamlar ekrani va mijoz ekrani); `kitchen.order_assembled` hodisasi boshqa ekranlarni yangilaydi.
  Future<void> assemble(KitchenTicket ticket) async {
    if (!canManage || _hidden.contains(ticket.uuid)) return;
    _hidden.add(ticket.uuid);
    _assembling.add(ticket.uuid);
    _notify();
    try {
      await service.assembled(ticket.uuid);
      // Yangilangan ro'yxat kelguncha yashirin turadi (yig'ilgan buyurtma ro'yxatdan ketadi yoki yig'ilgan deb keladi)
    } on ApiException catch (e) {
      _hidden.remove(ticket.uuid);
      _assembling.remove(ticket.uuid);
      _fail(e);
    } finally {
      _afterChange();
    }
  }

  // --- yordamchilar -----------------------------------------------------------------------------------------------

  /// Qatorni "tayyor" deb belgilash mumkin: pishayotgan, o'chirilmagan; ushlab turilgan oldindan buyurtma — faqat vaqti
  /// bo'lsa (P3-26: server uni yuborilgan deb ham belgilaydi).
  bool _canBump(KitchenLine l) => l.canBeReady;

  RecentBump _recentFor(KitchenTicket t, KitchenLine l) => RecentBump(
    orderUuid: t.uuid,
    code: t.code,
    lineId: l.id,
    title: l.title,
    quantityLabel: l.quantityLabel,
    at: _clock(),
  );

  void _addRecent(RecentBump entry) {
    _recent.removeWhere((RecentBump r) => r.lineId == entry.lineId);
    _recent.insert(0, entry);
    _pruneRecent();
  }

  void _pruneRecent() {
    final DateTime now = _clock();
    _recent.removeWhere((RecentBump r) => now.difference(r.at) > recentWindow);
    if (_recent.length > recentMax) {
      _recent.removeRange(recentMax, _recent.length);
    }
  }

  /// Server qaytargan chipta ro'yxatdagi eskisining o'rniga. Amal javobi yaratilgan model orqali o'qiladi va qatorning
  /// taom/kategoriyasini (sex yo'naltirishi uchun), kursini va og'irlik holatini bermasligi mumkin: ular eskisidan olinadi.
  void _replace(KitchenTicket? updated) {
    if (updated == null) return;
    final int i = _server.indexWhere(
      (KitchenTicket t) => t.uuid == updated.uuid,
    );
    if (i < 0) return;
    final Map<int, KitchenLine> was = <int, KitchenLine>{
      for (final KitchenLine l in _server[i].lines) l.id: l,
    };
    final KitchenTicket merged = updated.copyWith(
      // P6-14: amal javobi (yaratilgan model) navbat raqamini bermasligi mumkin: eskisidan olinadi
      queueNumber: _server[i].queueNumber,
      pickupStatus: updated.pickupStatus ?? _server[i].pickupStatus,
      // P6-25: stol tablichkasi ham yaratilgan modelda bo'lmasligi mumkin
      tableLabel: _server[i].tableLabel,
      brands: updated.brands.isEmpty ? _server[i].brands : updated.brands,
      lines: <KitchenLine>[
        for (final KitchenLine l in updated.lines)
          if (was[l.id] case final KitchenLine old)
            // P6-21/P6-25: kurs, og'irlik holati va mangal vaqti ham eskisidan (tayyor deyish ularni o'zgartirmaydi)
            (l.productId == null && l.categoryId == null
                    ? l.copyWith(
                        productId: old.productId,
                        categoryId: old.categoryId,
                      )
                    : l)
                .copyWith(
                  courseNo: old.courseNo,
                  weightStatus: old.weightStatus,
                  waitMinutes: old.waitMinutes,
                  // P6-31: kombo konteksti yaratilgan modelda yo'q
                  combo: old.combo,
                  // P6-55: the brand badge (the generated model drops it too)
                  brand: old.brand,
                )
          else
            l,
      ],
    );
    _server = List<KitchenTicket>.of(_server)..[i] = merged;
  }

  void _fail(ApiException e) {
    final String message = e.isNetworkError
        ? "Aloqa yo'q: o'zgarish saqlanmadi. Qayta urinib ko'ring."
        : e.message;
    if (!_notices.isClosed) _notices.add(BoardNotice(message));
  }

  /// Har amaldan keyin ro'yxat server bilan solishtiriladi (buyurtma oshxonadan chiqqan bo'lishi mumkin).
  void _afterChange() {
    _notify();
    if (!_disposed) _scheduleEventRefresh();
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    selection?.removeListener(_onSelection);
    _pollTimer?.cancel();
    _debounce?.cancel();
    _paced?.dispose();
    unawaited(_eventSub?.cancel());
    unawaited(_heartbeatSub?.cancel());
    unawaited(_resubSub?.cancel());
    unawaited(_resumeSub?.cancel());
    final RealtimeStatusListener? l = _statusListener;
    if (l != null) realtime?.changes.removeListener(l);
    unawaited(_notices.close());
    super.dispose();
  }
}

typedef RealtimeStatusListener = VoidCallback;
