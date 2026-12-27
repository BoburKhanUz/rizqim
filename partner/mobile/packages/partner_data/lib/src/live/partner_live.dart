import 'dart:async';

import 'package:rizqim_api/rizqim_api.dart'
    show
        LiveChannel,
        PusherClient,
        RealtimeConfig,
        RealtimeEvent,
        RizqimClient,
        ioRealtimeConnector;

import '../models/json.dart';

/// An event of the live channel.
class PartnerLiveEvent {
  const PartnerLiveEvent(this.name, this.data);
  final String name;
  final Json data;

  static const String alertOpened = 'alert.opened';
  static const String alertClosed = 'alert.closed';

  bool get isAlert => name == alertOpened || name == alertClosed;
}

/// The live channel of the store or the branch as `PartnerData` sees it. An event says "read"; what it carries is
/// never shown. A lost, repeated or late one costs at most one poll.
abstract interface class PartnerLive {
  Stream<PartnerLiveEvent> get events;
  Stream<PartnerLiveEvent> get heartbeats;

  /// Events can be trusted to arrive.
  bool get isLive;

  /// [isLive] or [intervals] may have changed.
  Stream<void> get changes;

  /// The channel is (again) subscribed: what came in between was lost.
  Stream<void> get resubscribed;

  /// The poll intervals the server named; `null`: not asked yet.
  ({Duration live, Duration poll})? get intervals;

  void open(String channel);
  Future<void> close();
}

/// `private-branch.{id}` for a person of one branch, `private-store.{id}` for the owner and a manager of all.
String partnerChannel({required int storeId, int? branchId}) =>
    branchId == null ? 'private-store.$storeId' : 'private-branch.$branchId';

/// No live channel: polling only.
class NoPartnerLive implements PartnerLive {
  const NoPartnerLive();

  @override
  Stream<PartnerLiveEvent> get events => const Stream<PartnerLiveEvent>.empty();
  @override
  Stream<PartnerLiveEvent> get heartbeats =>
      const Stream<PartnerLiveEvent>.empty();
  @override
  bool get isLive => false;
  @override
  Stream<void> get changes => const Stream<void>.empty();
  @override
  Stream<void> get resubscribed => const Stream<void>.empty();
  @override
  ({Duration live, Duration poll})? get intervals => null;
  @override
  void open(String channel) {}
  @override
  Future<void> close() async {}
}

/// The intervals of `GET /v1/realtime`. A wrong number on the server neither floods it nor leaves an alarm unread for
/// minutes.
({Duration live, Duration poll})? partnerIntervals(RealtimeConfig? config) {
  if (config == null) return null;
  Duration of(int seconds, int most) =>
      Duration(seconds: seconds.clamp(5, most));
  return (
    live: of(config.pollLiveSeconds, 120),
    poll: of(config.pollFallbackSeconds, 30),
  );
}

/// [PartnerLive] over the shared Reverb client. Nothing of the connection is compiled in: the key, the host and the
/// intervals come from `GET /v1/realtime`, so the server can move them without a new app.
class RizqimPartnerLive implements PartnerLive {
  RizqimPartnerLive(
    this.client, {
    LiveChannel Function(String channel)? channel,
  }) : _make = channel;

  final RizqimClient client;
  final LiveChannel Function(String channel)? _make;
  LiveChannel? _channel;
  final List<StreamSubscription<Object?>> _subs =
      <StreamSubscription<Object?>>[];
  final StreamController<PartnerLiveEvent> _events =
      StreamController<PartnerLiveEvent>.broadcast();
  final StreamController<PartnerLiveEvent> _heartbeats =
      StreamController<PartnerLiveEvent>.broadcast();
  final StreamController<void> _changes = StreamController<void>.broadcast();
  final StreamController<void> _resubscribed =
      StreamController<void>.broadcast();

  LiveChannel _default(String channel) {
    Uri? address(RealtimeConfig? config) => RealtimeConfig.socketUri(
      apiBaseUrl: client.dio.options.baseUrl,
      appKey: '',
      config: config,
      clientName: 'rizqim-partner',
    );
    return LiveChannel(
      client: PusherClient(
        uri: Uri(), // the server names it before the first connection
        connector: ioRealtimeConnector,
        authorize: client.channelAuth.current,
      ),
      channel: channel,
      loadConfig: () => RealtimeConfig.fetch(client.dio),
      uriFor: address,
      waitForConfig: true,
    );
  }

  @override
  Stream<PartnerLiveEvent> get events => _events.stream;
  @override
  Stream<PartnerLiveEvent> get heartbeats => _heartbeats.stream;
  @override
  Stream<void> get changes => _changes.stream;
  @override
  Stream<void> get resubscribed => _resubscribed.stream;
  @override
  bool get isLive => _channel?.isLive ?? false;

  @override
  ({Duration live, Duration poll})? get intervals =>
      partnerIntervals(_channel?.config);

  @override
  void open(String channel) {
    if (_channel?.channel == channel) return;
    unawaited(close());
    final LiveChannel c = _channel = (_make ?? _default)(channel);
    PartnerLiveEvent parse(RealtimeEvent e) =>
        PartnerLiveEvent(e.event, e.data);
    _subs
      ..add(c.events.listen((RealtimeEvent e) => _events.add(parse(e))))
      ..add(c.heartbeats.listen((RealtimeEvent e) => _heartbeats.add(parse(e))))
      ..add(c.changes.listen(_changes.add))
      ..add(c.resubscribed.listen(_resubscribed.add));
    c.start();
  }

  @override
  Future<void> close() async {
    final LiveChannel? old = _channel;
    if (old == null) return;
    _channel = null;
    for (final StreamSubscription<Object?> s in _subs) {
      unawaited(s.cancel());
    }
    _subs.clear();
    _changes.add(null);
    await old.dispose();
  }
}
