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
///
/// What this cannot do: a token that Firebase replaces while the app is closed stays unknown to the server until
/// the app is opened again, because no Dart code runs for a push (docs/PHASE8_PLAN.md 4.2). ALERT_NOTES.md says
/// how the server notices that case and what wave H1 does about it.
class TokenSync extends ChangeNotifier {
  TokenSync({required PartnerServer server, required PushService push})
    // ignore: prefer_initializing_formals, the fields stay private
    : _server = server,
      // ignore: prefer_initializing_formals, as above
      _push = push;

  final PartnerServer _server;
  final PushService _push;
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

  /// Somebody signed in; [sentToken] is the token the sign-in itself carried (`device.push_token`).
  Future<void> signedIn({required String? sentToken}) async {
    _uploaded = sentToken;
    _changed();
    await _upload();
  }

  void signedOut() {
    _uploaded = null;
    _changed();
  }

  Future<void> _upload() async {
    final String? value = token;
    if (value == null || value == _uploaded || _server.deviceUuid == null) {
      return;
    }
    try {
      await _server.registerPushToken(value);
      _uploaded = value;
    } on ApiException {
      // shown as "not sent"; the next resume or start tries again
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
