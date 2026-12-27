import 'package:flutter/foundation.dart';
import 'package:partner_data/partner_data.dart';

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

  /// The choice of an account came too late: a new code is needed.
  choiceExpired,
  network,

  /// Something in between answered with a page of its own (a Wi-Fi sign-in page).
  wifiPage,

  /// The server failed.
  server,

  /// Another refusal, in the server's words ([PhoneSignInFlow.refusal]).
  refused,
}

/// Signing in with a phone number and an SMS code, without a screen: phone, code, and a choice when the number holds
/// several accounts.
///
/// The courier app's flow of the same name over [SessionRepository], which keeps the session itself: a sign-in that
/// succeeded is `session.stage`, not an answer of this class.
class PhoneSignInFlow extends ChangeNotifier {
  PhoneSignInFlow(this._session, {required this._clock});

  final SessionRepository _session;

  /// The server's clock (`data.clock.now`): waiting does not depend on the phone's.
  final DateTime Function() _clock;

  /// The server sends one code a minute to a number; also the wait after a 429 that names no time.
  static const Duration oneCodeEvery = Duration(minutes: 1);

  PhoneSignInStep _step = PhoneSignInStep.phone;
  String _phone = '';

  /// The number whose code is on its way or in the person's hands; `null` once that code is spent.
  String? _codeSentTo;
  DateTime? _nextCodeAt;
  DateTime? _sendBlockedUntil;
  DateTime? _verifyBlockedUntil;
  SignInProblem? _problem;
  PartnerException? _outdated;
  String _refusal = '';
  AccountSelectionRequiredException? _choice;
  bool _busy = false;
  bool _disposed = false;

  PhoneSignInStep get step => _step;

  /// The number as it was sent (`+998901234567`).
  String get phone => _phone;
  bool get busy => _busy;
  SignInProblem? get problem => _problem;

  /// [SignInProblem.refused]: what the server said.
  String get refusal => _refusal;

  /// 426: this build may not sign in any more.
  bool get outdated => _outdated != null;

  /// Where the new version is.
  String? get updateUrl => switch (_outdated?.data['url']) {
    final String url => url,
    _ => null,
  };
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
    _phone = phone;
    if (_codeSentTo == phone && _left(_nextCodeAt) != null) {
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
        await _session.sendCode(_phone);
        _codeSentTo = _phone;
        _nextCodeAt = _clock().add(oneCodeEvery);
        _verifyBlockedUntil = null;
        _step = PhoneSignInStep.code;
      },
      (PartnerException e) {
        if (e.failure == ApiFailure.rateLimited) _sendBlockedUntil = _until(e);
        return _shared(e);
      },
    );
  }

  Future<void> verify(String code) async {
    if (_busy || verifyWait != null || _step != PhoneSignInStep.code) return;
    await _run(
      () async {
        try {
          await _session.verify(phone: _phone, code: code);
        } on AccountSelectionRequiredException catch (e) {
          _choice = e;
          _step = PhoneSignInStep.account;
        }
        _codeSentTo = null;
      },
      (PartnerException e) {
        if (e.statusCode == 403) {
          // The code was right and is spent
          _restart();
          return switch (e.reason) {
            PartnerRefusal.platformAccount => SignInProblem.platformAccount,
            PartnerRefusal.staffAccountNotFound => SignInProblem.notStaff,
            _ => _refused(e),
          };
        }
        if (e.failure == ApiFailure.rateLimited) {
          _verifyBlockedUntil = _until(e);
        }
        return e.statusCode == 422 ? SignInProblem.codeWrong : _shared(e);
      },
    );
  }

  Future<void> select(PhoneAccount chosen) async {
    final AccountSelectionRequiredException? choice = _choice;
    if (_busy || verifyWait != null || choice == null) return;
    await _run(() => _session.chooseAccount(choice, userId: chosen.userId), (
      PartnerException e,
    ) {
      if (e.failure == ApiFailure.rateLimited) _verifyBlockedUntil = _until(e);
      final int? status = e.statusCode;
      if (status == 422 || status == 403) {
        _restart();
        return SignInProblem.choiceExpired;
      }
      return _shared(e);
    });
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

  DateTime _until(PartnerException e) =>
      _clock().add(e.retryAfter ?? oneCodeEvery);

  SignInProblem? _shared(PartnerException e) {
    if (e.reasonCode == 'app_outdated') {
      _outdated = e;
      return null;
    }
    return switch (e.failure) {
      ApiFailure.rateLimited => SignInProblem.tooMany,
      ApiFailure.network => SignInProblem.network,
      ApiFailure.unexpected => SignInProblem.wifiPage,
      ApiFailure.refused => _refused(e),
      _ => SignInProblem.server,
    };
  }

  SignInProblem _refused(PartnerException e) {
    _refusal = e.message;
    return e.message.isEmpty ? SignInProblem.server : SignInProblem.refused;
  }

  Future<void> _run(
    Future<void> Function() body,
    SignInProblem? Function(PartnerException e) failed,
  ) async {
    _busy = true;
    _problem = null;
    _changed();
    try {
      await body();
    } on InvalidPhoneException {
      _problem = SignInProblem.phoneInvalid;
    } on PartnerException catch (e) {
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
