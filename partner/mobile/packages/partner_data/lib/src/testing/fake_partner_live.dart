import 'dart:async';

import '../live/partner_live.dart';

/// How the fake channel treats the events the fake server emits.
enum FakeLiveMode {
  /// Delivered once, in order.
  normal,

  /// Every event twice.
  duplicate,

  /// Kept back until [FakePartnerLive.releaseHeld] (late and out-of-order events).
  hold,

  /// Lost.
  drop,
}

/// A [PartnerLive] fed by `FakePartnerServer`.
class FakePartnerLive implements PartnerLive {
  final StreamController<PartnerLiveEvent> _events =
      StreamController<PartnerLiveEvent>.broadcast(sync: true);
  final StreamController<PartnerLiveEvent> _heartbeats =
      StreamController<PartnerLiveEvent>.broadcast(sync: true);
  final StreamController<void> _changes = StreamController<void>.broadcast(
    sync: true,
  );
  final StreamController<void> _resubscribed = StreamController<void>.broadcast(
    sync: true,
  );
  final List<PartnerLiveEvent> _held = <PartnerLiveEvent>[];

  /// The open channel (`private-branch.12`); `null`: closed.
  String? channel;

  /// Every channel that was opened.
  final List<String> opened = <String>[];
  bool _connected = true;
  FakeLiveMode mode = FakeLiveMode.normal;

  @override
  ({Duration live, Duration poll})? intervals;

  @override
  Stream<PartnerLiveEvent> get events => _events.stream;
  @override
  Stream<PartnerLiveEvent> get heartbeats => _heartbeats.stream;
  @override
  Stream<void> get changes => _changes.stream;
  @override
  Stream<void> get resubscribed => _resubscribed.stream;
  @override
  bool get isLive => _connected && channel != null;

  /// The socket is up or down; up again is a new subscription.
  bool get connected => _connected;
  set connected(bool value) {
    if (_connected == value) return;
    _connected = value;
    _changes.add(null);
    if (isLive) _resubscribed.add(null);
  }

  @override
  void open(String channel) {
    if (this.channel == channel) return;
    this.channel = channel;
    opened.add(channel);
    _changes.add(null);
    if (isLive) _resubscribed.add(null);
  }

  @override
  Future<void> close() async {
    if (channel == null) return;
    channel = null;
    _held.clear();
    _changes.add(null);
  }

  /// An event from the server (lost while the socket is down).
  void push(PartnerLiveEvent event) {
    if (!isLive) return;
    switch (mode) {
      case FakeLiveMode.normal:
        _events.add(event);
      case FakeLiveMode.duplicate:
        _events
          ..add(event)
          ..add(event);
      case FakeLiveMode.hold:
        _held.add(event);
      case FakeLiveMode.drop:
        break;
    }
  }

  void heartbeat(PartnerLiveEvent event) {
    if (isLive) _heartbeats.add(event);
  }

  /// Delivers what [FakeLiveMode.hold] kept back.
  void releaseHeld({bool reversed = false}) {
    final List<PartnerLiveEvent> events = reversed
        ? _held.reversed.toList()
        : _held.toList();
    _held.clear();
    events.forEach(_events.add);
  }
}
