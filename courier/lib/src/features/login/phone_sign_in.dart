import 'package:flutter/foundation.dart';
import 'package:rizqim_api/rizqim_api.dart';

/// Where a phone sign-in stands.
enum PhoneSignInStep {
  phone,
  code,

  /// The number holds several accounts: one is chosen.
  account,
}

/// What went wrong last. The screen has the words.
enum SignInProblem {
  /// Not `+998` and nine digits.
  phoneInvalid,

  /// 429: nothing is sent until [PhoneSignInFlow.sendWait] / [PhoneSignInFlow.verifyWait] is over.
  tooMany,
  codeWrong,

  /// No store has this number in its staff list.
  notStaff,

  /// The number belongs to an account of the platform, not of a store.
  platformAccount,

  /// The account is blocked: nobody signs in to it.
  blocked,

  /// The choice of an account came too late: a new code is needed.
  choiceExpired,
  network,

  /// The server failed or answered what this build cannot read.
  server,
}

/// Signing in with a phone number and an SMS code, without a screen: phone, code, and a choice when the number holds
/// several accounts.
///
/// Nothing here is one app's own: what kind of [account] signs in and which [device] it is bound to come from
/// outside, so the class can move to the shared mobile package (docs/PHASE7_PLAN.md, "U qadami").
class PhoneSignInFlow extends ChangeNotifier {
  PhoneSignInFlow({
    required this._remote,
    required this.account,
    required this._device,
    required this._onSignedIn,
    this.fleet = false,
    this._clock = DateTime.now,
  });

  final AuthRemote _remote;

  /// `account` of the request (`staff`).
  final String account;

  /// The app knows RIZQIM's own courier, an account without a store ([PhoneAccount.store] is null).
  final bool fleet;
  final Future<PhoneLoginDevice> Function() _device;

  /// The server let the person in: the session is the app's to keep. A failure of this is not a [SignInProblem].
  final Future<void> Function(PhoneSignIn signedIn) _onSignedIn;
  final DateTime Function() _clock;

  /// The server sends one code a minute to a number; also the wait after a 429 that names no time.
  static const Duration oneCodeEvery = Duration(minutes: 1);

  /// 403 of a blocked account, wherever a session would begin.
  static const String _accountBlocked = 'account_blocked';

  PhoneSignInStep _step = PhoneSignInStep.phone;
  String _phone = '';

  /// The number whose code is on its way or in the person's hands; `null` once that code is spent.
  String? _codeSentTo;
  DateTime? _nextCodeAt;
  DateTime? _sendBlockedUntil;
  DateTime? _verifyBlockedUntil;
  SignInProblem? _problem;
  AppOutdatedException? _outdated;
  AccountSelectionRequiredException? _choice;
  bool _busy = false;
  bool _disposed = false;

  PhoneSignInStep get step => _step;

  /// The number as it was sent (`+998901234567`).
  String get phone => _phone;
  bool get busy => _busy;
  SignInProblem? get problem => _problem;

  /// 426: this build may not sign in any more.
  AppOutdatedException? get outdated => _outdated;
  List<PhoneAccount> get accounts =>
      _choice?.accounts ?? const <PhoneAccount>[];

  /// How long no code can be asked for; `null`: now.
  Duration? get sendWait =>
      _left(_sendBlockedUntil) ??
      (_step == PhoneSignInStep.code ? _left(_nextCodeAt) : null);

  /// How long no code (and no choice) is taken; `null`: now.
  Duration? get verifyWait => _left(_verifyBlockedUntil);

  Duration? _left(DateTime? until) {
    if (until == null) return null;
    final Duration left = until.difference(_clock());
    return left > Duration.zero ? left : null;
  }

  Future<void> sendCode(String phone) async {
    if (_busy) return;
    final String? number = PhoneLoginDevice.normalizePhone(phone);
    if (number == null) {
      _problem = SignInProblem.phoneInvalid;
      return _changed();
    }
    _phone = number;
    if (_codeSentTo == number && _left(_nextCodeAt) != null) {
      // Went back and on again: the code that was sent is still good
      _problem = null;
      _step = PhoneSignInStep.code;
      return _changed();
    }
    await _send();
  }

  /// Another code to the same number.
  Future<void> resend() => _send();

  Future<void> _send() async {
    if (_busy || sendWait != null) return;
    await _run(
      () async {
        await _remote.sendPhoneCode(_phone);
        _codeSentTo = _phone;
        _nextCodeAt = _clock().add(oneCodeEvery);
        _verifyBlockedUntil = null;
        _step = PhoneSignInStep.code;
      },
      (ApiException e) {
        if (e.isRateLimited) _sendBlockedUntil = _until(e);
        return _shared(e);
      },
    );
  }

  Future<void> verify(String code) async {
    if (_busy || verifyWait != null || _step != PhoneSignInStep.code) return;
    await _run(
      () async => _enter(
        await _remote.verifyPhoneCode(
          phone: _phone,
          code: code,
          device: await _device(),
          account: account,
          fleet: fleet,
        ),
      ),
      (ApiException e) {
        if (e is AccountSelectionRequiredException) {
          _codeSentTo = null;
          _choice = e;
          _step = PhoneSignInStep.account;
          return null;
        }
        if (e.statusCode == 403) {
          // The code was right and is spent
          _restart();
          return switch (e.reason) {
            PhoneLoginReason.platformAccount => SignInProblem.platformAccount,
            _accountBlocked => SignInProblem.blocked,
            _ => SignInProblem.notStaff,
          };
        }
        if (e.isRateLimited) _verifyBlockedUntil = _until(e);
        return e.statusCode == 422 ? SignInProblem.codeWrong : _shared(e);
      },
    );
  }

  Future<void> select(PhoneAccount chosen) async {
    final AccountSelectionRequiredException? choice = _choice;
    if (_busy || verifyWait != null || choice == null) return;
    await _run(
      () async => _enter(
        await _remote.selectPhoneAccount(
          selectionToken: choice.selectionToken,
          userId: chosen.userId,
          device: await _device(),
        ),
      ),
      (ApiException e) {
        if (e.isRateLimited) _verifyBlockedUntil = _until(e);
        final int? status = e.statusCode;
        if (status == 422 || status == 403) {
          _restart();
          return e.reason == _accountBlocked
              ? SignInProblem.blocked
              : SignInProblem.choiceExpired;
        }
        return _shared(e);
      },
    );
  }

  /// Back to the phone number.
  void back() {
    if (_busy) return;
    _choice = null;
    _outdated = null;
    _problem = null;
    _step = PhoneSignInStep.phone;
    _changed();
  }

  /// The person changes what they typed: the last complaint is about something else now.
  void clearProblem() {
    if (_problem == null || _problem == SignInProblem.tooMany) return;
    _problem = null;
    _changed();
  }

  void _restart() {
    _codeSentTo = null;
    _choice = null;
    _step = PhoneSignInStep.phone;
  }

  Future<void> _enter(PhoneSignIn signedIn) async {
    _codeSentTo = null;
    await _onSignedIn(signedIn);
  }

  DateTime _until(ApiException e) => _clock().add(e.retryAfter ?? oneCodeEvery);

  SignInProblem? _shared(ApiException e) {
    if (e is AppOutdatedException) {
      _outdated = e;
      return null;
    }
    if (e.isRateLimited) return SignInProblem.tooMany;
    return e.isNetworkError ? SignInProblem.network : SignInProblem.server;
  }

  Future<void> _run(
    Future<void> Function() body,
    SignInProblem? Function(ApiException e) failed,
  ) async {
    _busy = true;
    _problem = null;
    _changed();
    try {
      await body();
    } on ApiException catch (e) {
      _problem = failed(e);
    } finally {
      _busy = false;
      _changed();
    }
  }

  void _changed() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}
