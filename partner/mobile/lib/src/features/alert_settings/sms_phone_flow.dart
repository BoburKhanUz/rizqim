import 'package:flutter/foundation.dart';
import 'package:partner_data/partner_data.dart';

enum SmsPhoneStep { phone, code }

/// What went wrong last. The screen has the words.
enum SmsPhoneProblem {
  /// Not `+998` and nine digits.
  phoneInvalid,

  /// The number is in the list already.
  exists,

  /// The branch has as many numbers as it may; at the second step a colleague was faster.
  full,

  /// The SMS did not leave.
  smsFailed,

  /// 429: wait ([SmsPhoneFlow.sendWait], [SmsPhoneFlow.verifyWait]).
  tooMany,

  /// The answer to "send a code" was lost: the SMS may have gone out.
  sendUnsure,
  codeInvalid,
  codeExpired,

  /// The answer to the code was lost, and the server has not got the number.
  notAdded,

  /// The answer to the code was lost, and the server cannot be asked either.
  unsure,

  /// Another failure ([SmsPhoneFlow.error]).
  other,
}

/// Adding a number that gets the SMS of a branch's alarm, without a screen: a code goes to the number, and with the code
/// the number is saved.
///
/// The person never has to guess whether it was: when the answer to the code is lost the settings are read again, and
/// what is there now decides ([check]). The whole number is only in here and in the requests.
class SmsPhoneFlow extends ChangeNotifier {
  SmsPhoneFlow(
    this._settings, {
    required this._clock,
    required this.branchId,
    required this._before,
  });

  final SmsSettingsRepository _settings;

  /// The server's clock (`data.clock.now`).
  final DateTime Function() _clock;
  final int branchId;

  /// The settings when the person began.
  final SmsSettings _before;

  /// The wait after a 429 that names no time.
  static const Duration _oneCodeEvery = Duration(minutes: 1);

  SmsPhoneStep _step = SmsPhoneStep.phone;
  String _phone = '';

  /// The number that surely got a code, and the one that perhaps did.
  String? _sentTo;
  String? _perhapsSentTo;
  DateTime? _nextCodeAt;
  DateTime? _sendBlockedUntil;
  DateTime? _verifyBlockedUntil;
  SmsPhoneProblem? _problem;
  PartnerException? _error;
  SmsSettings? _done;
  bool _busy = false;
  bool _disposed = false;

  SmsPhoneStep get step => _step;
  bool get busy => _busy;
  SmsPhoneProblem? get problem => _problem;
  PartnerException? get error => _error;

  /// Not `null`: the number is saved, these are the settings now.
  SmsSettings? get done => _done;

  /// Nobody knows yet whether the number was saved.
  bool get unsure => _problem == SmsPhoneProblem.unsure;

  /// The number the code went to, as it may be shown.
  String get shown => maskPhone(_phone);

  /// Without having heard "it was sent" the code for [phone] may still be in somebody's hands.
  bool mayHaveCode(String phone) => _perhapsSentTo == phone;

  /// How long no code can be asked for; `null`: now.
  Duration? get sendWait =>
      _left(_sendBlockedUntil) ??
      (_step == SmsPhoneStep.code ? _left(_nextCodeAt) : null);

  /// How long no code is taken; `null`: now.
  Duration? get verifyWait => _left(_verifyBlockedUntil);

  Duration? _left(DateTime? until) {
    final Duration? left = until?.difference(_clock());
    return left != null && left > Duration.zero ? left : null;
  }

  Future<void> send(String phone) async {
    if (_busy) return;
    if (!RegExp(r'^\+998\d{9}$').hasMatch(phone)) {
      _problem = SmsPhoneProblem.phoneInvalid;
      return _changed();
    }
    _phone = phone;
    // Went back and on again: the code that was sent is still good
    if (_sentTo == phone && _left(_nextCodeAt) != null) return _toCode();
    await _send();
  }

  /// Another code to the same number; the one before works until it is over.
  Future<void> resend() => _send();

  Future<void> _send() async {
    if (_busy || sendWait != null) return;
    await _run(
      () async {
        final SmsCode sent = await _settings.sendCode(branchId, _phone);
        _sentTo = _phone;
        _perhapsSentTo = null;
        _nextCodeAt = _clock().add(sent.resendIn);
        _step = SmsPhoneStep.code;
      },
      (PartnerException e) async {
        if (e.leavesUnsure) {
          _perhapsSentTo = _phone;
          return SmsPhoneProblem.sendUnsure;
        }
        if (e.failure == ApiFailure.rateLimited) {
          // Perhaps because a code went out a moment ago
          _perhapsSentTo = _phone;
          _sendBlockedUntil = _until(e);
        }
        return _shared(e);
      },
    );
  }

  /// The person has the code although the app never heard that it was sent.
  void enterCode(String phone) {
    if (_busy || !mayHaveCode(phone)) return;
    _phone = phone;
    _toCode();
  }

  void _toCode() {
    _problem = null;
    _step = SmsPhoneStep.code;
    _changed();
  }

  Future<void> confirm(String code) async {
    if (_busy ||
        unsure ||
        verifyWait != null ||
        _done != null ||
        _step != SmsPhoneStep.code) {
      return;
    }
    await _run(
      () async => _done = await _settings.confirm(branchId, _phone, code),
      (PartnerException e) {
        if (e.leavesUnsure) return _ask();
        if (e.failure == ApiFailure.rateLimited) {
          _verifyBlockedUntil = _until(e);
        }
        return Future<SmsPhoneProblem?>.value(_shared(e));
      },
    );
  }

  /// While [unsure]: asks the server again.
  Future<void> check() async {
    if (_busy || !unsure) return;
    _busy = true;
    _changed();
    _problem = await _ask();
    _busy = false;
    _changed();
  }

  /// Is the number there? `null`: it is ([done]).
  Future<SmsPhoneProblem?> _ask() async {
    try {
      final SmsSettings now = await _settings.load(branchId);
      if (!now.gained(_phone, since: _before)) return SmsPhoneProblem.notAdded;
      _done = now;
      return null;
    } on PartnerException {
      return SmsPhoneProblem.unsure;
    }
  }

  /// Back to the number.
  void back() {
    if (_busy) return;
    _problem = null;
    _step = SmsPhoneStep.phone;
    _changed();
  }

  /// The person changes what they typed: the last complaint is about something else now.
  void clearProblem() {
    if (_problem == null || unsure || _problem == SmsPhoneProblem.tooMany) {
      return;
    }
    _problem = null;
    _changed();
  }

  DateTime _until(PartnerException e) =>
      _clock().add(e.retryAfter ?? _oneCodeEvery);

  SmsPhoneProblem _shared(PartnerException e) {
    if (e.failure == ApiFailure.rateLimited) return SmsPhoneProblem.tooMany;
    if (e.errors.containsKey('phone')) return SmsPhoneProblem.phoneInvalid;
    if (e.errors.containsKey('code')) return SmsPhoneProblem.codeInvalid;
    return switch (e.reason) {
      PartnerRefusal.phoneExists => SmsPhoneProblem.exists,
      PartnerRefusal.phoneLimit => SmsPhoneProblem.full,
      PartnerRefusal.smsFailed => SmsPhoneProblem.smsFailed,
      PartnerRefusal.codeInvalid => SmsPhoneProblem.codeInvalid,
      PartnerRefusal.codeExpired => SmsPhoneProblem.codeExpired,
      _ => SmsPhoneProblem.other,
    };
  }

  Future<void> _run(
    Future<void> Function() body,
    Future<SmsPhoneProblem?> Function(PartnerException e) failed,
  ) async {
    _busy = true;
    _problem = null;
    _error = null;
    _changed();
    try {
      await body();
    } on PartnerException catch (e) {
      _error = e;
      _problem = await failed(e);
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
