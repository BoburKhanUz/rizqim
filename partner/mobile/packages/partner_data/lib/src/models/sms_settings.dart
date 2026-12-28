import 'json.dart';

/// `+998930000009` as the server shows it: `+99893*****09`.
String maskPhone(String phone) {
  final String digits = phone.replaceAll(RegExp(r'\D'), '');
  if (digits.length < 8) return '***';
  return '+${digits.substring(0, 5)}${'*' * (digits.length - 7)}'
      '${digits.substring(digits.length - 2)}';
}

/// An extra number that gets the SMS of a branch's unanswered alarm. Masked for everybody, the owner too.
class SmsPhone {
  const SmsPhone({required this.n, required this.phone, this.verifiedAt});

  /// Its place, not its position: it stays when the other one goes.
  final int n;

  /// `+99890*****67`.
  final String phone;
  final DateTime? verifiedAt;

  /// The same entry, not only one that looks alike behind the stars.
  bool isSame(SmsPhone other) =>
      n == other.n && phone == other.phone && verifiedAt == other.verifiedAt;
}

/// `GET /partner/alert-settings`: does the unanswered alarm of a branch send SMS, and to whom besides the owner and the
/// managers.
class SmsSettings {
  const SmsSettings({
    required this.branchId,
    required this.enabled,
    required this.phones,
    required this.maxPhones,
  });

  /// `null` for an answer that does not say it: neither "on" nor "off" may be made up.
  static SmsSettings? tryParse(Json j) {
    final Object? enabled = j['sms_enabled'];
    final int? branch = intOf(j['branch_id']);
    if (enabled is! bool || branch == null || j['sms_phones'] is! List) {
      return null;
    }
    return SmsSettings(
      branchId: branch,
      enabled: enabled,
      phones: List<SmsPhone>.unmodifiable(<SmsPhone>[
        for (final Json p in jsonListOf(j['sms_phones']))
          SmsPhone(
            n: intOf(p['n']) ?? 0,
            phone: stringOf(p['phone']) ?? '',
            verifiedAt: timeOf(p['verified_at']),
          ),
      ]),
      maxPhones: intOf(j['max_sms_phones']) ?? 2,
    );
  }

  final int branchId;

  /// `false`: no SMS of this branch's alarm to anybody, the owner included.
  final bool enabled;
  final List<SmsPhone> phones;
  final int maxPhones;

  bool get isFull => phones.length >= maxPhones;

  /// [phone] (whole) is here and was not in [since]: how a person whose answer to `confirm` was lost learns that it
  /// went on.
  bool gained(String phone, {required SmsSettings since}) => phones.any(
    (SmsPhone p) =>
        p.phone == maskPhone(phone) &&
        !since.phones.any((SmsPhone old) => old.isSame(p)),
  );
}

/// A code went out to a number. Nothing is saved yet.
class SmsCode {
  const SmsCode({
    required this.phone,
    required this.expiresIn,
    required this.resendIn,
  });

  factory SmsCode.fromJson(Json j) => SmsCode(
    phone: stringOf(j['phone']) ?? '',
    expiresIn: Duration(seconds: intOf(j['expires_in']) ?? 300),
    resendIn: Duration(seconds: intOf(j['resend_in']) ?? 60),
  );

  /// Masked.
  final String phone;
  final Duration expiresIn;

  /// No other code before that.
  final Duration resendIn;
}
