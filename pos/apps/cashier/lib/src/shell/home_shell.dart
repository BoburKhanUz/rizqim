import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_hardware/pos_hardware.dart';
import 'package:pos_ui/pos_ui.dart';
import 'package:rizqim_api/rizqim_api.dart';

import '../features/billing/billing_page.dart';
import '../features/billing/cashier_ui.dart'
    show hideChangeMessage, showPosMessage;
import '../features/billing/qr_offline_guard.dart';
import '../features/billing/receipts.dart' show madeElsewhere;
import '../features/order/kitchen_missed_banner.dart';
import '../features/order/kitchen_tickets.dart';
import '../features/queue/kitchen_output_texts.dart';
import '../features/settings/zaxira_card.dart' show ExportOutcome, runExport;
import '../printing/offline_summary.dart';
import '../services.dart';
import 'cashier_shortcuts.dart';
import 'destinations.dart';
import 'limited_mode.dart';
import 'plan_gate.dart';
import 'pos_scope.dart';
import 'top_bar.dart';
import 'update_notice.dart';

/// Ish ekrani (PIN bilan kirilgan, bootstrap yuklangan): yuqori panel, navigatsiya (keng ekranda chapda rail, torda
/// pastda) va bo'lim sahifasi. Bir marta ochilgan bo'lim holati saqlanadi (IndexedStack), ko'rilmagani qurilmaydi.
///
/// Smena holati: `shift.changed` (shu terminal) yoki real-time qayta ulanganda `GET /pos/shifts/current` qayta
/// so'raladi va yuqori paneldagi belgi yangilanadi.
///
/// P3-31: tepada internetsiz rejim lentasi ([LimitedModeBanner]); offlayn to'langan schyotlarning sotuv cheki
/// navbat serverga yetgach shu yerda chop etiladi (to'lov paytida faqat pre-check bor edi: fiskal bo'lmagan to'lov
/// kvitansiyasi chiqmaydi, POS_SPEC 2.11). Ro'yxat qurilmada saqlanadi ([PosOffline.salesToPrint]): chek faqat haqiqatan
/// chiqqanda belgilanadi, chek hali chiqmagan bo'lsa keyingi sinxronlashda, chek tayyor bo'lganda
/// (`fiscal.receipt_updated`) yoki kirishda yana uriniladi; qayta kirishda eski cheklar qayta chiqmaydi.
///
/// Chek printeriga ketgan hujjat chiqmasa (qog'oz tugadi) — "Chek chop etilmadi" banneri, "Qayta urinish" bilan.
class HomeShell extends StatefulWidget {
  const HomeShell({
    super.key,
    required this.services,
    required this.terminal,
    this.realtime,
    this.initial,
  });

  final CashierServices services;
  final PairedTerminal terminal;
  final PosRealtime? realtime;

  /// `null` — filial formatining birinchi ekrani (P6-12: tez kassa yoki zal xaritasi).
  final CashierDestination? initial;

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  late CashierDestination _current =
      widget.initial ?? CashierDestination.firstFor(widget.services.session);
  final Set<CashierDestination> _visited = <CashierDestination>{};
  final List<StreamSubscription<Object?>> _subs =
      <StreamSubscription<Object?>>[];
  late final PlanRefresher _plan = PlanRefresher(widget.services.session);

  PosSession get _session => widget.services.session;

  @override
  void initState() {
    super.initState();
    _visited.add(_current);
    widget.services.billPrints.onProblem = (String message) {
      final BuildContext? ctx = _scopeContext;
      if (ctx != null && ctx.mounted) showPosMessage(ctx, message);
    };
    _subs.add(_session.changes.listen((_) => _rebuild()));
    // P4-21: the plan is read again now and then, so paying the invoice opens the locks and removes the notice
    _plan.start();
    final PosOffline? offline = widget.services.data.offline;
    if (offline != null) {
      _subs.add(
        offline.synced.listen((List<SyncOperation> ops) {
          unawaited(_printSynced());
          // P3-35: lines kept at the server's price: the till's totals were not the server's
          final List<PosSyncPriceNotice> notices = PosSyncPriceNotice.of(ops);
          if (notices.isNotEmpty && mounted) {
            setState(() => _priceNotices.addAll(notices));
          }
        }),
      );
      // M5 S4: a long outage with a queue: once per outage the till offers to save the queue to a file
      _subs.add(offline.changes.listen(_offerExport));
      // Sales synced before this sign-in whose receipt did not print yet
      WidgetsBinding.instance.addPostFrameCallback(
        (_) => unawaited(_printSynced()),
      );
    }
    // M5 S5: the full notice at app start (once per run), when the server says the version is below the minimum
    final PosReleaseRepository? releases = widget.services.releases;
    if (releases != null) {
      _subs.add(releases.changes.listen((_) => _startNotice()));
      WidgetsBinding.instance.addPostFrameCallback((_) => _startNotice());
    }
    final PosRealtime? rt = widget.realtime;
    if (rt != null) {
      _subs
        ..add(
          rt.events.listen((PosEvent e) {
            if (e is PosShiftChanged &&
                (e.deviceUuid == null ||
                    e.deviceUuid == widget.terminal.device.uuid)) {
              unawaited(_reloadShift());
            }
            if (e is PosFiscalReceiptUpdated) unawaited(_printSynced());
            // P6: the waiter's bill requests print in TerminalHome (review C2: the locked till prints them too)
          }),
        )
        ..add(rt.resubscribed.listen((_) => unawaited(_reloadShift())));
    }
  }

  @override
  void dispose() {
    widget.services.billPrints.onProblem = null;
    _plan.dispose();
    for (final StreamSubscription<Object?> s in _subs) {
      unawaited(s.cancel());
    }
    super.dispose();
  }

  void _rebuild() {
    if (mounted) setState(() {});
  }

  /// M5 S5: once per run, the home screen shows the `update_required` notice ("Davom etish" closes it). Review M1:
  /// only while the shell is the top route; read under a payment or another page, it waits until the cashier is back.
  void _startNotice() {
    final CashierServices s = widget.services;
    if (!mounted || s.startNoticeShown) return;
    if (s.releases?.notice?.isRequired != true) return;
    if (!updateNoticeCanOpen(context, s)) {
      _noticeDeferred = true;
      return;
    }
    _noticeDeferred = false;
    s.startNoticeShown = true;
    unawaited(showUpdateRequiredNotice(context, s));
  }

  bool _noticeDeferred = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // Depends on the route's "is current": a page popped back to the shell brings the deferred start notice
    final bool current = ModalRoute.isCurrentOf(context) != false;
    if (_noticeDeferred && current) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _startNotice());
    }
  }

  bool _exportOffered = false;

  /// M5 S4: a non-blocking message (never a dialog) at the first status past the alert of an outage; it comes again
  /// only after the outage has ended.
  void _offerExport(OfflineStatus status) {
    final SyncExporter? exporter = widget.services.exporter;
    if (exporter == null) return;
    if (status.level == OfflineLevel.none) {
      _exportOffered = false;
      return;
    }
    if (_exportOffered || exporter.offerFor(status) != SyncExportOffer.outage) {
      return;
    }
    final ScaffoldMessengerState? messenger = _scopeContext == null
        ? null
        : ScaffoldMessenger.maybeOf(_scopeContext!);
    if (messenger == null) return;
    _exportOffered = true;
    // The same moment, once per outage: the short summary slip (a printer problem is only a message)
    unawaited(() async {
      final SummaryPrintOutcome out = await printOfflineSummary(
        widget.services,
      );
      if (out.ok || !mounted) return;
      messenger.showSnackBar(
        SnackBar(
          content: Text(out.text),
          duration: const Duration(seconds: 15),
        ),
      );
    }());
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(
        SnackBar(
          content: const Text(
            "Internet uzoq vaqtdan beri yo'q. Yuborilmagan yozuvlarni faylga saqlab qo'yish mumkin.",
          ),
          duration: const Duration(seconds: 30),
          action: SnackBarAction(
            label: 'Faylga saqlash',
            onPressed: () => unawaited(() async {
              final ExportOutcome out = await runExport(exporter);
              messenger
                ..hideCurrentSnackBar()
                ..showSnackBar(
                  SnackBar(
                    content: Text(out.text),
                    duration: const Duration(seconds: 15),
                  ),
                );
            }()),
          ),
        ),
      );
  }

  Future<void> _reloadShift() async {
    try {
      final PosShiftWithReport current = await widget.services.data.shifts
          .current();
      _session.updateShift(current.shift?.toSummary());
    } on PosException {
      // Aloqa yo'q yoki ruxsat yo'q: oldingi holat qoladi
    }
  }

  /// Offlayn to'langan va serverga yetgan schyotlarning sotuv cheki: chiqqani ro'yxatdan olinadi (bir marta).
  final Set<String> _printing = <String>{};
  bool _printingSales = false;

  Future<void> _printSynced() async {
    final PosData data = widget.services.data;
    final PosOffline? offline = data.offline;
    if (offline == null || _printingSales || offline.active) return;
    _printingSales = true;
    try {
      for (final PosOfflineSale sale in offline.salesToPrint) {
        if (_printing.contains(sale.opId)) continue;
        try {
          final PosBilling billing = await data.billing.bills(sale.orderUuid);
          final PosOrder order = await data.orders.get(sale.orderUuid);
          for (final PosBill bill in billing.bills) {
            if (bill.uuid != sale.billUuid) continue;
            if (bill.fiscal.status == 'failed') {
              // Audit F5: the tax provider refused the receipt: asked again for a day (the owner may retry it), then
              // the sale leaves the list (the receipt prints from "Navbat" → closed orders once issued)
              await offline.saleFailed(sale.opId);
              continue;
            }
            final PosFiscalReceiptDetail? receipt = bill.fiscal.receipt;
            if (bill.fiscal.isWithdrawn ||
                (receipt != null && madeElsewhere(receipt))) {
              // Never comes, or the guest has the paper of another device: nothing to print here
              await offline.salePrinted(sale.opId);
              continue;
            }
            // Not issued yet: tried again on the receipt event, the next sync or sign-in
            if (bill.fiscal.status != 'issued') continue;
            final BuildContext? ctx = _scopeContext;
            if (ctx == null || !ctx.mounted) return;
            final PrintJob? job = await printSale(
              ctx,
              bill,
              order,
              refunds: billing.refunds,
            );
            if (job == null) continue;
            _printing.add(sale.opId);
            // Marked only once it is on paper (paper out: the banner's retry finishes it)
            unawaited(
              job.done.then((PrintJob j) async {
                _printing.remove(sale.opId);
                if (j.status == PrintJobStatus.done) {
                  await offline.salePrinted(sale.opId);
                }
              }),
            );
          }
        } on PosException {
          // The receipt stays on the server ("Navbat" → closed orders: print it from there); tried again later
        }
      }
    } finally {
      _printingSales = false;
    }
  }

  BuildContext? _scopeContext;

  /// Offlayn sotilgan, serverda boshqa narxda saqlangan qatorlar (kassir "Tushunarli" bosguncha ko'rinadi).
  final List<PosSyncPriceNotice> _priceNotices = <PosSyncPriceNotice>[];

  /// The cashier's own way to a section: the next guest's bill may be there, so the change of the one before goes.
  /// [_go] alone also brings back to the hall after a payment, which is where the change is to be read.
  void _pick(CashierDestination d) {
    hideChangeMessage();
    _go(d);
  }

  void _go(CashierDestination d) {
    // P6-12: no hall map in the counter mode — "back to the hall" is back to the counter
    if (d == CashierDestination.floor &&
        !d.visibleFor(_session) &&
        CashierDestination.counter.visibleFor(_session)) {
      d = CashierDestination.counter;
    }
    if (!d.visibleFor(_session)) return;
    setState(() {
      _current = d;
      _visited.add(d);
    });
  }

  /// L review 2 #1: the stations nobody tells of an order, in words ('' none, or an older server).
  String _silentStations() {
    final List<PosStationOutput> silent = silentStations(
      widget.services.session.bootstrap?.kitchenOutput ??
          const <PosStationOutput>[],
    );
    return silent.isEmpty ? '' : silentStationsText(silent);
  }

  @override
  Widget build(BuildContext context) {
    final List<CashierDestination> visible = <CashierDestination>[
      for (final CashierDestination d in CashierDestination.values)
        if (d.visibleFor(_session)) d,
    ];
    if (!visible.contains(_current)) _current = visible.first;
    final int index = visible.indexOf(_current);
    return PosScope(
      services: widget.services,
      realtime: widget.realtime,
      navigate: _go,
      child: LayoutBuilder(
        builder: (BuildContext context, BoxConstraints box) {
          _scopeContext = context;
          final bool wide = box.maxWidth >= 720;
          final Widget stack = IndexedStack(
            index: index,
            children: <Widget>[
              for (final CashierDestination d in visible)
                _visited.contains(d)
                    ? KeyedSubtree(
                        key: ValueKey<CashierDestination>(d),
                        // A hidden tab holds no focus and fires no key; the shown one owns the focus
                        child: PosShortcutActivity(
                          active: d == _current,
                          child: PosShortcutPage(
                            actions: const <Type, Action<Intent>>{},
                            child: d.page(),
                          ),
                        ),
                      )
                    : const SizedBox.shrink(),
            ],
          );
          final Widget pages = Column(
            children: <Widget>[
              // P4-21: an unpaid invoice, in plain words; the till keeps working
              const PlanNoticeBanner(),
              // M5 S5: a new version; red and permanent when required, once a day on the hall map when available
              UpdateBannerSlot(
                services: widget.services,
                showAvailable: _current == CashierDestination.floor,
              ),
              const LimitedModeBanner(),
              // Review P6 wave 4 (C3): money taken offline over a QR the provider paid — give it back
              const QrOfflineReturnBanner(),
              if (_priceNotices.isNotEmpty)
                SyncPriceBanner(
                  notices: _priceNotices,
                  onDismiss: () => setState(_priceNotices.clear),
                ),
              // L review 2 #1: kitchen tickets that did not come out by themselves, and a station that has nothing
              KitchenMissedBanner(
                service: widget.services.kitchenTickets,
                bootstrap: () => widget.services.session.bootstrap,
              ),
              SilentStationBanner(text: _silentStations()),
              KitchenPrintBanner(
                issues: KitchenPrintIssues.receiptsOf(widget.services.printing),
                title: 'Chek chop etilmadi',
              ),
              // P6-32: a sticker that did not print never stops the sale: a plain warning with a retry
              KitchenPrintBanner(
                issues: KitchenPrintIssues.labelsOf(widget.services.printing),
                title: 'Stiker chop etilmadi',
              ),
              Expanded(child: stack),
            ],
          );
          final Widget shell = Scaffold(
            appBar: PosTopBar(compact: box.maxWidth < 1000),
            body: wide
                ? Row(
                    children: <Widget>[
                      NavigationRail(
                        selectedIndex: index,
                        labelType: NavigationRailLabelType.all,
                        minWidth: 88,
                        groupAlignment: -1,
                        onDestinationSelected: (int i) => _pick(visible[i]),
                        destinations: <NavigationRailDestination>[
                          for (final CashierDestination d in visible)
                            NavigationRailDestination(
                              icon: Icon(d.icon),
                              selectedIcon: Icon(d.selectedIcon),
                              label: Text(d.label),
                            ),
                        ],
                      ),
                      const VerticalDivider(width: 1),
                      Expanded(child: pages),
                    ],
                  )
                : pages,
            bottomNavigationBar: wide
                ? null
                : NavigationBar(
                    selectedIndex: index,
                    onDestinationSelected: (int i) => _pick(visible[i]),
                    destinations: <NavigationDestination>[
                      for (final CashierDestination d in visible)
                        NavigationDestination(
                          icon: Icon(d.icon),
                          selectedIcon: Icon(d.selectedIcon),
                          label: d.label,
                        ),
                    ],
                  ),
          );
          return CashierShortcuts(
            actions: <Type, Action<Intent>>{
              PosFloorIntent: PosShortcutAction<PosFloorIntent>(
                (_) => _pick(CashierDestination.floor),
              ),
              PosSectionIntent: PosShortcutAction<PosSectionIntent>((
                PosSectionIntent i,
              ) {
                if (i.index < visible.length) _pick(visible[i.index]);
              }),
            },
            child: shell,
          );
        },
      ),
    );
  }
}
