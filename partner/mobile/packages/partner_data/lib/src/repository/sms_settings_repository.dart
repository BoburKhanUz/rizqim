import '../api/partner_api.dart';
import '../models/sms_settings.dart';

/// Who gets the SMS of a branch's unanswered alarm. Reading needs `orders.manage`, every change `settings.manage` (the
/// owner's). Every call goes to the server at once and throws `PartnerException`; after one with `leavesUnsure` the
/// server has the change or not: [load] tells.
class SmsSettingsRepository {
  SmsSettingsRepository(this._api);

  final PartnerApi _api;

  Future<SmsSettings> load(int branchId) => _api.smsSettings(branchId);

  Future<SmsSettings> setEnabled(int branchId, {required bool value}) =>
      _api.setSmsEnabled(branchId, value);

  /// First step: a code goes to [phone] (`+998` and nine digits). Nothing is saved: the second step sends the number
  /// again.
  Future<SmsCode> sendCode(int branchId, String phone) =>
      _api.sendSmsCode(branchId, phone);

  /// Second step. Sent again for a number that is there already: the same answer, whatever the code.
  Future<SmsSettings> confirm(int branchId, String phone, String code) =>
      _api.confirmSmsPhone(branchId, phone, code);

  /// The server removes by the place, and since a screen read the list a colleague may have put another number there: so
  /// it is looked at first. Gone already: nothing is sent, the list of now is the answer.
  Future<SmsSettings> remove(int branchId, SmsPhone phone) async {
    final SmsSettings now = await load(branchId);
    return now.phones.any(phone.isSame)
        ? _api.removeSmsPhone(branchId, phone.n)
        : now;
  }
}
