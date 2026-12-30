import 'dart:async';

import 'package:flutter/material.dart';
import 'package:pos_data/pos_data.dart';
import 'package:pos_ui/pos_ui.dart' show KeyboardScanListener;
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import 'app_config.dart';
import 'features/billing/cashier_ui.dart' show hideChangeMessage;
import 'services.dart';
import 'storage/journal_start.dart';
import 'shell/home_shell.dart';
import 'shell/idle_scope.dart';
import 'shell/limited_mode.dart';
import 'shell/pairing_screen.dart';
import 'shell/staff_sign_in_screen.dart';

/// Kassa ilovasi: ulanmagan — ulash, ulangan — PIN (ekran qulfi), PIN bilan kirilgan — bootstrap, so'ng ish ekrani
/// (zal, navbat, bronlar, nasiya, smena, sozlamalar). Mavzu — tizim, yorug' yoki qorong'i (xodim menyusida).
class CashierApp extends StatefulWidget {
  const CashierApp({super.key, required this.services});

  final CashierServices services;

  @override
  State<CashierApp> createState() => _CashierAppState();
}

class _CashierAppState extends State<CashierApp> {
  final GlobalKey<NavigatorState> _navigator = GlobalKey<NavigatorState>();

  @override
  Widget build(BuildContext context) {
    final CashierServices services = widget.services;
    return ValueListenableBuilder<ThemeMode>(
      valueListenable: services.settings,
      builder: (BuildContext context, ThemeMode mode, _) => MaterialApp(
        title: 'Kassa',
        debugShowCheckedModeBanner: false,
        navigatorKey: _navigator,
        theme: cashierTheme(RzTheme.light()),
        darkTheme: cashierTheme(RzTheme.dark()),
        themeMode: mode,
        // Navigator'dan yuqorida: dialoglardagi teginish ham hisoblanadi, chiqishda dialoglar yopiladi
        // P6 hardware: a keyboard-wedge barcode scanner anywhere in the app (CashierHardware.scans)
        builder: (BuildContext context, Widget? child) => KeyboardScanListener(
          onScan: services.hardware.scans.addKeyboard,
          child: StaffIdleScope(
            auth: services.auth,
            navigator: _navigator,
            idleTimeout: services.idleTimeout,
            changes: services.idleChanges,
            // Audit F3: the journal did not open: the till sells online and says why offline is off
            child: services.journalFailed
                ? JournalFailedBanner(child: child ?? const SizedBox.shrink())
                : child ?? const SizedBox.shrink(),
          ),
        ),
        home: AuthGate(services: services),
      ),
    );
  }
}

/// Rizqim mavzusi kassa uchun: ikonka tugmalari kamida 48px (barmoq bilan bosiladi), tanlangan variant (to'lov turi,
/// zal, sabab ...) rangi va chegarasi bilan ajralib turadi.
ThemeData cashierTheme(ThemeData base) {
  final RzColors c = base.extension<RzColors>()!;
  final Color chosen = Color.alphaBlend(c.brandSoft, c.surface);
  final Color plain = Color.alphaBlend(c.surface2, c.surface);
  // Dark theme's `line` is faint on its own fill: a button's edge needs a little more in both themes
  final Color edge = c.fg.withValues(alpha: 0.12);
  return base.copyWith(
    iconButtonTheme: IconButtonThemeData(
      style: IconButton.styleFrom(minimumSize: const Size.square(48)),
    ),
    chipTheme: base.chipTheme.copyWith(
      color: WidgetStateProperty.resolveWith(
        (Set<WidgetState> s) =>
            s.contains(WidgetState.selected) ? chosen : plain,
      ),
      checkmarkColor: c.brandSoftFg,
      labelStyle: RzType.body.copyWith(
        color: WidgetStateColor.resolveWith(
          (Set<WidgetState> s) => s.contains(WidgetState.disabled)
              ? c.fgSubtle
              : s.contains(WidgetState.selected)
              ? c.brandSoftFg
              : c.fg,
        ),
      ),
      // 48 px high with one line of text
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 13),
      side: WidgetStateBorderSide.resolveWith(
        (Set<WidgetState> s) => s.contains(WidgetState.selected)
            ? BorderSide(color: c.brand, width: 1.5)
            : BorderSide(color: edge, width: 1.5),
      ),
    ),
    // Six names side by side on a phone: "Sozlamalar" broke in the middle
    navigationBarTheme: base.navigationBarTheme.copyWith(
      labelTextStyle: WidgetStatePropertyAll<TextStyle>(
        RzType.caption.copyWith(letterSpacing: 0, color: c.fg),
      ),
    ),
    segmentedButtonTheme: SegmentedButtonThemeData(
      style: SegmentedButton.styleFrom(
        minimumSize: const Size(0, 48),
        foregroundColor: c.fg,
        selectedBackgroundColor: chosen,
        selectedForegroundColor: c.brandSoftFg,
      ),
    ),
    // The raised label is drawn at 75 %: 16 px gives 12
    inputDecorationTheme: base.inputDecorationTheme.copyWith(
      floatingLabelStyle: RzType.body.copyWith(fontSize: 16, color: c.fgMuted),
    ),
  );
}

/// [AuthSession] holatiga qarab ekranni almashtiradi (ulandi, server terminalni o'chirdi, "uzish" bosildi).
class AuthGate extends StatefulWidget {
  const AuthGate({super.key, required this.services});

  final CashierServices services;

  @override
  State<AuthGate> createState() => _AuthGateState();
}

class _AuthGateState extends State<AuthGate> {
  late final StreamSubscription<AuthEvent> _subscription;

  AuthSession get _auth => widget.services.auth;

  @override
  void initState() {
    super.initState();
    _subscription = _auth.events.listen((AuthEvent e) {
      if (e.kind == AuthEventKind.terminalPaired ||
          e.kind == AuthEventKind.terminalRevoked ||
          e.kind == AuthEventKind.terminalForgotten) {
        if (e.kind != AuthEventKind.terminalPaired) {
          widget.services.printing.clear();
          unawaited(widget.services.data.catalog.clear());
        }
        setState(() {});
      }
    });
  }

  @override
  void dispose() {
    unawaited(_subscription.cancel());
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final PairedTerminal? terminal = _auth.terminal;
    if (terminal == null) {
      // M5 S1: a till the server cut off keeps its unsent operations; the pairing screen says so
      return UnsentQueueNotice(
        offline: widget.services.data.offline,
        child: PairingScreen(
          auth: _auth,
          openUrl: widget.services.linkOpener,
          offline: widget.services.data.offline,
        ),
      );
    }
    return TerminalHome(
      key: ValueKey<String>(terminal.device.uuid),
      services: widget.services,
      terminal: terminal,
    );
  }
}

/// Ulangan terminal: real-time shu yerda yashaydi (PIN sessiyasidan mustaqil), xodim kirsa bootstrap va ish ekrani,
/// chiqsa PIN ekrani.
class TerminalHome extends StatefulWidget {
  const TerminalHome({
    super.key,
    required this.services,
    required this.terminal,
  });

  final CashierServices services;
  final PairedTerminal terminal;

  @override
  State<TerminalHome> createState() => _TerminalHomeState();
}

class _TerminalHomeState extends State<TerminalHome> {
  late final AppLifecycleListener _lifecycle;

  PosRealtime? _realtime;
  late final StreamSubscription<AuthEvent> _authSub;
  late final StreamSubscription<PosSessionPhase> _phaseSub;
  final List<StreamSubscription<Object?>> _rtSubs =
      <StreamSubscription<Object?>>[];
  Timer? _printPoll;
  bool _ownsReleases = false;
  late DateTime _lanReadAt = _s.now();

  /// Review P6 S5: the hub reads `GET /pos/lan` again at least this often while online.
  static const Duration lanRefreshEvery = Duration(minutes: 5);
  String? _notice;
  PosException? _bootstrapError;
  bool _loading = false;

  CashierServices get _s => widget.services;
  PosSession get _session => _s.session;

  @override
  void initState() {
    super.initState();
    // M2: back in the foreground (Android resume, a Windows window focused again): every screen re-reads at once
    _lifecycle = AppLifecycleListener(onResume: AppResume.notify);
    _realtime = _s.realtimeFactory?.call(_s.client, widget.terminal)?..start();
    _authSub = _s.auth.events.listen(_onAuth);
    _phaseSub = _session.changes.listen((_) {
      if (mounted) setState(() {});
    });
    _listenForTill();
    // M5 S5: the update notice is read once the till is paired (now and every 6 h); a notice only, never a gate
    if (_s.releases == null) {
      _ownsReleases = true;
      _s.releases = PosReleaseRepository.fromClient(
        _s.client,
        appVersion: AppConfig.fullVersion,
      );
      unawaited(_s.releases!.start());
    }
    if (_session.phase == PosSessionPhase.signedIn) unawaited(_loadBootstrap());
  }

  /// Review P6 hardware/LAN (C2, S5): what the paired till does whoever is signed in, its screen locked too: the
  /// waiter's bill prints (`bill.print_requested`, and the server's list of the ones it missed: on start, after the
  /// subscription comes back, on unlock and every [CashierServices.billPrintPoll]); the hub reads its LAN keys again
  /// on `pos.lan_changed`. Printers come from the last bootstrap (kept while locked) or the till's stored copy.
  void _listenForTill() {
    if (_s.printing.configs.isEmpty) {
      final PosBootstrap? stored = _s.data.offline?.storedBootstrap();
      if (stored != null) _configurePrinters(stored);
    }
    final PosRealtime? rt = _realtime;
    if (rt != null) {
      _rtSubs
        ..add(
          rt.events.listen((PosEvent e) {
            if (e is PosBillPrintRequested) {
              unawaited(_s.billPrints.handle(e.request));
            }
            // L review 2 #1: a kitchen ticket no till printed itself; the others learn of a silent till from the poll
            if (e is PosKitchenTicketRequested &&
                e.isFor(
                  _session.bootstrap?.device?.uuid ??
                      widget.terminal.device.uuid,
                )) {
              unawaited(_s.kitchenTickets.catchUp());
            }
            if (e is PosLanChanged) unawaited(_s.lan.refresh());
          }),
        )
        ..add(
          rt.resubscribed.listen((_) {
            unawaited(_s.billPrints.catchUp());
            unawaited(_s.kitchenTickets.catchUp());
            unawaited(_s.lan.refresh());
          }),
        );
    }
    final Duration? every = _s.billPrintPoll;
    if (every != null) {
      _printPoll = Timer.periodic(every, (_) {
        unawaited(_s.billPrints.catchUp());
        unawaited(_s.kitchenTickets.catchUp());
        // S5: the hub's device list and keys, every few minutes while online (a lost pos.lan_changed)
        final DateTime now = _s.now();
        if (now.difference(_lanReadAt) >= lanRefreshEvery &&
            (_s.data.offline?.connectivity.state.online ?? true)) {
          _lanReadAt = now;
          unawaited(_s.lan.refresh());
        }
      });
    }
    WidgetsBinding.instance.addPostFrameCallback((_) {
      unawaited(_s.billPrints.catchUp());
      unawaited(_s.kitchenTickets.catchUp());
    });
  }

  @override
  void dispose() {
    _printPoll?.cancel();
    // Unpaired (or the app closed): the version reads stop
    if (_ownsReleases) {
      _s.releases?.dispose();
      _s.releases = null;
    }
    for (final StreamSubscription<Object?> s in _rtSubs) {
      unawaited(s.cancel());
    }
    unawaited(_authSub.cancel());
    unawaited(_phaseSub.cancel());
    unawaited(_realtime?.dispose());
    _lifecycle.dispose();
    super.dispose();
  }

  void _onAuth(AuthEvent e) {
    switch (e.kind) {
      case AuthEventKind.terminalRevoked || AuthEventKind.terminalForgotten:
        hideChangeMessage();
        // Another terminal next: nothing of this one is sent again
        _s.lostRequests.ownedBy(null);
        return;
      case AuthEventKind.staffSignedIn:
        // Money review: the server scopes an Idempotency-Key by the person. The requests kept for a lost answer
        // belong to whoever made them: the same person back after a lock resends them, another person does not
        // (under their session the same key would be a new request: the payment recorded twice)
        _s.lostRequests.ownedBy(_session.staffId);
        _notice = null;
        unawaited(_loadBootstrap());
      case AuthEventKind.staffSignedOut:
        // Locked, by hand or by itself: a guest's change is not left on a screen anyone sees
        hideChangeMessage();
        // Review P6 hardware/LAN (C2): the printers stay (cleared on unpair): a locked till still prints the bills
        _bootstrapError = null;
        _notice = switch (e.reason) {
          'idle' => "Ekranga uzoq tegilmagani uchun ekran qulflandi. Davom etish uchun PIN tering.",
          'expired' ||
          'unauthorized' => 'Sessiya tugadi. PIN bilan qayta kiring.',
          // M5 S6-a: the PIN-less continuation after a restart is over
          'resume_ended' =>
            "Internet tiklandi: PIN'siz davom etish tugadi. PIN bilan kiring.",
          'resume_expired' => "PIN'siz davom etish muddati tugadi (PIN bilan kirilganidan 12 soat). PIN bilan kiring.",
          // M5 S6 (review 1 M2): the device clock went back while resumed
          'resume_clock' => "Qurilma soati orqaga surildi: PIN'siz davom etish to'xtatildi. PIN bilan kiring.",
          _ => null,
        };
      default:
        return;
    }
    if (mounted) setState(() {});
  }

  void _configurePrinters(PosBootstrap boot) => _s.printing.configure(
    boot.printers,
    stationlessPrinterId: boot.stationlessPrinterId,
  );

  /// `GET /pos/bootstrap`, so'ng printerlar va menyu (kesh) tayyorlanadi.
  Future<void> _loadBootstrap() async {
    if (_loading) return;
    setState(() {
      _loading = true;
      _bootstrapError = null;
    });
    try {
      final PosBootstrap boot = await _session.loadBootstrap();
      _configurePrinters(boot);
      // C2: what came while the screen was locked (or before this sign-in)
      unawaited(_s.billPrints.catchUp());
      unawaited(_s.kitchenTickets.catchUp());
      // P6 hardware: the till's own second screen (Sunmi D2) shows the cart without the server
      if (_s.hardware.android) {
        unawaited(
          _s.hardware.startCustomerScreen(
            _s.data.displayFeed,
            storeName: boot.store.name,
          ),
        );
      }
      // Menyu fonda: ish ekrani uni kutmaydi (buyurtma muharriri o'zi kutadi)
      unawaited(
        _s.data.catalog
            .load(PosChannel.hall, menuVersion: boot.menuVersion)
            .then<void>((_) {}, onError: (Object _) {}),
      );
      // P3-31: the takeaway menu too, so the till can sell walk-ins through an outage
      if (_s.data.offline != null) {
        unawaited(
          _s.data.catalog
              .load(PosChannel.takeaway, menuVersion: boot.menuVersion)
              .then<void>((_) {}, onError: (Object _) {}),
        );
      }
    } on PosException catch (e) {
      _bootstrapError = e;
    } finally {
      _loading = false;
      if (mounted) setState(() {});
    }
  }

  @override
  Widget build(BuildContext context) {
    switch (_session.phase) {
      case PosSessionPhase.ready:
        return HomeShell(
          services: _s,
          terminal: widget.terminal,
          realtime: _realtime,
        );
      case PosSessionPhase.signedIn:
        return _BootstrapView(
          error: _bootstrapError,
          onRetry: () => unawaited(_loadBootstrap()),
          onSignOut: () => unawaited(_session.lock()),
        );
      case PosSessionPhase.locked || PosSessionPhase.unpaired:
        return StaffSignInScreen(
          auth: _s.auth,
          terminal: widget.terminal,
          realtime: _realtime,
          connectivity: _s.data.connectivity,
          notice: _notice,
          clock: _s.clock,
          session: _session,
        );
    }
  }
}

/// PIN'dan keyin bootstrap yuklanmoqda (yoki xato: qayta urinish, chiqish).
class _BootstrapView extends StatelessWidget {
  const _BootstrapView({
    required this.error,
    required this.onRetry,
    required this.onSignOut,
  });

  final PosException? error;
  final VoidCallback onRetry;
  final VoidCallback onSignOut;

  @override
  Widget build(BuildContext context) {
    final RzColors c = context.rz;
    final PosException? e = error;
    return Scaffold(
      body: Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 440),
            child: e == null
                ? Column(
                    mainAxisSize: MainAxisSize.min,
                    children: <Widget>[
                      const CircularProgressIndicator(),
                      const SizedBox(height: 16),
                      Text(
                        'Kassa tayyorlanmoqda…',
                        style: RzType.headline.copyWith(color: c.fg),
                      ),
                    ],
                  )
                : Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: <Widget>[
                      InlineError(
                        message: e.isNetworkError
                            ? "Aloqa yo'q: kassa sozlamalarini yuklab bo'lmadi."
                            : e.message,
                        onRetry: onRetry,
                      ),
                      const SizedBox(height: 12),
                      RzButton(
                        label: 'Chiqish',
                        icon: Icons.lock_outline_rounded,
                        variant: RzButtonVariant.ghost,
                        onPressed: onSignOut,
                      ),
                    ],
                  ),
          ),
        ),
      ),
    );
  }
}
