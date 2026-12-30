import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';
import 'package:rizqim_core/rizqim_core.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../platform/courier_platform.dart';
import '../../platform/location_shift.dart';
import '../../platform/offer_readiness.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/navigation.dart';
import '../../shell/notice.dart';
import '../../shell/takeover.dart';
import '../cash/routes.dart';
import '../onboarding/location_page.dart';
import '../onboarding/offer_signal_card.dart';
import '../onboarding/routes.dart';
import '../orders/delivery_words.dart';
import '../orders/routes.dart';
import '../orders/work_widgets.dart';
import 'location_card.dart';

/// Coming to work and going home. A section of the shell (no `Scaffold`). Both are the server's to answer: without a
/// connection nothing is pretended. Before the start the phone is asked whether an offer could be heard on it.
///
/// A shift that waits on this phone (`needs_reassign`: its session had ended) goes on with the same start.
class ShiftPage extends StatefulWidget {
  const ShiftPage({super.key});

  @override
  State<ShiftPage> createState() => _ShiftPageState();
}

class _ShiftPageState extends State<ShiftPage> {
  late final AppLifecycleListener _lifecycle;
  CourierPlatform? _platform;
  OfferReadiness? _readiness;
  bool _busy = false;
  String? _error;

  /// The store has refused to start without a location ([LocationCard] says what is missing).
  bool _noLocation = false;

  @override
  void initState() {
    super.initState();
    // Back from the system's settings
    _lifecycle = AppLifecycleListener(onResume: () => unawaited(_check()));
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_platform != null) return;
    _platform = PlatformScope.of(context);
    unawaited(_check());
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    super.dispose();
  }

  Future<OfferReadiness> _check() async {
    final OfferReadiness now = await _platform!.offers.check();
    if (mounted) setState(() => _readiness = now);
    return now;
  }

  ShiftStartVerdict _verdict(CourierStore store, OfferReadiness readiness) =>
      shiftStartVerdict(
        offerMode: store.settings?.offerMode.code ?? '',
        readiness: readiness,
      );

  Future<void> _start(CourierStore store) async {
    if (_busy) return;
    final AppL10n tr = context.tr;
    setState(() {
      _busy = true;
      _error = null;
      _noLocation = false;
    });
    String? error;
    var takeOver = false;
    var noLocation = false;
    // As the phone is now, not as it was when the page opened
    final OfferReadiness readiness = await _check();
    if (_verdict(store, readiness) != ShiftStartVerdict.refuse && mounted) {
      final bool followed = ShiftLocation.of(context).tracked;
      final bool? location = await locationForShift(context);
      try {
        await store.startShift(
          notificationsEnabled: readiness.notificationsEnabled,
          locationEnabled: location,
        );
        // It became known only now that the store follows its couriers: the explanation comes right after
        if (!followed && mounted && ShiftLocation.of(context).shouldAsk) {
          unawaited(Navigator.of(context).pushNamed<Object?>(locationRoute));
        }
      } on CourierApiException catch (e) {
        takeOver = e.canTakeOver;
        if (!takeOver) error = errorText(tr, e);
        noLocation = e.reason == RefusalReason.trackingRequired;
        if (e.reason == RefusalReason.notificationsRequired && mounted) {
          unawaited(Navigator.of(context).pushNamed<Object?>(onboardingRoute));
        }
      } on StateError {
        return; // the session ended
      }
    }
    if (!mounted) return;
    setState(() {
      _busy = false;
      _error = error;
      _noLocation = noLocation;
    });
    if (takeOver) await takeOverShift(context);
  }

  Future<void> _end(CourierStore store) async {
    if (_busy) return;
    final AppL10n tr = context.tr;
    final List<Delivery> inHand = store.signOutCheck.onTheWay;
    if (inHand.isNotEmpty) {
      return _blocked(<String>[for (final Delivery d in inHand) d.orderCode]);
    }
    if (_cashStops(store)) {
      // It may have been taken at the till a moment ago
      setState(() {
        _busy = true;
        _error = null;
      });
      await store.refresh();
      if (!mounted) return;
      setState(() => _busy = false);
      if (_cashStops(store)) return _cashStop(store.cash!.balance);
    }
    final bool sure = await askSure(
      context,
      title: tr.t('shift.end.ask'),
      text: <String>[
        ?_cashWarning(tr, store),
        tr.t('shift.end.text'),
      ].join('\n\n'),
      yes: tr.t('shift.end.yes'),
      yesKey: const Key('shift-end-sure'),
    );
    if (!sure || !mounted || _busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    String? error;
    List<String>? still;
    try {
      await store.endShift();
    } on CourierApiException catch (e) {
      switch (e.reason) {
        case RefusalReason.activeDeliveries:
          still = <String>[
            for (final DeliveryRef d in e.deliveries) d.orderCode,
          ];
        case RefusalReason.cashInHand when e.balance != null:
          error = tr.t('shift.cash.block', <String, Object?>{
            'sum': moneyText(tr, e.balance!),
          });
        default:
          error = errorText(tr, e);
      }
    } on StateError {
      return; // the session ended
    }
    if (!mounted) return;
    setState(() {
      _busy = false;
      _error = error;
    });
    if (still != null) await _blocked(still);
  }

  /// The money between the courier and the store (`me.cash`, K2), said in the question; `null`: there is none.
  String? _cashWarning(AppL10n tr, CourierStore store) {
    final int balance = tiyinOf(store.cash?.balance);
    if (balance == 0) return null;
    return tr.t(
      balance > 0 ? 'shift.cash.warn' : 'shift.cash.owed',
      <String, Object?>{'sum': moneyText(tr, amountOf(balance.abs()))},
    );
  }

  /// The store does not let a shift end with its money in the courier's hands.
  static bool _cashStops(CourierStore store) =>
      store.settings?.endShiftWithCash == EndShiftWithCash.block &&
      tiyinOf(store.cash?.balance) > 0;

  Future<void> _cashStop(String balance) async {
    final AppL10n tr = context.tr;
    final bool open =
        await showDialog<bool>(
          context: context,
          builder: (BuildContext context) => AlertDialog(
            scrollable: true,
            title: Text(tr.t('shift.cash.stop')),
            content: Text(
              tr.t('shift.cash.block', <String, Object?>{
                'sum': moneyText(tr, balance),
              }),
            ),
            actionsOverflowButtonSpacing: 8,
            actions: <Widget>[
              TextButton(
                key: const Key('shift-cash-close'),
                onPressed: () => Navigator.of(context).pop(false),
                style: TextButton.styleFrom(minimumSize: const Size(64, 52)),
                child: Text(tr.t('common.close')),
              ),
              FilledButton(
                key: const Key('shift-cash-open'),
                onPressed: () => Navigator.of(context).pop(true),
                style: FilledButton.styleFrom(minimumSize: const Size(96, 56)),
                child: Text(
                  tr.t('shift.cash.open'),
                  textAlign: TextAlign.center,
                ),
              ),
            ],
          ),
        ) ??
        false;
    if (open && mounted) openTab(context, cashRoute);
  }

  Future<void> _blocked(List<String> orders) async {
    final AppL10n tr = context.tr;
    await showDialog<void>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        scrollable: true,
        title: Text(tr.t('shift.blocked.title')),
        content: Text(
          tr.t('shift.blocked.text', <String, Object?>{
            'orders': orders.join(', '),
          }),
        ),
        actions: <Widget>[
          FilledButton(
            key: const Key('shift-blocked-ok'),
            onPressed: () => Navigator.of(context).pop(),
            style: FilledButton.styleFrom(minimumSize: const Size(96, 56)),
            child: Text(tr.t('shift.blocked.open')),
          ),
        ],
      ),
    );
    if (mounted) openTab(context, ordersRoute);
  }

  @override
  Widget build(BuildContext context) {
    final CourierServices services = CourierScope.of(context);
    return ListenableBuilder(
      listenable: services.session,
      builder: (BuildContext context, Widget? _) {
        final CourierStore? store = services.session.store;
        if (store == null) return const SizedBox.shrink();
        return _content(context, store);
      },
    );
  }

  Widget _content(BuildContext context, CourierStore store) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final bool on = store.onShift;
    final Shift? shift = store.shift;
    final OfferReadiness? ready = _readiness;
    final bool here = on && !store.shiftOnOtherDevice;
    final bool waits = here && (shift?.needsReassign ?? false);
    final bool refused =
        (!on || waits) &&
        ready != null &&
        _verdict(store, ready) == ShiftStartVerdict.refuse;
    final (Color back, Color front) = waits
        ? (c.warning, c.onWarning)
        : (on ? (c.success, c.onSuccess) : (c.surface, c.fg));
    final String? ended = on
        ? null
        : _endedText(tr, shift?.endReason, fleet: store.isFleet);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: <Widget>[
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: <Widget>[
                // Why nothing happens comes first: a small phone shows little more
                if (_error != null)
                  Notice(
                    key: const Key('shift-error'),
                    tone: NoticeTone.danger,
                    text: _error!,
                  ),
                // Not in the bar: on a small phone with large text the buttons need all of it
                if (refused)
                  Notice(
                    key: const Key('shift-refused'),
                    tone: NoticeTone.danger,
                    text: tr.t('shift.refused'),
                  ),
                DecoratedBox(
                  decoration: BoxDecoration(
                    color: back,
                    borderRadius: BorderRadius.circular(RzRadius.card),
                    border: on ? null : Border.all(color: c.line),
                  ),
                  child: Padding(
                    padding: const EdgeInsets.all(20),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: 6,
                      children: <Widget>[
                        Text(
                          tr.t(
                            waits
                                ? 'shift.waits'
                                : (on ? 'shift.on' : 'shift.off'),
                          ),
                          style: RzType.display.copyWith(color: front),
                        ),
                        Text(
                          on && shift?.startedAt != null
                              ? tr.t('shift.since', <String, Object?>{
                                  'time': formatTime(shift!.startedAt),
                                })
                              : tr.t(on ? 'shift.on.text' : 'shift.off.text'),
                          style: RzType.headline.copyWith(color: front),
                        ),
                      ],
                    ),
                  ),
                ),
                // The shift's own state: whether the store sees the courier
                LocationCard(refused: _noLocation),
                if (ended != null)
                  Notice(key: const Key('shift-ended'), text: ended),
                if (waits)
                  Notice(
                    key: const Key('shift-waits'),
                    tone: NoticeTone.warning,
                    text: tr.t('shift.waits.text'),
                  )
                else if (on && (shift?.needsReassign ?? false))
                  Notice(
                    tone: NoticeTone.warning,
                    text: tr.t('shift.needsReassign'),
                  ),
                if (ready != null && OfferSignalCard.needed(ready))
                  OfferSignalCard(
                    readiness: ready,
                    onFix: (OfferProblem p) =>
                        unawaited(_platform!.offers.openFix(p)),
                  ),
              ],
            ),
          ),
        ),
        // The shift on another phone is the shell's notice; there is nothing to end from here
        if (!on || waits)
          ActionBar(
            mainKey: Key(waits ? 'shift-continue' : 'shift-start'),
            label: tr.t(waits ? 'shift.continue' : 'shift.start'),
            icon: Icons.play_arrow_rounded,
            busy: _busy,
            onMain: refused ? null : () => unawaited(_start(store)),
            lessKey: const Key('shift-end'),
            lessLabel: waits ? tr.t('shift.end') : null,
            onLess: () => unawaited(_end(store)),
          )
        else if (here)
          Padding(
            padding: const EdgeInsets.all(16),
            child: OutlinedButton.icon(
              key: const Key('shift-end'),
              onPressed: _busy ? null : () => unawaited(_end(store)),
              style: OutlinedButton.styleFrom(
                minimumSize: const Size.fromHeight(60),
                textStyle: RzType.headline,
                foregroundColor: c.fg,
              ),
              icon: _busy
                  ? const SizedBox.square(
                      dimension: 22,
                      child: CircularProgressIndicator(strokeWidth: 3),
                    )
                  : const Icon(Icons.stop_circle_outlined),
              label: Text(tr.t('shift.end')),
            ),
          ),
      ],
    );
  }

  /// Why the shift is over, when it was not the courier who ended it.
  String? _endedText(
    AppL10n tr,
    ShiftEndReason? reason, {
    required bool fleet,
  }) => switch (reason) {
    null || ShiftEndReason.manual || ShiftEndReason.unknown => null,
    ShiftEndReason.forced => tr.t(
      fleet ? 'shift.ended.forced.fleet' : 'shift.ended.forced',
    ),
    ShiftEndReason.stale => tr.t('shift.ended.stale'),
    ShiftEndReason.max => tr.t('shift.ended.max'),
    ShiftEndReason.signedOut => tr.t('shift.ended.signedOut'),
  };
}
