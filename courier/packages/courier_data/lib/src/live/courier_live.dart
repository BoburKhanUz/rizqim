import 'dart:async';

import 'package:rizqim_api/rizqim_api.dart'
    show
        PusherClient,
        RealtimeChannelState,
        RealtimeEvent,
        RealtimeStatus,
        RealtimeSubscriptionState;

import '../models/events.dart';

/// The courier's live channel (`private-courier.{userId}`, docs/PHASE7_PLAN.md 7.4) as the store sees it.
///
/// The channel has no heartbeat: silence is not an error. While [isLive] the store polls every 60 s, otherwise every
/// 15 s, and it reads the list again on every event, so a lost, repeated or late event costs at most one poll.
abstract interface class CourierLiveChannel {
  Stream<CourierLiveEvent> get events;

  /// Connected and subscribed.
  bool get isLive;

  /// Fires when [isLive] changes.
  Stream<bool> get liveChanges;

  void open(int courierId);

  Future<void> close();
}

/// No live channel at all (a build without a Reverb key): polling only.
class NoCourierLive implements CourierLiveChannel {
  const NoCourierLive();

  @override
  Stream<CourierLiveEvent> get events => const Stream<CourierLiveEvent>.empty();

  @override
  bool get isLive => false;

  @override
  Stream<bool> get liveChanges => const Stream<bool>.empty();

  @override
  void open(int courierId) {}

  @override
  Future<void> close() async {}
}

/// [CourierLiveChannel] over the shared Reverb/Pusher client.
class PusherCourierLive implements CourierLiveChannel {
  PusherCourierLive(this.client) {
    _subs
      ..add(
        client.events.listen((RealtimeEvent e) {
          if (e.channel != _channel || _events.isClosed) return;
          _events.add(CourierLiveEvent.parse(e.event, e.data));
        }),
      )
      ..add(client.statuses.listen((RealtimeStatus _) => _check()))
      ..add(client.channelStates.listen((RealtimeChannelState _) => _check()));
  }

  final PusherClient client;
  final List<StreamSubscription<Object?>> _subs =
      <StreamSubscription<Object?>>[];
  final StreamController<CourierLiveEvent> _events =
      StreamController<CourierLiveEvent>.broadcast();
  final StreamController<bool> _live = StreamController<bool>.broadcast();
  String? _channel;
  bool _wasLive = false;

  static String channelOf(int courierId) => 'private-courier.$courierId';

  @override
  Stream<CourierLiveEvent> get events => _events.stream;

  @override
  Stream<bool> get liveChanges => _live.stream;

  @override
  bool get isLive {
    final String? c = _channel;
    return c != null &&
        client.status == RealtimeStatus.connected &&
        client.channelState(c) == RealtimeSubscriptionState.subscribed;
  }

  void _check() {
    final bool now = isLive;
    if (now == _wasLive) return;
    _wasLive = now;
    if (!_live.isClosed) _live.add(now);
  }

  @override
  void open(int courierId) {
    final String next = channelOf(courierId);
    if (_channel == next) return;
    final String? old = _channel;
    if (old != null) client.unsubscribe(old);
    _channel = next;
    client
      ..subscribe(next)
      ..connect();
  }

  @override
  Future<void> close() async {
    final String? old = _channel;
    _channel = null;
    if (old != null) client.unsubscribe(old);
    await client.disconnect();
    _check();
  }

  Future<void> dispose() async {
    for (final StreamSubscription<Object?> s in _subs) {
      await s.cancel();
    }
    await _events.close();
    await _live.close();
  }
}
