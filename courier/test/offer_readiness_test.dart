import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/platform/device_settings.dart';
import 'package:rizqim_courier/src/platform/notifications.dart';
import 'package:rizqim_courier/src/platform/offer_readiness.dart';

/// "Can an offer be heard on this phone": what the shift screen asks before `POST /courier/shift/start`
/// (docs/PHASE7_PLAN.md section 4 "Ruxsatlar", fixture courier.shift_start.422.notifications_required).
void main() {
  const String offers = 'offers_test_v1';

  FakeNotifications ready() =>
      FakeNotifications()
        ..channels[offers] = const ChannelState(importance: 4, hasSound: true);

  OfferGate gate(
    FakeNotifications n, {
    FakeDeviceSettings? device,
    bool push = true,
  }) => OfferGate(
    notifications: n,
    device: device ?? FakeDeviceSettings(),
    channelId: offers,
    pushEnabled: () => push,
  );

  test(
    'all well: enabled, no problem, a shift may start in offer mode',
    () async {
      final OfferReadiness r = await gate(ready()).check();
      expect(r.notificationsEnabled, isTrue);
      expect(r.problems, isEmpty);
      expect(r.warnings, isEmpty);
      expect(
        shiftStartVerdict(offerMode: 'offer', readiness: r),
        ShiftStartVerdict.allow,
      );
    },
  );

  test('app notifications off', () async {
    final OfferReadiness r = await gate(ready()..appEnabled = false).check();
    expect(r.notificationsEnabled, isFalse);
    expect(r.problems, <OfferProblem>[OfferProblem.notificationsOff]);
    expect(
      shiftStartVerdict(offerMode: 'offer', readiness: r),
      ShiftStartVerdict.refuse,
    );
    expect(
      shiftStartVerdict(offerMode: 'assign', readiness: r),
      ShiftStartVerdict.warn,
    );
  });

  test(
    'the offers channel switched off, lowered, or without its sound',
    () async {
      for (final (ChannelState state, OfferProblem problem)
          in <(ChannelState, OfferProblem)>[
            (
              const ChannelState(importance: 0, hasSound: true),
              OfferProblem.channelOff,
            ),
            (
              const ChannelState(importance: 2, hasSound: true),
              OfferProblem.channelQuiet,
            ),
            (
              const ChannelState(importance: 1, hasSound: true),
              OfferProblem.channelQuiet,
            ),
            (
              const ChannelState(importance: 4, hasSound: false),
              OfferProblem.channelSilent,
            ),
          ]) {
        final FakeNotifications n = FakeNotifications()
          ..channels[offers] = state;
        final OfferReadiness r = await gate(n).check();
        expect(r.problems, <OfferProblem>[problem], reason: '$problem');
        expect(r.notificationsEnabled, isFalse);
        expect(
          shiftStartVerdict(offerMode: 'offer', readiness: r),
          ShiftStartVerdict.refuse,
        );
      }
      // default importance still makes a sound: enough
      final FakeNotifications n = FakeNotifications()
        ..channels[offers] = const ChannelState(importance: 3, hasSound: true);
      expect((await gate(n).check()).notificationsEnabled, isTrue);
    },
  );

  test('asked before the start created the channels: created and read again, never a dead end', () async {
    final FakeNotifications n = FakeNotifications();
    int created = 0;
    final OfferGate g = OfferGate(
      notifications: n,
      device: FakeDeviceSettings(),
      channelId: offers,
      pushEnabled: () => true,
      createChannels: () async {
        created++;
        n.channels[offers] = const ChannelState(importance: 4, hasSound: true);
      },
    );
    expect((await g.check()).notificationsEnabled, isTrue);
    expect(created, 1);
    expect((await g.check()).notificationsEnabled, isTrue);
    expect(created, 1, reason: 'only a missing channel is created');
  });

  test('the channel does not exist and cannot be created: not ready', () async {
    final OfferReadiness r = await gate(FakeNotifications()).check();
    expect(r.problems, <OfferProblem>[OfferProblem.channelMissing]);
    expect(r.notificationsEnabled, isFalse);
  });

  test(
    'Do Not Disturb, alarm volume at zero, push off: warnings, never a refusal',
    () async {
      final OfferReadiness r = await gate(
        ready(),
        device: FakeDeviceSettings(
          sound: const SoundState(
            interruptionFilter: 3,
            alarmVolume: 0,
            alarmVolumeMax: 7,
          ),
        ),
        push: false,
      ).check();
      expect(r.notificationsEnabled, isTrue);
      expect(r.problems, isEmpty);
      expect(r.warnings, <OfferWarning>{
        OfferWarning.doNotDisturb,
        OfferWarning.alarmVolumeZero,
        OfferWarning.pushOff,
      });
      expect(
        shiftStartVerdict(offerMode: 'offer', readiness: r),
        ShiftStartVerdict.warn,
      );
      // the ALARMS filter lets an alarm-usage channel through
      final OfferReadiness alarms = await gate(
        ready(),
        device: FakeDeviceSettings(
          sound: const SoundState(interruptionFilter: 4),
        ),
      ).check();
      expect(alarms.warnings, isEmpty);
    },
  );

  test(
    'a phone that cannot be read: unknown, sent as null, never refused',
    () async {
      final OfferReadiness r = await gate(ready()..fail = true).check();
      expect(r.notificationsEnabled, isNull);
      expect(r.problems, isEmpty);
      expect(
        shiftStartVerdict(offerMode: 'offer', readiness: r),
        ShiftStartVerdict.allow,
      );
      expect(
        r.toRequestField(),
        isEmpty,
        reason: 'left out of the request: unknown is not refused',
      );
      expect((await gate(ready()).check()).toRequestField(), <String, Object?>{
        'notifications_enabled': true,
      });
    },
  );

  test(
    'each problem has a way out: the channel page or the app page',
    () async {
      final FakeDeviceSettings d = FakeDeviceSettings();
      final OfferGate g = gate(ready(), device: d);
      await g.openFix(OfferProblem.channelQuiet);
      expect(d.lastChannelOpened, offers);
      await g.openFix(OfferProblem.notificationsOff);
      expect(d.lastChannelOpened, isNull);
      expect(d.notificationSettingsOpened, 2);
    },
  );
}
