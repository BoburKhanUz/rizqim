import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/material.dart';

import '../../l10n/l10n.dart';
import '../../platform/courier_platform.dart';
import '../../platform/device_settings.dart';
import '../../services.dart';
import '../../shell/session_controller.dart';
import '../order_detail/routes.dart';
import 'offer_panel.dart';
import 'offer_watch.dart';

/// The window of a new offer: the whole screen, and a ring that goes on until the courier touches it, the offer is
/// over, or the app leaves the screen (there the notification rings).
class OfferPage extends StatefulWidget {
  const OfferPage({super.key, required this.deliveryUuid});

  final String deliveryUuid;

  @override
  State<OfferPage> createState() => _OfferPageState();
}

class _OfferPageState extends State<OfferPage> {
  /// The window comes up by itself, maybe under a finger that was about to press something else.
  static const Duration _deaf = Duration(milliseconds: 600);

  late final AppLifecycleListener _lifecycle;
  late final Timer _tick;
  late final Timer _arm;
  SessionController? _session;
  late OfferRinger _ringer;
  Delivery? _offer;
  bool _armed = false;
  bool _noticed = false;
  bool _ringing = false;
  bool _left = false;

  @override
  void initState() {
    super.initState();
    _lifecycle = AppLifecycleListener(
      onStateChange: (AppLifecycleState _) => _sync(),
    );
    _tick = Timer.periodic(const Duration(seconds: 1), (Timer _) => _sync());
    _arm = Timer(_deaf, () => setState(() => _armed = true));
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_session != null) return;
    _ringer = PlatformScope.of(context).ringer;
    _session = CourierScope.of(context).session..addListener(_sync);
    _offer = _session!.store?.delivery(widget.deliveryUuid);
    _sync();
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    _tick.cancel();
    _arm.cancel();
    _session?.removeListener(_sync);
    if (_ringing) unawaited(_ringer.stop());
    super.dispose();
  }

  /// What is left of the offer; `null`: it cannot be accepted any more.
  Duration? _timeLeft(CourierStore store) {
    final Delivery? d = store.delivery(widget.deliveryUuid);
    if (d == null || d.state != DeliveryState.offered) return null;
    final DateTime? end = d.offerExpiresAt;
    if (end == null) return const Duration(seconds: 180);
    final Duration left = end.difference(store.now());
    return left > Duration.zero ? left : null;
  }

  void _sync() {
    final CourierStore? store = _session!.store;
    if (store == null || _left) return;
    final Delivery? now = store.delivery(widget.deliveryUuid);
    if (now != null && now.state != DeliveryState.offered) {
      // Accepted here, or a lost answer that the list has brought meanwhile
      _open();
      return;
    }
    final Duration? left = _timeLeft(store);
    final AppLifecycleState? app = WidgetsBinding.instance.lifecycleState;
    final bool front =
        app == null ||
        app == AppLifecycleState.resumed ||
        app == AppLifecycleState.inactive;
    _ring(front && !_noticed ? left : null);
    if (left == null && front && store.offers.any(SeenOffers.of(store).isNew)) {
      _close(); // the next offer waits behind an old one
    }
  }

  void _ring(Duration? left) {
    if (left != null && !_ringing) {
      _ringing = true;
      unawaited(_ringer.start(max: left));
    } else if (left == null && _ringing) {
      _ringing = false;
      unawaited(_ringer.stop());
    }
  }

  void _notice() {
    _noticed = true;
    _ring(null);
  }

  /// After the frame: the store may tell its news while the tree is being built.
  void _afterFrame(void Function(NavigatorState navigator) leave) {
    if (_left) return;
    _left = true;
    _ring(null);
    WidgetsBinding.instance
      ..addPostFrameCallback((Duration _) {
        if (!mounted) return;
        // A sheet above it goes first
        final ModalRoute<Object?>? own = ModalRoute.of(context);
        final NavigatorState navigator = Navigator.of(context);
        if (own == null || !own.isActive) return;
        navigator.popUntil((Route<Object?> r) => r == own);
        leave(navigator);
      })
      ..ensureVisualUpdate();
  }

  void _open() => _afterFrame(
    (NavigatorState n) => unawaited(
      n.pushReplacementNamed<Object?, Object?>(
        orderDetailRoute,
        arguments: OrderDetailArgs(deliveryUuid: widget.deliveryUuid),
      ),
    ),
  );

  void _close() => _afterFrame((NavigatorState n) => n.pop());

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final Delivery? offer = _offer;
    return Listener(
      onPointerDown: (PointerDownEvent _) => _notice(),
      child: Scaffold(
        appBar: AppBar(
          automaticallyImplyLeading: false,
          title: Text(tr.t('alerts.offer.title')),
          actions: <Widget>[
            IconButton(
              key: const Key('offer-close'),
              tooltip: tr.t('common.close'),
              icon: const Icon(Icons.close),
              onPressed: _close,
            ),
          ],
        ),
        body: AbsorbPointer(
          absorbing: !_armed,
          child: offer == null
              ? const SizedBox.shrink()
              : OfferPanel(offer: offer, onClose: _close, onAccepted: _open),
        ),
      ),
    );
  }
}
