import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/widgets.dart';

import '../../platform/courier_platform.dart';
import '../../platform/push_center.dart';
import '../../platform/push_payload.dart';
import '../../services.dart';
import '../../shell/session_controller.dart';
import 'routes.dart';

/// Which offers the courier has had before their eyes: an offer opens by itself once.
class SeenOffers {
  SeenOffers._();

  static final Expando<SeenOffers> _all = Expando<SeenOffers>();

  static SeenOffers of(CourierStore store) => _all[store] ??= SeenOffers._();

  /// Deliveries that are open on a screen of their own right now (a tapped notification).
  final Set<String> open = <String>{};
  final Set<String> _seen = <String>{};

  /// The same order offered again later is another offer.
  static String _key(Delivery d) =>
      '${d.uuid} ${d.offerExpiresAt?.toUtc().toIso8601String()}';

  void saw(Delivery d) => _seen.add(_key(d));

  bool isNew(Delivery d) => !open.contains(d.uuid) && !_seen.contains(_key(d));
}

/// Opens the window of a new offer above whatever is on the screen, one at a time, while the app is in front and
/// the shift is on this phone. In the background the notification does it.
class OfferWatch extends StatefulWidget {
  const OfferWatch({super.key, required this.child});

  final Widget child;

  @override
  State<OfferWatch> createState() => _OfferWatchState();
}

class _OfferWatchState extends State<OfferWatch> {
  late final AppLifecycleListener _lifecycle = AppLifecycleListener(
    onStateChange: (AppLifecycleState _) => _look(),
  );
  SessionController? _session;
  late PushCenter _push;
  bool Function(TaskPush push)? _inApp;

  /// The offer whose window is open.
  String? _showing;
  bool _asked = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_session != null) return;
    _lifecycle;
    _push = PlatformScope.of(context).push;
    // Only for the offer that is on the screen: until the list is read (and when it cannot be) the notification rings
    _push.inApp = _inApp = (TaskPush push) =>
        push.kind == TaskPushKind.offer &&
        push.deliveryUuid != null &&
        push.deliveryUuid == _showing;
    _session = CourierScope.of(context).session..addListener(_look);
    _look();
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    _session?.removeListener(_look);
    if (identical(_push.inApp, _inApp)) _push.inApp = null;
    super.dispose();
  }

  static bool get _inFront {
    final AppLifecycleState? s = WidgetsBinding.instance.lifecycleState;
    return s == null ||
        s == AppLifecycleState.resumed ||
        s == AppLifecycleState.inactive;
  }

  /// The next offer nobody has seen, when one may be shown.
  Delivery? _next() {
    final SessionController session = _session!;
    final CourierStore? store = session.store;
    if (store == null ||
        session.phase != SessionPhase.active ||
        session.updateBlocks ||
        store.shiftOnOtherDevice ||
        !_inFront) {
      return null;
    }
    final SeenOffers seen = SeenOffers.of(store);
    return store.offers.where(seen.isNew).firstOrNull;
  }

  void _look() {
    if (_asked || _showing != null || _next() == null) return;
    // After the frame: a change may arrive while the tree is being built. And one more: a tapped notification opens the
    // order's own screen in the same moment, which then says so ([SeenOffers.open])
    _asked = true;
    _afterFrame(
      () => _afterFrame(() {
        _asked = false;
        unawaited(_show());
      }),
    );
  }

  void _afterFrame(VoidCallback then) => WidgetsBinding.instance
    ..addPostFrameCallback((Duration _) {
      if (mounted) then();
    })
    ..ensureVisualUpdate();

  Future<void> _show() async {
    final Delivery? offer = _showing == null ? _next() : null;
    if (offer == null) return;
    SeenOffers.of(_session!.store!).saw(offer);
    _showing = offer.uuid;
    // The window rings from here on
    unawaited(_push.clearDelivery(offer.uuid));
    await Navigator.of(context)
        .pushNamed<Object?>(offerRoute, arguments: offer.uuid);
    if (!mounted) return;
    _showing = null;
    _look();
  }

  @override
  Widget build(BuildContext context) => widget.child;
}
