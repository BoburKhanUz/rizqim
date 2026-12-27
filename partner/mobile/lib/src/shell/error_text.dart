import 'package:partner_data/partner_data.dart';

import '../l10n/l10n.dart';
import 'wait.dart';

/// A failed request in the person's words: no connection, the wait of a 429, a refusal the app words itself
/// (`reason.<code>`), otherwise the server's own message.
String errorText(AppL10n tr, PartnerException e) => switch (e.failure) {
  ApiFailure.network => tr.t('common.noConnection.text'),
  ApiFailure.rateLimited => tr.t('common.waitText', <String, Object?>{
    'time': waitLabel(e.retryAfter ?? const Duration(minutes: 1)),
  }),
  ApiFailure.server => tr.t('common.serverFailed'),
  ApiFailure.unexpected => tr.t('common.wifiPage'),
  ApiFailure.unauthorized ||
  ApiFailure.sessionEnded => tr.t('common.sessionEnded'),
  ApiFailure.refused => tr.reason(
    e.reasonCode,
    fallback: e.message.isEmpty ? tr.t('common.serverFailed') : e.message,
  ),
};

/// The branches of a 409 `last_listener`, with what to do about it; any other failure as [errorText].
String alarmErrorText(AppL10n tr, PartnerException e) =>
    e.reason == PartnerRefusal.lastListener && e.branches.isNotEmpty
    ? tr.t('common.lastListener', <String, Object?>{
        'branches': e.branches.join(', '),
      })
    : errorText(tr, e);
