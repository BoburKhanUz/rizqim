import 'package:flutter/widgets.dart';

import '../../feature.dart';
import '../../services.dart';
import 'alert_settings_page.dart';
import 'sms_page.dart';
import 'sms_phone_page.dart';

const String alertSettingsRoute = '/alert_settings';

/// Who gets the SMS of an unanswered alarm.
const String smsRoute = '/alert_settings/sms';

/// Adds a number to it. Needs [SmsPhoneArgs]; gives back the new `SmsSettings`, [smsPhoneUnsure] or `null`.
const String smsPhoneRoute = '/alert_settings/sms/phone';

/// Routes of the `alert_settings` feature. Names start with `/alert_settings`.
const List<PartnerRoute> alertSettingsRoutes = <PartnerRoute>[
  PartnerRoute(alertSettingsRoute, _page),
  PartnerRoute(smsRoute, _sms),
  PartnerRoute(smsPhoneRoute, _smsPhone),
];

Widget _page(BuildContext context, PartnerServices services, Object? _) =>
    const AlertSettingsPage();

Widget _sms(BuildContext context, PartnerServices services, Object? _) =>
    const SmsPage();

Widget _smsPhone(
  BuildContext context,
  PartnerServices services,
  Object? arguments,
) => SmsPhonePage(arguments! as SmsPhoneArgs);
