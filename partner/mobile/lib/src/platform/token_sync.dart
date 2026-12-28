import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_api/rizqim_api.dart';

import 'push.dart';

/// Keeps the server's copy of this install's push token true (`PUT /devices/{uuid}/push-token`): without it the
/// server rings a token that no longer exists and the order is missed in silence.
///
/// * At every app start the token is uploaded, changed or not ([start]): the server may have lost it, or dropped
///   it after a failed send.
/// * When the app comes back to the screen it is read again and uploaded when it is not the one the server was
///   last given ([resumed]).
/// * Firebase's own event with the app open is uploaded at once.
/// * An upload that failed, or a token Firebase did not give, is tried again after the server answered something else
///   ([answered]), with growing pauses, until the server has it. Meanwhile [missing] is on the screen: this phone does
///   not ring while the app is closed.
///
/// What this cannot do: a token that Firebase replaces while the app is closed stays unknown to the server until
/// the app is opened again, because no Dart code runs for a push (docs/PHASE8_PLAN.md 4.2). ALERT_NOTES.md says
/// how the server notices that case and what wave H1 does about it.
class TokenSync extends ChangeNotifier {
  TokenSync({
    required PartnerServer server,
    required PushService push,
    this.pauses = const Backoff(
      initial: Duration(seconds: 15),
      maxDelay: Duration(minutes: 5),
    ),
  })
    // ignore: prefer_initializing_formals, the fields stay private
    : _server = server,
       // ignore: prefer_initializing_formals, as above
       _push = push;

  final PartnerServer _server;
  final PushService _push;

  /// Between two attempts of [answered].
  final Backoff pauses;
  StreamSubscription<String>? _changes;
  String? _uploaded;
  bool _started = false;
  bool _disposed = false;

  /// Counts the sign-ins and sign-outs: an answer that belongs to the one before says nothing of this one.
  int _session = 0;
  Future<void>? _running;
  int _attempts = 0;

  /// By the counter of [answered]; `null`: at once.
  Duration? _nextAt;

  /// The server's own wait (429).
  Duration? _asked;
  bool _missing = false;

  /// This install's push token; `null`: push is off or Firebase gave none.
  String? token;

  /// The server was given [token] (in this run of the app, for this sign-in).
  bool get sent => token != null && token == _uploaded;

  /// It was tried and the server does not have it: no push can ring this phone.
  bool get missing => _missing && !sent;

  /// The app started. Safe to call again: only the first call uploads.
  Future<void> start() async {
    if (_started) return;
    _started = true;
    _changes = _push.tokenChanges.listen((String value) {
      _afresh();
      token = value;
      _changed();
      unawaited(_upload());
    });
    await _ask();
    // always: nothing was uploaded in this run of the app yet, so the start itself is the reason, not a change
    await _upload();
  }

  Future<void> _ask() async {
    final String? now = await _push.token();
    if (now != null) {
      token = now;
    } else if (token == null) {
      // Firebase that is slow to answer took no token back, but it never gave one
      _missing = true;
    }
    _changed();
  }

  void _afresh() {
    _attempts = 0;
    _nextAt = null;
    _asked = null;
  }

  /// The server has just answered another request; [elapsed] is a counter no change of the phone's clock moves.
  Future<void> answered(Duration elapsed) async {
    if (!_started || sent || _running != null) return;
    if (_asked case final Duration wait) {
      _asked = null;
      _nextAt = elapsed + wait;
    }
    final Duration? next = _nextAt;
    if (next != null && elapsed < next) return;
    _nextAt = elapsed + pauses.delay(_attempts++);
    if (token == null) await _ask();
    await _upload();
  }

  /// The app is on screen again.
  Future<void> resumed() async {
    if (!_started) return start();
    _afresh();
    await _ask();
    await _upload();
  }

  /// Somebody signed in; [sentToken] is the token the sign-in itself carried (`device.push_token`).
  Future<void> signedIn({required String? sentToken}) async {
    _another(sentToken);
    // Firebase gave none so far: said at once, asked again by [answered]
    if (_started && token == null) _missing = true;
    _changed();
    await _upload();
  }

  void signedOut() {
    _another(null);
    _changed();
  }

  void _another(String? uploaded) {
    _session++;
    _running = null;
    _uploaded = uploaded;
    _missing = false;
    _afresh();
  }

  bool get _due =>
      token != null && token != _uploaded && _server.deviceUuid != null;

  /// One at a time: of two tokens under way the older one could reach the server last.
  Future<void> _upload() {
    if (_running case final Future<void> running) return running;
    if (!_due) return Future<void>.value();
    return _running = _send(_session);
  }

  Future<void> _send(int session) async {
    while (_due) {
      final String value = token!;
      bool failed = false;
      Duration? wait;
      try {
        await _server.registerPushToken(value);
      } on Object catch (e) {
        failed = true;
        if (e is ApiException) wait = e.retryAfter;
      }
      if (session != _session) return;
      if (!failed) {
        _uploaded = value;
        _missing = false;
      } else if (value == token) {
        // Said on the screen; [answered] tries again
        _missing = true;
        _asked = wait;
        break;
      }
    }
    _running = null;
    _changed();
  }

  void _changed() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    unawaited(_changes?.cancel());
    super.dispose();
  }
}
