import 'dart:async';

import 'package:rizqim_api/rizqim_api.dart' show RefreshThrottle;
import 'package:rizqim_cashier/src/features/settings/cashier_prefs.dart';

/// M2 fix round 2: event reads are paced with a random spread; tests run without it (the pacing window still applies).
Future<void> testExecutable(FutureOr<void> Function() testMain) async {
  RefreshThrottle.defaultRandom = () => 0;
  // The papers are read back as text from the printer's bytes; the drawn ones have their own test (paper_look_test)
  CashierPrefs.printerLettersByDefault = true;
  await testMain();
}
