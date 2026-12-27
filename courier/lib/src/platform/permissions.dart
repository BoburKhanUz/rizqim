import 'package:permission_handler/permission_handler.dart' as ph;

/// What the system says about one permission.
enum PermissionState {
  granted,

  /// Not granted; the system dialog can still be shown.
  denied,

  /// Refused for good (or restricted): only the app's settings page changes it.
  blocked,
}

/// The permissions the courier app asks for (docs/PHASE7_PLAN.md section 4): precise location **while the app is in
/// use** and notifications. Background location is never asked. The explanation screen comes before each system
/// dialog (wave K1-A4; the field test screen has its own short one).
abstract class AppPermissions {
  Future<PermissionState> location();
  Future<PermissionState> requestLocation();
  Future<PermissionState> notifications();
  Future<PermissionState> requestNotifications();

  /// The app's page in the system settings (for a blocked permission).
  Future<bool> openSettings();
}

/// [AppPermissions] with `permission_handler`.
class DevicePermissions implements AppPermissions {
  const DevicePermissions();

  @override
  Future<PermissionState> location() async =>
      _state(await ph.Permission.locationWhenInUse.status);

  @override
  Future<PermissionState> requestLocation() async =>
      _state(await ph.Permission.locationWhenInUse.request());

  @override
  Future<PermissionState> notifications() async =>
      _state(await ph.Permission.notification.status);

  @override
  Future<PermissionState> requestNotifications() async =>
      _state(await ph.Permission.notification.request());

  @override
  Future<bool> openSettings() => ph.openAppSettings();

  static PermissionState _state(ph.PermissionStatus status) {
    if (status.isGranted || status.isLimited || status.isProvisional) {
      return PermissionState.granted;
    }
    if (status.isPermanentlyDenied || status.isRestricted) {
      return PermissionState.blocked;
    }
    return PermissionState.denied;
  }
}

/// [AppPermissions] for tests: the states are set by the test, the requests are counted.
class FakePermissions implements AppPermissions {
  FakePermissions({
    this.locationState = PermissionState.granted,
    this.notificationState = PermissionState.granted,
    PermissionState? locationAfterRequest,
    PermissionState? notificationsAfterRequest,
  }) : locationAfterRequest = locationAfterRequest ?? locationState,
       notificationsAfterRequest =
           notificationsAfterRequest ?? notificationState;

  PermissionState locationState;
  PermissionState notificationState;

  /// What the system dialog ends with.
  PermissionState locationAfterRequest;
  PermissionState notificationsAfterRequest;

  int locationRequests = 0;
  int notificationRequests = 0;
  int settingsOpened = 0;

  @override
  Future<PermissionState> location() async => locationState;

  @override
  Future<PermissionState> requestLocation() async {
    locationRequests++;
    return locationState = locationAfterRequest;
  }

  @override
  Future<PermissionState> notifications() async => notificationState;

  @override
  Future<PermissionState> requestNotifications() async {
    notificationRequests++;
    return notificationState = notificationsAfterRequest;
  }

  @override
  Future<bool> openSettings() async {
    settingsOpened++;
    return true;
  }
}
