import 'package:partner_data/partner_data.dart';

import '../../l10n/l10n.dart';
import '../../shell/error_text.dart';
import '../../shell/store_time.dart';
import '../../shell/wait.dart';

/// A failed request of the SMS settings. Two refusals come without a code the app words, in the server's Uzbek: they
/// have words of their own here.
String smsErrorText(AppL10n tr, PartnerException e) {
  if (e.reason == PartnerRefusal.notFound) {
    return tr.t('alertSettings.sms.noBranch');
  }
  if (e.isForbidden && e.reasonCode == null) {
    return tr.t('alertSettings.sms.noRight');
  }
  return errorText(tr, e);
}

/// [e] with [smsErrorText] for a message, for a `LoadView`.
PartnerException smsWorded(AppL10n tr, PartnerException e) =>
    e.reason == PartnerRefusal.notFound || e.isForbidden && e.reasonCode == null
    ? PartnerException(
        failure: e.failure,
        statusCode: e.statusCode,
        message: smsErrorText(tr, e),
      )
    : e;

/// What a button that has to wait says: the seconds of a minute, but the hour of the day when the limit of an hour or
/// of the whole day is used up.
String smsWaitWord(
  AppL10n tr,
  Duration left, {
  required DateTime now,
  required String timezone,
}) => left < const Duration(minutes: 10)
    ? tr.t('common.wait', <String, Object?>{'time': waitLabel(left)})
    : tr.t('alertSettings.sms.waitUntil', <String, Object?>{
        // A minute later: the label has no seconds
        'time': momentLabel(
          tr,
          now.add(left + const Duration(minutes: 1)),
          now: now,
          timezone: timezone,
        ),
      });
