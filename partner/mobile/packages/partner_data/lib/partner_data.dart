/// The partner app's data layer (docs/PHASE8_PLAN.md section 7). No Flutter here: `dart test` runs it.
///
/// Wave H0-A is the frame: the alert shapes of sections 6.2 and 6.3, the receipt journal the Kotlin alert module
/// writes (and the field test's numbers computed from it), and the server behind ONE interface, [PartnerServer].
/// The server of H0 (rows H0-S0, H0-S1) did not exist when this was written: [FakePartnerServer] answers from the
/// plan's shapes, [HttpPartnerServer] makes the real calls. Orders, the store and the action queue come with H1-A1.
/// The public surface is exported from this file only.
library;

export 'src/alerts/alert_models.dart';
export 'src/alerts/field_test_stats.dart';
export 'src/alerts/receipt_journal.dart';
export 'src/alerts/time_fix.dart';
export 'src/server/fake_partner_server.dart';
export 'src/server/http_partner_server.dart';
export 'src/server/partner_server.dart';

/// The package's name.
const String partnerDataPackage = 'partner_data';
