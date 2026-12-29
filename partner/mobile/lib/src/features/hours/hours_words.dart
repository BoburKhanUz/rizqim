import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';

import '../../l10n/l10n.dart';
import '../../shell/error_text.dart';
import '../../shell/wait.dart';

/// Why a change of a branch (the pause, the hours, the stop-list) was not made. Without an answer nobody knows whether
/// it was: that is said, and that the app will not send it again by itself.
String changeErrorText(AppL10n tr, PartnerException e) => switch (e) {
  PartnerException(statusCode: 501) => tr.t('hours.notYet'),
  PartnerException(statusCode: 404) => tr.t('hours.branchGone'),
  PartnerException(isForbidden: true) => tr.t('hours.noRights'),
  PartnerException(
    failure: ApiFailure.network || ApiFailure.server || ApiFailure.unexpected,
  ) =>
    tr.t('hours.noAnswer'),
  _ => errorText(tr, e),
};

/// What to say when the pause was taken off and the branch is not open all the same: somebody closed it by hand
/// meanwhile, or its hours are over. `null`: it is open.
String? notOpenText(AppL10n tr, StoreBranch? b) => switch (b?.state) {
  BranchState.closedByHand => tr.t('hours.pause.closed'),
  BranchState.offHours => tr.t('hours.pause.offHours'),
  BranchState.open || BranchState.paused || null => null,
};

/// "09:00 – 23:00", "18:00 – 03:00 (ertasi kuni)", "Kecha-yu kunduz".
String hoursWord(AppL10n tr, BranchHours h) => h.isAllDay
    ? tr.t('hours.allDay')
    : tr.t(
        h.isOvernight ? 'hours.window.overnight' : 'hours.window',
        <String, Object?>{'open': h.open, 'close': h.close},
      );

/// "30:00", from an hour on "1:59:59".
String leftLabel(Duration left) {
  final int seconds = (left.inMilliseconds / 1000).ceil();
  if (seconds < 3600) return waitLabel(left);
  String two(int n) => n.toString().padLeft(2, '0');
  return '${seconds ~/ 3600}:${two(seconds ~/ 60 % 60)}:${two(seconds % 60)}';
}

/// Says under the screen why a change was not made. In very large letters it scrolls, or it would not fit over the
/// sections' bar.
void tellUnderScreen(ScaffoldMessengerState messenger, String text) => messenger
  ..hideCurrentSnackBar()
  ..showSnackBar(
    SnackBar(
      duration: const Duration(seconds: 6),
      content: ConstrainedBox(
        constraints: BoxConstraints(
          maxHeight: MediaQuery.sizeOf(messenger.context).height * 0.25,
        ),
        child: SingleChildScrollView(child: Text(text)),
      ),
    ),
  );
