import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/platform/device_settings.dart';
import 'package:rizqim_courier/src/platform/permission_flow.dart';
import 'package:rizqim_courier/src/platform/permissions.dart';

/// Every state of every permission, with a fake platform (docs/PHASE7_PLAN.md, K1-A4 row).
void main() {
  PermissionFlow flow(
    FakePermissions permissions,
    FakeDeviceSettings device, [
    PermissionMemory? memory,
  ]) => PermissionFlow(
    permissions: permissions,
    device: device,
    memory: memory ?? MemoryPermissionMemory(),
  );

  group('notifications', () {
    test('not asked: the dialog can be shown, nothing was asked yet', () async {
      final FakePermissions p = FakePermissions(
        notificationState: PermissionState.denied,
      );
      final PermissionFlow f = flow(p, FakeDeviceSettings());
      await f.refresh();
      expect(f.phase(PermissionKind.notifications), PermissionPhase.notAsked);
      expect(f.action(PermissionKind.notifications), PermissionAction.ask);
      expect(p.notificationRequests, 0, reason: 'a refresh never asks');
    });

    test('granted by the dialog', () async {
      final FakePermissions p = FakePermissions(
        notificationState: PermissionState.denied,
        notificationsAfterRequest: PermissionState.granted,
      );
      final PermissionFlow f = flow(p, FakeDeviceSettings());
      await f.refresh();
      await f.act(PermissionKind.notifications);
      expect(p.notificationRequests, 1);
      expect(f.phase(PermissionKind.notifications), PermissionPhase.granted);
      expect(f.action(PermissionKind.notifications), PermissionAction.none);
    });

    test('refused once: can be asked again', () async {
      final FakePermissions p = FakePermissions(
        notificationState: PermissionState.denied,
      );
      final PermissionFlow f = flow(p, FakeDeviceSettings());
      await f.refresh();
      await f.act(PermissionKind.notifications);
      expect(f.phase(PermissionKind.notifications), PermissionPhase.refused);
      expect(f.action(PermissionKind.notifications), PermissionAction.ask);
    });

    test(
      'refused for good: only the settings page is left, and it opens',
      () async {
        final FakePermissions p = FakePermissions(
          notificationState: PermissionState.denied,
          notificationsAfterRequest: PermissionState.blocked,
        );
        final FakeDeviceSettings d = FakeDeviceSettings();
        final PermissionFlow f = flow(p, d);
        await f.refresh();
        await f.act(PermissionKind.notifications);
        expect(f.phase(PermissionKind.notifications), PermissionPhase.blocked);
        expect(
          f.action(PermissionKind.notifications),
          PermissionAction.settings,
        );
        await f.act(PermissionKind.notifications);
        expect(
          p.notificationRequests,
          1,
          reason: 'no dialog the system would not show',
        );
        expect(d.notificationSettingsOpened, 1);
        // the courier switched it on there and came back
        p.notificationState = PermissionState.granted;
        await f.refresh();
        expect(f.phase(PermissionKind.notifications), PermissionPhase.granted);
      },
    );

    test(
      'taken back later: said as such, in a new run of the app too',
      () async {
        final MemoryPermissionMemory memory = MemoryPermissionMemory();
        final FakePermissions p = FakePermissions();
        final PermissionFlow first = flow(p, FakeDeviceSettings(), memory);
        await first.refresh();
        expect(
          first.phase(PermissionKind.notifications),
          PermissionPhase.granted,
        );

        p.notificationState = PermissionState.blocked;
        final PermissionFlow second = flow(p, FakeDeviceSettings(), memory);
        await second.refresh();
        expect(
          second.phase(PermissionKind.notifications),
          PermissionPhase.revoked,
        );
        expect(
          second.action(PermissionKind.notifications),
          PermissionAction.settings,
        );
        expect(second.lost, <PermissionKind>[PermissionKind.notifications]);

        // taken back but the dialog is still possible (Android resets the permissions of an unused app)
        p.notificationState = PermissionState.denied;
        p.notificationsAfterRequest = PermissionState.granted;
        await second.refresh();
        expect(
          second.phase(PermissionKind.notifications),
          PermissionPhase.revoked,
        );
        expect(
          second.action(PermissionKind.notifications),
          PermissionAction.ask,
        );
        await second.act(PermissionKind.notifications);
        expect(
          second.phase(PermissionKind.notifications),
          PermissionPhase.granted,
        );
        expect(second.lost, isEmpty);
      },
    );
  });

  group('location', () {
    test('not asked, refused, refused for good, granted', () async {
      final FakePermissions p = FakePermissions(
        locationState: PermissionState.denied,
      );
      final PermissionFlow f = flow(p, FakeDeviceSettings());
      await f.refresh();
      expect(f.phase(PermissionKind.location), PermissionPhase.notAsked);
      await f.act(PermissionKind.location);
      expect(f.phase(PermissionKind.location), PermissionPhase.refused);
      p.locationAfterRequest = PermissionState.blocked;
      await f.act(PermissionKind.location);
      expect(f.phase(PermissionKind.location), PermissionPhase.blocked);
      expect(p.locationRequests, 2);
      await f.act(PermissionKind.location);
      expect(p.locationRequests, 2);
      expect(p.settingsOpened, 1);
      p.locationState = PermissionState.granted;
      await f.refresh();
      expect(f.phase(PermissionKind.location), PermissionPhase.granted);
    });

    test(
      'approximate only: asked once more for precise, then the settings',
      () async {
        final FakePermissions p = FakePermissions();
        final FakeDeviceSettings d = FakeDeviceSettings(approximate: true);
        final PermissionFlow f = flow(p, d);
        await f.refresh();
        expect(f.phase(PermissionKind.location), PermissionPhase.approximate);
        expect(f.action(PermissionKind.location), PermissionAction.ask);
        await f.act(PermissionKind.location);
        expect(p.locationRequests, 1);
        expect(f.phase(PermissionKind.location), PermissionPhase.approximate);
        expect(f.action(PermissionKind.location), PermissionAction.settings);
        d.approximate = false;
        await f.refresh();
        expect(f.phase(PermissionKind.location), PermissionPhase.granted);
      },
    );

    test('taken back later', () async {
      final MemoryPermissionMemory memory = MemoryPermissionMemory();
      final FakePermissions p = FakePermissions();
      await flow(p, FakeDeviceSettings(), memory).refresh();
      p.locationState = PermissionState.denied;
      final PermissionFlow f = flow(p, FakeDeviceSettings(), memory);
      await f.refresh();
      expect(f.phase(PermissionKind.location), PermissionPhase.revoked);
    });
  });

  group('battery', () {
    test('not asked, still optimised after the settings page, unrestricted, taken back', () async {
      final FakeDeviceSettings d = FakeDeviceSettings(
        batteryUnrestricted: false,
      );
      final MemoryPermissionMemory memory = MemoryPermissionMemory();
      final PermissionFlow f = flow(FakePermissions(), d, memory);
      await f.refresh();
      expect(f.phase(PermissionKind.battery), PermissionPhase.notAsked);
      expect(f.action(PermissionKind.battery), PermissionAction.settings);
      await f.act(PermissionKind.battery);
      expect(d.batterySettingsOpened, 1);
      await f.refresh();
      expect(f.phase(PermissionKind.battery), PermissionPhase.refused);
      d.batteryUnrestricted = true;
      await f.refresh();
      expect(f.phase(PermissionKind.battery), PermissionPhase.granted);
      d.batteryUnrestricted = false;
      final PermissionFlow later = flow(FakePermissions(), d, memory);
      await later.refresh();
      expect(later.phase(PermissionKind.battery), PermissionPhase.revoked);
      // never "refused for good": the system page can always be opened
      expect(later.action(PermissionKind.battery), PermissionAction.settings);
    });

    test(
      'a phone that cannot say: treated as fine, never a dead end',
      () async {
        final PermissionFlow f = flow(
          FakePermissions(),
          FakeDeviceSettings(batteryUnrestricted: null),
        );
        await f.refresh();
        expect(f.phase(PermissionKind.battery), PermissionPhase.granted);
      },
    );
  });

  // permission_handler 14 on Android, read from its source (PLATFORM_NOTES.md, "Permissions"): a status check never
  // says "refused for good", "approximate only" reads as "denied", a request that got the approximate one answers
  // "granted", and below Android 13 there is no notification dialog at all.
  group('as the plugin really answers', () {
    test('refused for good stays so after the status is read again, in a new run too', () async {
      for (final PermissionKind kind in <PermissionKind>[
        PermissionKind.notifications,
        PermissionKind.location,
      ]) {
        final MemoryPermissionMemory memory = MemoryPermissionMemory();
        final _Plugin p = _Plugin()..forGood = true;
        final FakeDeviceSettings d = FakeDeviceSettings();
        final PermissionFlow f = flow(p, d, memory);
        await f.refresh();
        expect(f.action(kind), PermissionAction.ask);
        await f.act(kind);
        // the dialog (or its absence) pauses and resumes the app: the state is read again at once
        await f.refresh();
        expect(f.phase(kind), PermissionPhase.blocked, reason: '$kind');
        expect(f.action(kind), PermissionAction.settings, reason: '$kind');

        final PermissionFlow later = flow(p, d, memory);
        await later.refresh();
        expect(later.phase(kind), PermissionPhase.blocked, reason: '$kind');
        expect(p.requests, 1, reason: 'no request that shows nothing');

        // switched on in the settings, then taken back: the old refusal is forgotten, the dialog is tried again
        p.granted = true;
        await later.refresh();
        expect(later.phase(kind), PermissionPhase.granted, reason: '$kind');
        p.granted = false;
        await later.refresh();
        expect(later.phase(kind), PermissionPhase.revoked, reason: '$kind');
        expect(later.action(kind), PermissionAction.ask, reason: '$kind');
        await later.act(kind);
        await later.refresh();
        expect(later.action(kind), PermissionAction.settings);
      }
    });

    test(
      'approximate location reads as approximate, not as refused or taken back',
      () async {
        final _Plugin p = _Plugin();
        final FakeDeviceSettings d = FakeDeviceSettings();
        final PermissionFlow f = flow(p, d);
        await f.refresh();
        expect(f.phase(PermissionKind.location), PermissionPhase.notAsked);
        // the person picks "approximate" in the dialog: the request says granted, the status says denied
        d.approximate = true;
        p.answerGranted = true;
        await f.act(PermissionKind.location);
        expect(f.phase(PermissionKind.location), PermissionPhase.approximate);
        await f.refresh();
        expect(f.phase(PermissionKind.location), PermissionPhase.approximate);
        expect(f.lost, isEmpty, reason: 'precise was never granted');
        expect(f.action(PermissionKind.location), PermissionAction.ask);
        await f.act(PermissionKind.location);
        await f.refresh();
        expect(f.phase(PermissionKind.location), PermissionPhase.approximate);
        expect(f.action(PermissionKind.location), PermissionAction.settings);
      },
    );

    test('precise lowered to approximate later counts as lost', () async {
      final _Plugin p = _Plugin()..granted = true;
      final FakeDeviceSettings d = FakeDeviceSettings();
      final PermissionFlow f = flow(p, d);
      await f.refresh();
      p.granted = false;
      d.approximate = true;
      await f.refresh();
      expect(f.phase(PermissionKind.location), PermissionPhase.approximate);
      expect(f.lost, <PermissionKind>[
        PermissionKind.notifications,
        PermissionKind.location,
      ]);
    });

    test('Android 8-12, notifications off: there is no dialog, the button opens the settings', () async {
      final _Plugin p = _Plugin();
      final FakeDeviceSettings d = FakeDeviceSettings(
        notificationDialog: false,
      );
      final PermissionFlow f = flow(p, d);
      await f.refresh();
      expect(f.action(PermissionKind.notifications), PermissionAction.settings);
      await f.act(PermissionKind.notifications);
      expect(p.requests, 0);
      expect(d.notificationSettingsOpened, 1);
      await f.refresh();
      expect(f.phase(PermissionKind.notifications), PermissionPhase.blocked);
    });
  });

  test('the explanation screens were seen: remembered; a lost permission brings them back', () async {
    final MemoryPermissionMemory memory = MemoryPermissionMemory();
    final FakePermissions p = FakePermissions();
    final PermissionFlow f = flow(p, FakeDeviceSettings(), memory);
    await f.refresh();
    expect(f.shouldShow, isTrue);
    await f.markSeen();
    final PermissionFlow next = flow(p, FakeDeviceSettings(), memory);
    await next.refresh();
    expect(next.shouldShow, isFalse);
    p.locationState = PermissionState.denied;
    await next.refresh();
    expect(next.shouldShow, isTrue);
    // shown once for one loss, not at every start; a second loss counts again
    await next.markSeen();
    final PermissionFlow third = flow(p, FakeDeviceSettings(), memory);
    await third.refresh();
    expect(third.shouldShow, isFalse);
    p.locationState = PermissionState.granted;
    await third.refresh();
    p.locationState = PermissionState.denied;
    await third.refresh();
    expect(third.shouldShow, isTrue);
  });

  test(
    'a platform that throws leaves the last known state and does not throw',
    () async {
      final PermissionFlow f = PermissionFlow(
        permissions: _Throwing(),
        device: FakeDeviceSettings(),
        memory: MemoryPermissionMemory(),
      );
      await f.refresh();
      await f.act(PermissionKind.location);
      expect(f.phase(PermissionKind.location), PermissionPhase.notAsked);
    },
  );
}

/// Answers as permission_handler does on Android: a status is granted or denied, never blocked.
class _Plugin extends FakePermissions {
  bool granted = false;

  /// The request finds the permission refused for good (no dialog is shown).
  bool forGood = false;

  /// The request answers "granted" (also when only the approximate location was given).
  bool answerGranted = false;
  int requests = 0;

  PermissionState get _status =>
      granted ? PermissionState.granted : PermissionState.denied;

  PermissionState _request() {
    requests++;
    if (granted || answerGranted) return PermissionState.granted;
    return forGood ? PermissionState.blocked : PermissionState.denied;
  }

  @override
  Future<PermissionState> location() async => _status;
  @override
  Future<PermissionState> notifications() async => _status;
  @override
  Future<PermissionState> requestLocation() async => _request();
  @override
  Future<PermissionState> requestNotifications() async => _request();
}

class _Throwing implements AppPermissions {
  @override
  Future<PermissionState> location() => throw StateError('x');
  @override
  Future<PermissionState> notifications() => throw StateError('x');
  @override
  Future<bool> openSettings() => throw StateError('x');
  @override
  Future<PermissionState> requestLocation() => throw StateError('x');
  @override
  Future<PermissionState> requestNotifications() => throw StateError('x');
}
