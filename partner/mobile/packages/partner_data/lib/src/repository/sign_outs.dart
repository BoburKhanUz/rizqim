import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart'
    show
        ApiException,
        AuthEvent,
        AuthEventKind,
        AuthScope,
        RizqimClient,
        SecureKeyValueStore,
        UserSession,
        scoped,
        userSessionExtraKey;

import '../models/json.dart';

/// Sign-outs the server did not hear of. The phone forgets the person at once, but until the server knows, it goes on
/// sending their alarms to this phone. So the session's tokens stay in the secure store, with nobody signed in by them,
/// until the server took the sign-out (200) or has refused the session itself for good (`refresh_*`: it stops the push
/// then). Nothing else ends it: not another 4xx (a proxy, a route that is being deployed), not a page of a Wi-Fi, and
/// not this phone's clock, which anybody can set.
class SignOuts {
  SignOuts(this._client, this._store, {required this.timers}) {
    _client.dio.interceptors
      ..removeWhere((Interceptor i) => i is _LogoutHeard)
      ..add(_LogoutHeard(_heard.add));
  }

  final RizqimClient _client;
  final SecureKeyValueStore _store;
  final bool timers;

  static const String _key = 'partner.sign_outs.v1';
  static const String _logoutPath = '/v1/auth/logout';

  /// Between attempts while the app is on the screen.
  static const Duration retryEvery = Duration(seconds: 30);

  /// The sessions (`AuthSession.userSessionId`) whose sign-out the server answered.
  final Set<int> _heard = <int>{};
  Future<void>? _running;

  /// The sign-outs under way, by session: the next person may leave while the request of the one before still hangs.
  final Map<int, Future<void>> _leaving = <int, Future<void>>{};
  int _holds = 0;
  bool _front = true;
  bool _disposed = false;
  Timer? _timer;

  /// How long a sign-in waits for a sign-out that is still under way: then the connection is no good for either.
  static const Duration patience = Duration(seconds: 12);

  /// Signs the person out of the phone. The wish is on the disk before the server is asked.
  Future<void> signOut() {
    final UserSession? mine = _client.auth.user;
    if (mine == null) return Future<void>.value();
    final int session = _client.auth.userSessionId;
    return _leaving[session] ??= _signOut(mine, session).whenComplete(() {
      _leaving.remove(session);
      _heard.remove(session);
    });
  }

  Future<void> _signOut(UserSession mine, int session) async {
    UserSession kept = mine;
    await _keep(kept);
    // A token renewed on the way: the old one is worth nothing from there on
    final StreamSubscription<AuthEvent> renewed = _client.auth.events.listen((
      AuthEvent e,
    ) {
      final UserSession? now = _client.auth.user;
      if (e.kind == AuthEventKind.tokensRefreshed &&
          now != null &&
          _client.auth.userSessionId == session) {
        final UserSession old = kept;
        kept = now;
        unawaited(_replace(old, now));
      }
    });
    try {
      await _client.auth.signOutUser();
    } finally {
      unawaited(renewed.cancel());
    }
    _heard.contains(session) ? await _replace(kept, null) : _again();
  }

  /// Tells the server what it has not heard yet. Never throws; what fails stays for the next time.
  Future<void> deliver() {
    if (_holds > 0 || _disposed) return Future<void>.value();
    return _running ??= _deliver().whenComplete(() => _running = null);
  }

  /// No delivery runs during [signIn]: the server ends every session of the person's phone at a sign-out, and one that
  /// overtakes the sign-in would end the new session. The one that began is waited for.
  Future<T> during<T>(Future<T> Function() signIn) async {
    _holds++;
    try {
      await Future.wait<void>(<Future<void>>[?_running, ..._leaving.values])
          .timeout(patience, onTimeout: () => const <void>[]);
      return await signIn();
    } finally {
      _holds--;
    }
  }

  /// The same person signed in again on this phone: the server closed the sessions before, and this phone is theirs.
  Future<void> forget(String deviceUuid) => _change((List<UserSession> all) {
    all.removeWhere((UserSession s) => s.deviceUuid == deviceUuid);
    return true;
  });

  void setForeground(bool value) {
    _front = value;
    if (value) {
      unawaited(deliver());
    } else {
      _timer?.cancel();
    }
  }

  void dispose() {
    _disposed = true;
    _timer?.cancel();
  }

  Future<void> _deliver() async {
    bool left = false;
    for (final UserSession s in await _read()) {
      if (_disposed) return;
      if (!await _tell(s)) left = true;
    }
    if (left) _again();
  }

  void _again() {
    if (!timers || !_front || _disposed) return;
    _timer?.cancel();
    _timer = Timer(retryEvery, () => unawaited(deliver()));
  }

  /// `true`: the server has heard it, nothing of it is kept any more.
  Future<bool> _tell(UserSession kept) async {
    UserSession s = kept;
    try {
      try {
        // Also with a token that looks expired: only the server knows
        if (!await _logout(s)) return false;
      } on ApiException catch (e) {
        if (!e.isUnauthorized) return false;
        s = await _client.auth.remote.refresh(
          refreshToken: s.refreshToken,
          deviceUuid: s.deviceUuid,
        );
        // The token before is spent. Not kept any more: the person has signed in again meanwhile
        if (!await _replace(kept, s)) return true;
        if (!await _logout(s)) return false;
      }
    } on ApiException catch (e) {
      // The server's word on this very session: it is over, and the phone gets nothing any more
      if (!e.isRefreshDead) return false;
    }
    await _replace(s, null);
    return true;
  }

  /// Whether the API itself answered 200.
  static bool _isAnswer(Response<Object?> r) =>
      r.statusCode == 200 && jsonOf(r.data)?['success'] == true;

  Future<bool> _logout(UserSession s) async {
    try {
      final Response<Object?> r = await _client.dio.post<Object?>(
        _logoutPath,
        options: scoped(
          AuthScope.none,
          Options(
            headers: <String, Object?>{
              'Authorization': 'Bearer ${s.accessToken}',
            },
            // A sign-in may be waiting for this
            connectTimeout: const Duration(seconds: 8),
            receiveTimeout: const Duration(seconds: 10),
          ),
        ),
      );
      return _isAnswer(r);
    } on DioException catch (e) {
      throw ApiException.from(e);
    }
  }

  /// One entry a phone number of the install: an earlier session on it ended when this one began.
  Future<void> _keep(UserSession s) => _change((List<UserSession> all) {
    all
      ..removeWhere((UserSession x) => x.deviceUuid == s.deviceUuid)
      ..add(s);
    return true;
  });

  /// [next] in the place of exactly [old], `null`: nothing. `false`: [old] was not there any more.
  Future<bool> _replace(UserSession old, UserSession? next) =>
      _change((List<UserSession> all) {
        final int at = all.indexWhere(
          (UserSession x) => x.refreshToken == old.refreshToken,
        );
        if (at < 0) return false;
        next == null ? all.removeAt(at) : all[at] = next;
        return true;
      });

  Future<void> _changing = Future<void>.value();

  /// One change of the list at a time. [change]: `false` for nothing to write.
  Future<bool> _change(bool Function(List<UserSession> all) change) {
    final Future<bool> done = _changing.then((_) async {
      final List<UserSession> all = await _read();
      final int before = all.length;
      final bool changed = change(all);
      if (changed && (before > 0 || all.isNotEmpty)) await _write(all);
      return changed;
    });
    _changing = done;
    return done;
  }

  Future<List<UserSession>> _read() async {
    try {
      final Object? all = jsonDecode(await _store.read(_key) ?? '[]');
      return <UserSession>[
        for (final Json j in jsonListOf(all)) UserSession.fromJson(j),
      ];
    } on Object {
      return <UserSession>[];
    }
  }

  Future<void> _write(List<UserSession> all) async {
    try {
      all.isEmpty
          ? await _store.delete(_key)
          : await _store.write(
              _key,
              jsonEncode(<Json>[for (final UserSession s in all) s.toJson()]),
            );
    } on Object {
      // A broken store: the sign-out itself goes on
    }
  }
}

/// `AuthSession.signOutUser` does not say whether the server answered.
class _LogoutHeard extends Interceptor {
  _LogoutHeard(this._onHeard);

  /// The session the answer is for.
  final void Function(int session) _onHeard;

  @override
  void onResponse(
    Response<Object?> response,
    ResponseInterceptorHandler handler,
  ) {
    final RequestOptions request = response.requestOptions;
    final Object? session = request.extra[userSessionExtraKey];
    if (request.path == SignOuts._logoutPath &&
        session is int &&
        SignOuts._isAnswer(response)) {
      _onHeard(session);
    }
    handler.next(response);
  }
}
