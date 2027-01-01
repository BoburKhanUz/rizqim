/// The partner app's data layer (docs/PHASE8_PLAN.md section 7). No Flutter here: `dart test` runs it.
///
/// [PartnerData] is the way in; the README shows every part with an example. The frame of H0 is still here for the
/// field test: [PartnerServer] with [HttpPartnerServer] and [DemoPartnerServer], the receipt journal and its numbers.
/// The public surface is exported from this file only; `testing.dart` has the fake server.
library;

// What the screens meet of the shared packages
export 'package:rizqim_api/rizqim_api.dart'
    show AccountSelectionRequiredException, InvalidPhoneException, PhoneAccount;
export 'package:rizqim_core/rizqim_core.dart' show OrderStatus, OrderType;

export 'src/alerts/alert_models.dart';
export 'src/alerts/field_test_stats.dart';
export 'src/alerts/receipt_journal.dart';
export 'src/alerts/time_fix.dart';
export 'src/api/partner_exception.dart';
export 'src/clock/server_clock.dart';
export 'src/live/partner_live.dart';
export 'src/models/bootstrap.dart';
export 'src/models/branch.dart';
export 'src/models/day_story.dart';
export 'src/models/enums.dart';
export 'src/models/order.dart';
export 'src/models/phone.dart';
export 'src/models/stop_list.dart';
export 'src/models/sms_settings.dart';
export 'src/models/stock_import.dart';
export 'src/models/today.dart';
export 'src/partner_data.dart';
export 'src/refresh/partner_refresher.dart' show RefreshPlan;
export 'src/repository/accept_run.dart';
export 'src/repository/alarm_store.dart' show AlarmClosed;
export 'src/repository/alarms_repository.dart';
export 'src/repository/branches_repository.dart';
export 'src/repository/orders_repository.dart';
export 'src/repository/session_repository.dart';
export 'src/repository/settings_repositories.dart';
export 'src/repository/stock_photo_repository.dart';
export 'src/repository/stop_list_repository.dart';
export 'src/repository/sms_settings_repository.dart';
export 'src/repository/today_repository.dart';
export 'src/server/demo_partner_server.dart';
export 'src/server/http_partner_server.dart';
export 'src/server/partner_server.dart';
export 'src/stock/decimals.dart';
export 'src/stock/stock_check.dart';
export 'src/stock/stock_desk.dart';

/// The package's name.
const String partnerDataPackage = 'partner_data';
