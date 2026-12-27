import 'dart:async';

import 'package:flutter/foundation.dart';

import 'push.dart';

/// Where the push token goes: the server's record of this device.
abstract class PushTokenTarget {
  /// Somebody is signed in and the device has its id: an upload can be made.
  bool get ready;

  /// Tells the server this install's token. Throws when it could not.
  Future<void> upload(String token);
}

/// Keeps the server's copy of this install's push token true: without it the server sends to a token that no
/// longer exists and the offer is missed in silence.
///
/// * At every app start the token is uploaded, changed or not ([start]): the server may have lost it, or dropped
///   it after a failed send.
/// * When the app comes back to the screen it is read again and uploaded when it is not the one the server was
///   last given ([resumed]).
/// * Firebase's own event with the app open is uploaded at once.
/// * After a sign-in or a sign-out ([sessionChanged]) it is uploaded again: the device record may be a new one.
///
/// What this cannot do: a token that Firebase replaces while the app is closed stays unknown to the server until
/// the app is opened again, because no Dart code runs for a push (PLATFORM_NOTES.md, "Token").
class TokenSync extends ChangeNotifier {
  TokenSync({required this._push, required this._target});

  final PushService _push;
  final PushTokenTarget _target;
  StreamSubscription<String>? _changes;
  String? _uploaded;
  bool _started = false;
  bool _disposed = false;

  /// This install's push token; `null`: push is off or Firebase gave none.
  String? token;

  /// The server was given [token] (in this run of the app, for this sign-in).
  bool get sent => token != null && token == _uploaded;

  /// The app started. Safe to call again: only the first call uploads.
  Future<void> start() async {
    if (_started) return;
    _started = true;
    _changes = _push.tokenChanges.listen((String value) {
      token = value;
      _changed();
      unawaited(_upload());
    });
    token = await _push.token();
    _changed();
    // always: nothing was uploaded in this run of the app yet, so the start itself is the reason, not a change
    await _upload();
  }

  /// The app is on screen again.
  Future<void> resumed() async {
    if (!_started) return start();
    final String? now = await _push.token();
    if (now != token) {
      token = now;
      _changed();
    }
    await _upload();
  }

  /// Somebody signed in or out.
  Future<void> sessionChanged() async {
    _uploaded = null;
    _changed();
    if (!_started) return start();
    await _upload();
  }

  Future<void> _upload() async {
    final String? value = token;
    if (value == null || value == _uploaded) return;
    try {
      if (!_target.ready) return;
      await _target.upload(value);
      _uploaded = value;
    } on Object {
      // "not sent"; the next resume or start tries again
    }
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

/// [PushTokenTarget] for tests.
class FakeTokenTarget implements PushTokenTarget {
  @override
  bool ready = true;
  bool fail = false;
  final List<String> uploads = <String>[];

  @override
  Future<void> upload(String token) async {
    if (fail) throw StateError('upload');
    uploads.add(token);
  }
}
