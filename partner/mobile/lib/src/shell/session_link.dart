import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:partner_data/partner_data.dart';

import '../services.dart';

/// Ties the phone to the session, without a screen:
///
/// * the push token reaches the server only for an account the server let in. A cashier's phone has none there, and one
///   that had it loses it, so no push can ring it, not even in the second before the refusal is on the screen. A store
///   whose app is switched off keeps it: the server opens no alarm for such a store, and the phone rings again as soon
///   as the app is back;
/// * an upload that failed is tried again after the server answered a read ([TokenSync.answered]);
/// * what the phone remembers of alerts is forgotten at every sign-in and every sign-out;
/// * the phone knows whether anybody is signed in: after a sign-out no push rings on it, also when the server could not
///   be told (`signOutHere` says it before the request);
/// * [ended] tells the shell that somebody left: whatever is open shows their store.
class SessionLink {
  SessionLink(this._services, {required this.ended});

  final PartnerServices _services;

  /// Signed out, or refused: the screens of the store close.
  final VoidCallback ended;

  /// `false`: the kept session is still being read from the disk; nothing is known.
  final ValueNotifier<bool> started = ValueNotifier<bool>(false);

  StreamSubscription<void>? _changes;
  StreamSubscription<void>? _answers;
  SessionStage _stage = SessionStage.signedOut;

  /// Which sign-in [_stage] is of: the field test may sign in over a live session.
  int _sessionId = 0;

  /// The token was given for this session.
  bool _given = false;

  /// ... and taken back from a refused one.
  bool _taken = false;

  /// The store does not have them, or the person may not: nothing of them is on the phone.
  bool _noPhotos = false;
  bool _signedInHere = false;
  bool _tokensStarted = false;
  bool _disposed = false;

  PartnerData get _data => _services.data;
  SessionRepository get _session => _data.session;

  Future<void> start() async {
    await _data.start();
    if (_disposed) return;
    _stage = _session.stage;
    _sessionId = _data.client.auth.userSessionId;
    _changes = _session.changes.listen((void _) => _look());
    _answers = _session.answered.listen((void _) => unawaited(_answered()));
    // A kept session: also when the app was closed in the middle of a sign-out that never began
    _stage == SessionStage.signedOut
        ? unawaited(_services.photos.forget())
        : _ring(true);
    started.value = true;
    // This phone knows the account: a bootstrap that fails must not keep the new token from the server
    if (_stage == SessionStage.starting && await _session.wasAdmitted) {
      if (!_disposed && _session.stage != SessionStage.signedOut) _give();
    }
    _look();
  }

  /// Back on the screen: a token that Firebase replaced in the meantime is uploaded.
  void resumed() {
    if (_given) unawaited(_services.tokens.resumed());
  }

  /// The server answers: does it still not have the token?
  Future<void> _answered() async {
    if (_disposed || !_given || _services.tokens.sent) return;
    await _services.tokens.answered(_data.clock.elapsed);
    // Which branches and stores ring here is another answer now
    if (_services.tokens.sent && !_disposed) {
      _signedInHere = false;
      await _data.refresh();
    }
  }

  void _look() {
    if (_disposed) return;
    SessionStage before = _stage;
    final SessionStage now = _session.stage;
    final int id = _data.client.auth.userSessionId;
    if (id != _sessionId) {
      _sessionId = id;
      if (before != SessionStage.signedOut && now != SessionStage.signedOut) {
        // Somebody signed in without a sign-out in between: whoever was here before is gone all the same
        _services.tokens.signedOut();
        ended();
        before = SessionStage.signedOut;
      }
    }
    _stage = now;
    if (before != now) {
      if (now == SessionStage.signedOut) {
        _given = false;
        _services.tokens.signedOut();
        _ring(false);
        unawaited(_services.alerts.forget());
        unawaited(_services.photos.forget());
        ended();
      } else if (before == SessionStage.signedOut) {
        _given = false;
        _taken = false;
        _signedInHere = true;
        _services.checksDue = true;
        unawaited(_services.alerts.forget());
        // Also somebody's who never signed out
        unawaited(_services.photos.forget());
        _ring(true);
      }
      if (now == SessionStage.refused) {
        unawaited(_services.alerts.forget());
        unawaited(_services.photos.forget());
        ended();
      }
      // Let in after a refusal
      if (before == SessionStage.refused && now == SessionStage.ready) {
        _ring(true);
      }
    }
    if (now == SessionStage.ready) {
      final bool off = _data.stockPhotos.isOff;
      if (!off) {
        unawaited(_services.photos.recover());
      } else if (!_noPhotos) {
        unawaited(_services.photos.forget());
      }
      _noPhotos = off;
      _taken = false;
      if (!_given) _give();
    }
    if (now == SessionStage.refused && _mayNotHear && !_taken) {
      _given = false;
      _services.tokens.signedOut();
      _ring(false);
      unawaited(_take());
    }
  }

  /// The refusal is about the person: a cashier's phone must not ring. Any other (`partner_app_off`) is about the store
  /// and may be over tomorrow, with nobody opening the app.
  bool get _mayNotHear =>
      _session.refusal?.reason == PartnerRefusal.roleNotSupported;

  void _ring(bool signedIn) => unawaited(_services.alerts.signedIn(signedIn));

  void _give() {
    _given = true;
    unawaited(_upload());
  }

  Future<void> _upload() async {
    if (_tokensStarted) {
      await _services.tokens.signedIn(sentToken: null);
    } else {
      _tokensStarted = true;
      await _services.tokens.start();
    }
    // Which stores ring on this phone is known only now that the server has its token
    if (_signedInHere && _services.tokens.sent && !_disposed) {
      _signedInHere = false;
      await _data.refresh();
    }
  }

  /// The server sends no push to this phone any more. Tried again with the next answer about the refusal.
  Future<void> _take() async {
    _taken = true;
    try {
      await _data.devices.registerPushToken(null);
    } on PartnerException {
      _taken = false;
    }
  }

  void dispose() {
    _disposed = true;
    unawaited(_changes?.cancel());
    unawaited(_answers?.cancel());
    started.dispose();
  }
}
