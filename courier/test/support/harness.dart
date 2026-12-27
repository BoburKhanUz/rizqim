import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/fake_location_tracker.dart';
import 'package:rizqim_courier/src/platform/permissions.dart';
import 'package:rizqim_courier/src/platform/push.dart';
import 'package:rizqim_courier/src/services.dart';

/// The app's services with fakes: no platform channel, no network, push off.
class Harness {
  Harness({
    FakeLocationTracker? tracker,
    FakePermissions? permissions,
    PushService push = const DisabledPush(),
    AppLanguage language = AppLanguage.uz,
    DateTime Function()? clock,
    String fieldTestUrl = 'https://health.test.invalid/v1/health',
  }) : tracker = tracker ?? FakeLocationTracker(),
       permissions = permissions ?? FakePermissions() {
    services = CourierServices(
      client: RizqimClient(
        baseUrl: 'http://test.invalid/api',
        store: MemoryKeyValueStore(),
        app: 'courier',
        appVersion: '0.1.0+1',
      ),
      tracker: this.tracker,
      permissions: this.permissions,
      push: push,
      language: LanguageController(initial: language),
      clock: clock ?? DateTime.now,
      fieldTestUrl: fieldTestUrl,
    );
  }

  final FakeLocationTracker tracker;
  final FakePermissions permissions;
  late final CourierServices services;
}
