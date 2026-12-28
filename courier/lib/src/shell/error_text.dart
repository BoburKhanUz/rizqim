import 'package:courier_data/courier_data.dart';

import '../l10n/l10n.dart';
import 'wait.dart';

/// A failed request in the courier's words: no connection, the wait of a 429, a refusal the app words itself
/// (`reason.<code>`), otherwise the server's own message.
String errorText(AppL10n tr, CourierApiException e) => switch (e.failure) {
  ApiFailure.network => tr.t('common.noConnection.text'),
  ApiFailure.rateLimited => tr.t('common.wait', <String, Object?>{
    'time': waitLabel(e.retryAfter ?? const Duration(minutes: 1)),
  }),
  ApiFailure.server || ApiFailure.unexpected => tr.t('common.serverFailed'),
  ApiFailure.unauthorized => tr.t('login.ended'),
  ApiFailure.refused => tr.reason(
    e.reasonCode,
    fallback: e.message.isEmpty ? tr.t('common.serverFailed') : e.message,
  ),
};
