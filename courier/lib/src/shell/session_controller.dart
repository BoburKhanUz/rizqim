import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:flutter/foundation.dart';
import 'package:rizqim_api/rizqim_api.dart' hide NamedRef;

import 'device_identity.dart';

/// What the app shows as a whole.
enum SessionPhase {
  /// The phone's own storage is being read.
  starting,

  /// The journal could not be opened, or the secure storage could not be read ([SessionController.canSignInAnew]).
  storageFailed,

  /// The sign-in screen.
  signedOut,

  /// Signed in; the server is asked who this is.
  checking,

  /// Signed in, but the first answer is missing or a refusal ([SessionController.problem]).
  blocked,

  /// At work.
  active,

  /// Signing out.
  leaving,
}

/// How [SessionController.signOut] ended.
enum SignOutAnswer {
  done,

  /// Food is in the courier's hands ([CourierStore.signOutCheck]).
  refused,

  /// Actions wait for a connection: ask, then call again with `confirmed: true`.
  needsConfirmation,
}

/// Where the newer version is, when the server asks for one.
@immutable
class UpdateInfo {
  const UpdateInfo({this.url, this.version});

  final String? url;

  /// The lowest version the server accepts, or the latest one.
  final String? version;
}

/// Who is at work on this phone, and the rules of coming and going (docs/PHASE7_PLAN.md 4, "Chiqish").
///
/// Two things make a session: the token ([AuthSession]) and the courier's data ([CourierStore]). They begin and end
/// here together: whichever of them hears first that the session is over, the customers leave the phone, the token
/// is dropped and the sign-in screen is shown. The journal of actions is never touched by any of it: it belongs to
/// the courier, not to the session, and goes out when that courier signs in again.
class SessionController extends ChangeNotifier {
  SessionController({
    required this._auth,
    required this._openStore,
    required this._memory,
    required this.device,
    this._clock = DateTime.now,
    this._onError,
  }) {
    _authEvents = _auth.events.listen(_onAuth);
  }

  final AuthSession _auth;

  /// Opens the journal and the store on top of it; called again after a failure.
  final Future<CourierStore> Function() _openStore;
  final SecureKeyValueStore _memory;
  final DeviceIdentity device;
  final DateTime Function() _clock;
  final void Function(Object error, StackTrace? stack)? _onError;

  /// Set from the start of a sign-out to its end: a process killed in between finishes it at the next start.
  static const String leavingKey = 'rizqim.session.leaving.v1';

  late final StreamSubscription<AuthEvent> _authEvents;
  CourierStore? _store;
  SessionPhase _phase = SessionPhase.starting;
  CourierApiException? _problem;
  DateTime? _retryAt;
  String? _endReason;

  /// RIZQIM had blocked the courier when the server last said who they are.
  bool _wasBlocked = false;

  /// What the server refused of the present session's work, and of the one that has just ended.
  List<QueuedAction> _refusals = const <QueuedAction>[];

  /// The 426 the store still holds after a sign-in that went well since (it forgets it only at its next read).
  CourierApiException? _answered;
  bool _tokensUnread = false;
  bool _working = false;
  bool _disposed = false;

  SessionPhase get phase => _phase;

  /// The data layer; there from the moment the journal is open.
  CourierStore? get store => _store;

  /// Why the phase is [SessionPhase.blocked].
  CourierApiException? get problem => _problem;

  /// How long the server asked to wait before [retry] (429); `null`: no wait.
  Duration? get retryWait {
    final Duration? left = _retryAt?.difference(_clock());
    return left != null && left > Duration.zero ? left : null;
  }

  /// Why the last session ended without the courier asking for it (`refresh_reused`, `expired`, ...); `null`
  /// after a sign-out by hand.
  String? get endReason => _endReason;

  /// RIZQIM has blocked this courier and no food is left to bring: there is nothing more to do here, signed in still or
  /// not any more. First of all they read [unreadRefusals].
  bool get accountBlocked {
    if (_phase == SessionPhase.signedOut) return _endReason == blockedReason;
    return _blocked &&
        _store!.listKnown &&
        _store!.deliveries.isEmpty &&
        _store!.pendingActions.isEmpty;
  }

  /// Blocked, and whether food is with them the server has not said yet (a sign-in whose first list is on its way).
  bool get blockedUnsure => _blocked && !_store!.listKnown;

  bool get _blocked =>
      _phase == SessionPhase.active && (_store?.me?.courier.isBlocked ?? false);

  /// Refusals the courier has not seen yet, also of a session that the server ended right after them.
  List<QueuedAction> get unreadRefusals => <QueuedAction>[
    for (final QueuedAction a in _refusals)
      if (a.isIssue) a,
  ];

  static const String blockedReason = 'blocked';

  /// From the page of [accountBlocked] to the sign-in screen.
  Future<void> leaveBlocked() async {
    if (_phase == SessionPhase.active) {
      await signOut();
    } else if (_phase == SessionPhase.signedOut) {
      _endReason = null;
      notifyListeners();
    }
  }

  /// [SessionPhase.storageFailed]: only the kept token is unreadable, so signing in anew is a way on.
  bool get canSignInAnew => _tokensUnread;

  /// The server asks for a newer version; `null`: it does not.
  UpdateInfo? get update {
    final CourierApiException? refused = switch (_phase) {
      SessionPhase.blocked =>
        _problem?.reason == RefusalReason.appOutdated ? _problem : null,
      SessionPhase.active =>
        identical(_store?.outdated, _answered) ? null : _store?.outdated,
      _ => null,
    };
    if (refused != null) {
      return UpdateInfo(
        url: refused.updateUrl,
        version: refused.minimumVersion,
      );
    }
    final ReleaseInfo? release = _store?.me?.release;
    if (_phase == SessionPhase.active &&
        release?.state == ReleaseState.updateRequired) {
      return UpdateInfo(url: release!.url, version: release.latest);
    }
    return null;
  }

  /// Whether the update stands in the way of everything else. Only when the server asks for it, and never while the
  /// courier has a shift, a delivery or an unsent action: those are finished first (the server refuses a new shift,
  /// not the work that is under way).
  bool get updateBlocks {
    if (update == null) return false;
    if (_phase == SessionPhase.blocked) return true;
    final CourierStore? s = _store;
    return s != null &&
        !s.onShift &&
        s.deliveries.isEmpty &&
        s.pendingActions.isEmpty;
  }

  /// At app start, after [AuthSession.restore]. Does nothing once it has got anywhere.
  Future<void> start() async {
    if (_working ||
        (_phase != SessionPhase.starting &&
            _phase != SessionPhase.storageFailed)) {
      return;
    }
    _working = true;
    try {
      _to(SessionPhase.starting);
      if (_store == null) {
        try {
          _store = await _openStore();
        } on Object catch (e, st) {
          // Without a journal an action could be lost: the app does not go on
          _storageInUse = e is JournalInUseException;
          if (!_storageInUse) _onError?.call(e, st);
          return _to(SessionPhase.storageFailed);
        }
        if (_disposed) return;
        _storageInUse = false;
        _store!.addListener(_onStore);
      }
      if (_auth.storageError != null && _auth.user == null) {
        _tokensUnread = true;
        return _to(SessionPhase.storageFailed);
      }
      await _enter();
    } finally {
      _working = false;
    }
  }

  Future<void> _enter() async {
    if (_auth.user != null && await _read(leavingKey) != null) {
      return _end(null);
    }
    bool known = false;
    if (_auth.user != null) {
      await _guarded(() async => known = await _store!.restore());
    }
    if (_auth.user == null) {
      // No token (or it died just now): customers a broken sign-out left behind go too
      await _guarded(_store!.signOut);
      return _to(SessionPhase.signedOut);
    }
    if (known) return _to(SessionPhase.active);
    await _check();
  }

  /// [SessionPhase.storageFailed] because another copy of the app has the journal open: nothing is broken.
  bool get storageInUse => _storageInUse;
  bool _storageInUse = false;

  /// "Try again" of [SessionPhase.storageFailed] and [SessionPhase.blocked].
  Future<void> retry() async {
    if (_working) return;
    switch (_phase) {
      case SessionPhase.storageFailed:
        _tokensUnread = false;
        await _auth.restore();
        await start();
      case SessionPhase.blocked:
        if (retryWait != null) return;
        _working = true;
        try {
          await _check();
        } finally {
          _working = false;
        }
      default:
    }
  }

  /// The kept token cannot be read and the person signs in again.
  Future<void> signInAnew() async {
    if (!_tokensUnread || _phase != SessionPhase.storageFailed) return;
    _tokensUnread = false;
    await _guarded(_store!.signOut);
    _to(SessionPhase.signedOut);
  }

  /// The sign-in screen's result.
  Future<void> signedIn(UserSession session) async {
    if (_working || _phase != SessionPhase.signedOut) return;
    _working = true;
    try {
      _endReason = null;
      _wasBlocked = false;
      // A mark that could not be deleted is about the session before this one
      await _guarded(() => _memory.delete(leavingKey));
      await device.keep(session.deviceUuid);
      await _auth.signInUser(session);
      await _check();
    } finally {
      _working = false;
    }
  }

  Future<void> _check() async {
    _to(SessionPhase.checking);
    try {
      await _store!.signIn();
      _answered = _store!.outdated;
      if (_phase == SessionPhase.checking) return _to(SessionPhase.active);
      // The token died while the answer was on its way: it opened a session nobody has
      await _guarded(_store!.signOut);
    } on CourierApiException catch (e) {
      if (_phase != SessionPhase.checking) return;
      if (e.isUnauthorized) return _end('unauthorized');
      _problem = e;
      _retryAt = e.failure == ApiFailure.rateLimited
          ? _clock().add(e.retryAfter ?? const Duration(minutes: 1))
          : null;
      _to(SessionPhase.blocked);
    } on Object catch (e, st) {
      _onError?.call(e, st);
      if (_phase == SessionPhase.checking) _to(SessionPhase.storageFailed);
    }
  }

  /// Signing out by hand. Refused while a delivery is in hand, and while actions wait of a courier who cannot sign in
  /// again ([SignOutCheck.lost]), whatever [confirmed] says.
  Future<SignOutAnswer> signOut({bool confirmed = false}) async {
    if (_phase == SessionPhase.active) {
      final SignOutCheck check = _store!.signOutCheck;
      if (check.refused) return SignOutAnswer.refused;
      if (check.needsConfirmation && !confirmed) {
        return SignOutAnswer.needsConfirmation;
      }
    } else if (_phase != SessionPhase.blocked) {
      return SignOutAnswer.done;
    }
    await _end(null);
    return SignOutAnswer.done;
  }

  void _onAuth(AuthEvent event) {
    if (event.kind != AuthEventKind.userSignedOut || _auth.user != null) return;
    switch (_phase) {
      case SessionPhase.checking || SessionPhase.blocked || SessionPhase.active:
        unawaited(_end(event.reason ?? 'expired'));
      case SessionPhase.starting:
        // Another request (the push token) met the dead session first; [_enter] finds no token
        _endReason = event.reason;
      default:
    }
  }

  void _onStore() {
    if (_store!.me case final CourierMe me) _wasBlocked = me.courier.isBlocked;
    if (_store!.owner != null) _refusals = _store!.issues;
    if (_phase == SessionPhase.active &&
        _store!.session == CourierSession.expired) {
      unawaited(_end('expired'));
      return;
    }
    if (!_disposed) notifyListeners();
  }

  Future<void> _end(String? reason) async {
    if (_phase == SessionPhase.leaving || _phase == SessionPhase.signedOut) {
      return;
    }
    // Nothing of a customer is shown from here on
    _to(SessionPhase.leaving);
    await _guarded(() => _memory.write(leavingKey, '1'));
    // The data first: a token without data is asked about again, data without a token would stay on the phone
    await _guarded(_store!.signOut);
    await _guarded(() => _auth.signOutUser(reason: reason ?? 'logout'));
    await _guarded(() => _memory.delete(leavingKey));
    _endReason = reason != null && _wasBlocked ? blockedReason : reason;
    _problem = null;
    _to(SessionPhase.signedOut);
  }

  Future<String?> _read(String key) async {
    try {
      return await _memory.read(key);
    } on Object {
      return null;
    }
  }

  /// A step whose failure must not stop the next one.
  Future<void> _guarded(Future<void> Function() body) async {
    try {
      await body();
    } on Object catch (e, st) {
      _onError?.call(e, st);
    }
  }

  void _to(SessionPhase next) {
    _phase = next;
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    _store?.removeListener(_onStore);
    unawaited(_authEvents.cancel());
    super.dispose();
  }
}

/// [CourierStore] as a [Listenable], for `ListenableBuilder`.
class StoreListenable implements Listenable {
  const StoreListenable(this.store);

  final CourierStore store;

  @override
  void addListener(VoidCallback listener) => store.addListener(listener);

  @override
  void removeListener(VoidCallback listener) => store.removeListener(listener);

  @override
  bool operator ==(Object other) =>
      other is StoreListenable && identical(other.store, store);

  @override
  int get hashCode => identityHashCode(store);
}
