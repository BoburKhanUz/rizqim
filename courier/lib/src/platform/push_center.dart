import 'dart:async';

import 'notifications.dart';
import 'push.dart';
import 'push_payload.dart';

/// What is the app's own about its task pushes: all of it comes in from outside, nothing is fixed here.
class PushSetup {
  const PushSetup({
    required this.type,
    required this.channels,
    required this.ringingChannelId,
    required this.plainChannelId,
    required this.textPrefix,
  });

  /// `data.type` of the pushes this app handles; any other push is left alone.
  final String type;

  /// Every channel the app creates.
  final List<ChannelSpec> channels;

  /// The channel of offers and assignments (rings), and the channel of everything else.
  final String ringingChannelId;
  final String plainChannelId;

  /// Text keys of the app's own words for a push that came without any: `<prefix>.<event>.title|body`, and
  /// `<prefix>.other.title|body` for an event without its own.
  final String textPrefix;
}

/// The app's side of task pushes while it runs.
///
/// * In front: the push library shows nothing, so the push is shown here, on the channel the server named, under
///   the delivery's tag: a repeat of the same offer replaces the one notification, an offer shown here is removed
///   by the system when it ends, and a `released`, `canceled` or `reassigned` push takes the ringing notification
///   away and leaves a quiet one. A screen that shows offers itself says so with [inApp].
/// * Taps, on what the push library showed and on what was shown here, also the tap that started the app: one
///   stream, and the last tap is kept until a screen takes it ([takePendingTap]).
/// * A delivery that ended is cleared from the notification shade with [clearDelivery].
///
/// Only a push's own words and ids ever reach a notification: this class never sees a delivery, so no name, phone
/// or address can get to the lock screen through it.
class PushCenter {
  PushCenter({
    required this._push,
    required this._notifications,
    required this.setup,
    required this._text,
    this._clock = DateTime.now,
  });

  final PushService _push;
  final AppNotifications _notifications;
  final String Function(String key) _text;
  final DateTime Function() _clock;
  final PushSetup setup;

  final StreamController<TaskPush> _events =
      StreamController<TaskPush>.broadcast();
  final StreamController<TaskPush> _taps =
      StreamController<TaskPush>.broadcast();
  final List<StreamSubscription<Object?>> _subscriptions =
      <StreamSubscription<Object?>>[];
  TaskPush? _pendingTap;
  bool _started = false;

  /// Asked for every push that arrives with the app in front. `true`: a screen shows it itself (and rings), so no
  /// notification is posted.
  bool Function(TaskPush push)? inApp;

  /// Every task push that arrives while the app is in front: a reason to read the lists again.
  Stream<TaskPush> get events => _events.stream;

  /// Taps on task notifications while somebody listens. Without a listener the tap waits in [takePendingTap].
  Stream<TaskPush> get taps => _taps.stream;

  /// The last tap nobody handled yet (the one that started the app, or one that came before a screen listened).
  /// Answers once.
  TaskPush? takePendingTap() {
    final TaskPush? tap = _pendingTap;
    _pendingTap = null;
    return tap;
  }

  /// Creates the channels and starts listening. Safe to call again; never throws. Works with push off too: the
  /// channels are still needed (the app's own notifications use them).
  Future<void> start() async {
    if (_started) return;
    _started = true;
    try {
      await _notifications.start();
      await renameChannels();
    } on Object {
      // the next start tries again; an offer is still shown on screen
    }
    _subscriptions
      ..add(_push.foreground.listen(_received, onError: (Object _) {}))
      ..add(
        _push.opened.listen(
          (IncomingPush push) => _tapped(push.data),
          onError: (Object _) {},
        ),
      )
      ..add(_notifications.taps.listen(_tapped, onError: (Object _) {}));
    try {
      final Map<String, String>? own = await _notifications.launchTap();
      final IncomingPush? library = await _push.initial();
      final Map<String, String>? data = library?.data ?? own;
      if (data != null) _tapped(data);
    } on Object {
      // no tap to open
    }
  }

  /// Creates the channels, or gives them their names in the language chosen now.
  Future<void> renameChannels() =>
      _notifications.ensureChannels(setup.channels, _text);

  Future<void> _received(IncomingPush incoming) async {
    try {
      final TaskPush? push = TaskPush.parse(incoming.data, type: setup.type);
      if (push == null) return;
      _events.add(push);
      final String? delivery = push.deliveryUuid;
      final DateTime? end = push.kind == TaskPushKind.offer
          ? push.expiresAt
          : null;
      final Duration? left = end?.difference(_clock().toUtc());
      final bool over = left != null && left <= Duration.zero;
      if (delivery != null && (push.endsDelivery || over)) {
        await clearDelivery(delivery);
      }
      if (over) return;
      if (inApp?.call(push) ?? false) return;
      await _notifications.show(
        Notice(
          tag: push.tag,
          channelId: _channelOf(push, incoming.channelId),
          title: _words(incoming.title, push, 'title'),
          body: _words(incoming.body, push, 'body'),
          payload: TaskPush.payloadOf(incoming.data),
          timeout: left,
        ),
      );
    } on Object {
      // one bad push must not end the stream
    }
  }

  String _channelOf(TaskPush push, String? named) {
    if (named != null && setup.channels.any((ChannelSpec c) => c.id == named)) {
      return named;
    }
    return push.kind == TaskPushKind.offer || push.kind == TaskPushKind.assigned
        ? setup.ringingChannelId
        : setup.plainChannelId;
  }

  String _words(String? fromServer, TaskPush push, String part) {
    if (fromServer != null && fromServer.trim().isNotEmpty) return fromServer;
    final String event = push.kind == TaskPushKind.unknown
        ? 'other'
        : push.event;
    return _text('${setup.textPrefix}.$event.$part');
  }

  void _tapped(Map<String, String> data) {
    final TaskPush? push = TaskPush.parse(data, type: setup.type);
    if (push == null) return;
    if (_taps.hasListener) {
      _taps.add(push);
    } else {
      _pendingTap = push;
    }
    final String? delivery = push.deliveryUuid;
    if (delivery != null) unawaited(clearDelivery(delivery));
  }

  /// Removes every notification about the delivery [uuid]: the ones shown here and the ones the push library
  /// showed while the app was closed (whatever tag the server gave them, as long as it contains the id).
  Future<void> clearDelivery(String uuid) async {
    final String id = uuid.toLowerCase();
    if (id.isEmpty) return;
    try {
      for (final ActiveNotice notice in await _notifications.listActive()) {
        if (notice.tag != null && notice.tag!.toLowerCase().contains(id)) {
          await _notifications.cancel(notice);
        }
      }
    } on Object {
      // stays until the person swipes it
    }
  }

  /// Removes the ringing notifications of deliveries the server no longer lists: an offer that ended while the app
  /// was closed has a notification the push library posted, without a time limit. [readLive] reads the list and
  /// answers the uuids that are still offered to or carried by the courier, or `null` when it could not be read
  /// (nothing is removed then). What arrived while the list was being read is left alone.
  Future<void> clearEnded(Future<Set<String>?> Function() readLive) async {
    try {
      final List<ActiveNotice> before = <ActiveNotice>[
        for (final ActiveNotice notice in await _notifications.listActive())
          if (notice.channelId == setup.ringingChannelId) notice,
      ];
      if (before.isEmpty) return;
      final Set<String>? live = await readLive();
      if (live == null) return;
      final Set<String> ids = <String>{
        for (final String uuid in live) uuid.toLowerCase(),
      };
      for (final ActiveNotice notice in before) {
        final String? id = _uuid.stringMatch(notice.tag?.toLowerCase() ?? '');
        if (id != null && !ids.contains(id)) {
          await _notifications.cancel(notice);
        }
      }
    } on Object {
      // stays until the person swipes it
    }
  }

  static final RegExp _uuid = RegExp(
    '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
  );

  /// Removes every notification on the app's channels (sign-out: nothing of the last courier stays on screen).
  Future<void> clearAll() async {
    try {
      for (final ActiveNotice notice in await _notifications.listActive()) {
        if (setup.channels.any((ChannelSpec c) => c.id == notice.channelId)) {
          await _notifications.cancel(notice);
        }
      }
    } on Object {
      // as above
    }
  }

  Future<void> dispose() async {
    for (final StreamSubscription<Object?> subscription in _subscriptions) {
      await subscription.cancel();
    }
    await _events.close();
    await _taps.close();
  }
}
