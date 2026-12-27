import 'dart:async';

import '../live/courier_live.dart';
import '../models/events.dart';

/// How the fake channel treats the events the fake server emits.
enum FakeLiveMode {
  /// Delivered once, in order.
  normal,

  /// Every event twice.
  duplicate,

  /// Kept back until [FakeCourierLive.releaseHeld] (in order or reversed: late and out-of-order events).
  hold,

  /// Lost.
  drop,
}

/// A [CourierLiveChannel] fed by `FakeCourierServer`.
class FakeCourierLive implements CourierLiveChannel {
  final StreamController<CourierLiveEvent> _events =
      StreamController<CourierLiveEvent>.broadcast(sync: true);
  final StreamController<bool> _live = StreamController<bool>.broadcast(
    sync: true,
  );
  final List<CourierLiveEvent> _held = <CourierLiveEvent>[];

  /// The courier whose channel is open (`null`: closed).
  int? courierId;
  bool _connected = true;
  FakeLiveMode mode = FakeLiveMode.normal;

  /// Every event that reached the listeners.
  final List<CourierLiveEvent> delivered = <CourierLiveEvent>[];

  @override
  Stream<CourierLiveEvent> get events => _events.stream;

  @override
  Stream<bool> get liveChanges => _live.stream;

  @override
  bool get isLive => _connected && courierId != null;

  /// The socket is up or down.
  bool get connected => _connected;
  set connected(bool value) {
    if (_connected == value) return;
    _connected = value;
    _live.add(isLive);
  }

  @override
  void open(int courierId) {
    this.courierId = courierId;
    _live.add(isLive);
  }

  @override
  Future<void> close() async {
    courierId = null;
    _live.add(false);
  }

  /// An event from the server (lost while the socket is down).
  void push(CourierLiveEvent event) {
    if (!isLive) return;
    switch (mode) {
      case FakeLiveMode.normal:
        _deliver(event);
      case FakeLiveMode.duplicate:
        _deliver(event);
        _deliver(event);
      case FakeLiveMode.hold:
        _held.add(event);
      case FakeLiveMode.drop:
        break;
    }
  }

  /// Delivers what [FakeLiveMode.hold] kept back.
  void releaseHeld({bool reversed = false}) {
    final List<CourierLiveEvent> events = reversed
        ? _held.reversed.toList()
        : _held.toList();
    _held.clear();
    events.forEach(_deliver);
  }

  void _deliver(CourierLiveEvent event) {
    delivered.add(event);
    _events.add(event);
  }
}
