import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_core/pos_core.dart';
import 'package:pos_data/pos_data.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../common/modules.dart';
import '../common/notices.dart';
import '../features/alerts/waiter_alerts.dart';
import '../features/hostess/hostess_page.dart';
import '../features/me/clock_controller.dart';
import '../features/me/my_tips_page.dart';
import '../features/rooms/rooms_page.dart';
import '../lan/lan_dialog.dart';
import '../lan/waiter_lan.dart';
import '../services.dart';
import 'connection_indicator.dart';
import 'kitchen_silence.dart';
import 'plan_notice.dart';
import 'unpair_dialog.dart';
import 'update_notice.dart';
import 'waiter_scope.dart';

/// Ofitsiantning ish ekrani (telefon): yuqorida kim kirgani, filial, aloqa belgisi, qulf va menyu; ostida "Mening
/// xonalarim" ([RoomsPage], P3-25).
///
/// P6 2-to'lqin (faqat modul yoqilganda): hostes stoli ([HostessPage]; hostes uchun bosh sahifa, menejerga pastdagi
/// yorliq), "Mening choy pulim", "Ishga keldim / Ishdan ketdim" va real-time xabarlar ([WaiterAlerts]).
class HomeShell extends StatefulWidget {
  const HomeShell({super.key, required this.services, this.realtime, this.lan});

  final WaiterServices services;
  final PosRealtime? realtime;

  /// P6 lokal ko'prik (belgi bosilsa — uning oynasi).
  final WaiterLan? lan;

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  late final StreamSubscription<PosSessionPhase> _sub;
  late final PlanRefresher _plan = PlanRefresher(widget.services.session);
  late final ClockController _clock = ClockController(
    data: widget.services.data,
  );

  /// Pastki yorliq: 0 — xonalar, 1 — hostes stoli (faqat ikkalasi bo'lsa).
  late int _tab = _session.isHostess ? 1 : 0;

  PosSession get _session => widget.services.session;

  @override
  void initState() {
    super.initState();
    _sub = _session.changes.listen((_) {
      if (mounted) setState(() {});
    });
    // P4-21: the plan is read again now and then, so paying the invoice removes the notice
    _plan.start();
    if (_session.clockOn) unawaited(_clock.refresh());
    // M5 S5: the full notice at app start (once per run), when the server says the version is below the minimum
    final PosReleaseRepository? releases = widget.services.releases;
    if (releases != null) {
      _releaseSub = releases.changes.listen((_) => _startNotice());
      WidgetsBinding.instance.addPostFrameCallback((_) => _startNotice());
    }
  }

  StreamSubscription<Object?>? _releaseSub;

  /// M5 S5: once per run, the home screen shows the `update_required` notice ("Davom etish" closes it). Review M1:
  /// only while the home screen is the top route; read under an order or another page, it waits until the phone is
  /// back home.
  void _startNotice() {
    final WaiterServices s = widget.services;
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
    // Depends on the route's "is current": a page popped back home brings the deferred start notice
    final bool current = ModalRoute.isCurrentOf(context) != false;
    if (_noticeDeferred && current) {
      WidgetsBinding.instance.addPostFrameCallback((_) => _startNotice());
    }
  }

  @override
  void dispose() {
    _plan.dispose();
    _clock.dispose();
    unawaited(_sub.cancel());
    unawaited(_releaseSub?.cancel());
    super.dispose();
  }

  /// Hostes stoli bor, xonalar (buyurtmalar) ham: ikki yorliq.
  bool get _hostess => _session.hostessDeskOn;

  /// Hostes roli buyurtma olmaydi: faqat hostes stoli (xonalar yorlig'i — ko'rish uchun).
  bool get _rooms => _session.can(PosPermissions.ordersView);

  Future<void> _toggleClock(
    BuildContext context, {
    required bool clockIn,
  }) async {
    if (!clockIn) {
      final bool? yes = await showDialog<bool>(
        context: context,
        builder: (BuildContext context) => AlertDialog(
          title: const Text('Ishdan ketdingizmi?'),
          content: const Text(
            "Ish vaqtingiz shu daqiqada yopiladi. Ochiq stollaringiz bo'lsa, ularni boshqa ofitsiantga bering.",
          ),
          actions: <Widget>[
            RzButton(
              label: 'Yopish',
              variant: RzButtonVariant.ghost,
              onPressed: () => Navigator.of(context).pop(false),
            ),
            RzButton(
              label: 'Ishdan ketdim',
              onPressed: () => Navigator.of(context).pop(true),
            ),
          ],
        ),
      );
      if (yes != true) return;
    }
    final ({String text, bool error}) r = await _clock.toggle(clockIn: clockIn);
    if (context.mounted) showNotice(context, r.text, error: r.error);
  }

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final String name = _session.staffName ?? '';
    final String place = <String>[
      StaffRole.labelOf(_session.staffRole ?? ''),
      ?_session.branchName,
    ].join(' · ');
    return WaiterScope(
      services: widget.services,
      realtime: widget.realtime,
      child: Scaffold(
        appBar: AppBar(
          toolbarHeight: 64,
          automaticallyImplyLeading: false,
          title: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              Text(name, maxLines: 1, overflow: TextOverflow.ellipsis),
              Text(
                place,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: RzType.footnote.copyWith(color: c.fgMuted),
              ),
            ],
          ),
          actions: <Widget>[
            // P6: the bridge's keys arrive after the bootstrap: the tap appears with them
            ListenableBuilder(
              listenable: widget.lan ?? const _NoLan(),
              builder: (BuildContext context, _) => ConnectionIndicator(
                realtime: widget.realtime,
                connectivity: widget.services.data.connectivity,
                pollSeconds: widget.services.pollInterval.inSeconds,
                compact: true,
                onTap: widget.lan == null || !widget.lan!.link.available
                    ? null
                    : () => unawaited(LanDialog.show(context, widget.lan!)),
              ),
            ),
            const SizedBox(width: 4),
            SyncBadge(connectivity: widget.services.data.connectivity),
            IconButton(
              tooltip: 'Ekranni qulflash',
              icon: const Icon(Icons.lock_outline_rounded),
              onPressed: () => unawaited(_session.lock()),
            ),
            if (_session.canUnpair || _session.tipsOn || _session.clockOn)
              Builder(
                // Under the WaiterScope: the tips page opens with it
                builder: (BuildContext menuContext) => ListenableBuilder(
                  listenable: _clock,
                  builder: (BuildContext _, _) => PopupMenuButton<String>(
                    tooltip: 'Menyu',
                    onSelected: (String v) {
                      if (v == 'unpair') {
                        unawaited(confirmUnpair(context, _session));
                      }
                      if (v == 'tips') {
                        unawaited(
                          WaiterScope.push<void>(
                            menuContext,
                            const MyTipsPage(),
                          ),
                        );
                      }
                      if (v == 'clock_in' || v == 'clock_out') {
                        unawaited(
                          _toggleClock(context, clockIn: v == 'clock_in'),
                        );
                      }
                    },
                    itemBuilder: (BuildContext context) => <PopupMenuEntry<String>>[
                      if (_session.clockOn)
                        _clock.clockedIn
                            ? PopupMenuItem<String>(
                                value: 'clock_out',
                                height: 52,
                                enabled: !_clock.busy,
                                child: ListTile(
                                  leading: const Icon(Icons.logout_rounded),
                                  title: const Text('Ishdan ketdim'),
                                  subtitle: _clock.since == null
                                      ? null
                                      : Text(
                                          '${storeHm(_clock.since!)} dan ishdasiz',
                                        ),
                                ),
                              )
                            : PopupMenuItem<String>(
                                value: 'clock_in',
                                height: 52,
                                enabled: !_clock.busy,
                                child: const ListTile(
                                  leading: Icon(Icons.login_rounded),
                                  title: Text('Ishga keldim'),
                                ),
                              ),
                      if (_session.tipsOn)
                        const PopupMenuItem<String>(
                          value: 'tips',
                          height: 52,
                          child: ListTile(
                            leading: Icon(Icons.volunteer_activism_outlined),
                            title: Text('Mening choy pulim'),
                          ),
                        ),
                      if (_session.canUnpair)
                        PopupMenuItem<String>(
                          value: 'unpair',
                          child: ListTile(
                            leading: Icon(
                              Icons.link_off_rounded,
                              color: c.dangerSoftFg,
                            ),
                            title: Text(
                              'Terminalni uzish',
                              style: TextStyle(color: c.dangerSoftFg),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
            const SizedBox(width: 4),
          ],
        ),
        body: WaiterAlerts(
          child: Column(
            children: <Widget>[
              // P4-21: an unpaid invoice, in plain words; taking orders is never blocked
              PlanNoticeBanner(
                session: widget.services.session,
                now: widget.services.now,
              ),
              // M5 S5: a new version; red and permanent when required, once a day when available
              UpdateBannerSlot(services: widget.services),
              // LR review: the food they send is on nobody's paper
              if (_rooms)
                KitchenSilenceStrip(
                  kitchen: widget.services.data.kitchenTickets,
                ),
              // P6-23: a waiter who has not clocked in yet sees it at once
              if (_session.clockOn)
                ListenableBuilder(
                  listenable: _clock,
                  builder: (BuildContext context, _) => _clock.clockedIn
                      ? const SizedBox.shrink()
                      : _ClockStrip(
                          busy: _clock.busy,
                          onClockIn: () =>
                              unawaited(_toggleClock(context, clockIn: true)),
                        ),
                ),
              Expanded(child: _body()),
            ],
          ),
        ),
        bottomNavigationBar: _hostess && _rooms
            ? NavigationBar(
                selectedIndex: _tab,
                height: 64,
                onDestinationSelected: (int i) => setState(() => _tab = i),
                destinations: const <NavigationDestination>[
                  NavigationDestination(
                    icon: Icon(Icons.meeting_room_outlined),
                    selectedIcon: Icon(Icons.meeting_room),
                    label: 'Xonalar',
                  ),
                  NavigationDestination(
                    icon: Icon(Icons.room_preferences_outlined),
                    selectedIcon: Icon(Icons.room_preferences),
                    label: 'Hostes',
                  ),
                ],
              )
            : null,
      ),
    );
  }

  Widget _body() {
    if (_hostess && (!_rooms || _tab == 1)) return const HostessPage();
    return const RoomsPage();
  }
}

/// "Ish vaqtingiz belgilanmagan — Ishga keldim" (P6-23, `staff_pay.clock` yoqilgan filialda).
class _ClockStrip extends StatelessWidget {
  const _ClockStrip({required this.busy, required this.onClockIn});

  final bool busy;
  final VoidCallback onClockIn;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    // Large text: the button goes under the words, else they break in the middle
    final bool stacked = MediaQuery.textScalerOf(context).scale(1) > 1.15;
    final Widget text = Row(
      children: <Widget>[
        Icon(Icons.schedule, color: c.infoSoftFg),
        const SizedBox(width: 10),
        Expanded(
          child: Text(
            'Ish vaqtingiz belgilanmagan.',
            style: RzType.body.copyWith(color: c.infoSoftFg),
          ),
        ),
      ],
    );
    final Widget button = RzButton(
      label: 'Ishga keldim',
      size: RzButtonSize.lg,
      loading: busy,
      fullWidth: stacked,
      onPressed: busy ? null : onClockIn,
    );
    return Material(
      color: c.infoSoft,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 12, 8),
        child: stacked
            ? Column(
                mainAxisSize: MainAxisSize.min,
                children: <Widget>[text, const SizedBox(height: 8), button],
              )
            : Row(
                children: <Widget>[
                  Expanded(child: text),
                  const SizedBox(width: 8),
                  button,
                ],
              ),
      ),
    );
  }
}

/// No bridge: nothing ever changes.
class _NoLan implements Listenable {
  const _NoLan();

  @override
  void addListener(VoidCallback listener) {}

  @override
  void removeListener(VoidCallback listener) {}
}
