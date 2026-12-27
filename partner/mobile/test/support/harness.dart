import 'dart:async';

import 'package:partner_data/partner_data.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/platform/alert_platform.dart';
import 'package:rizqim_partner/src/platform/fake_alert_platform.dart';
import 'package:rizqim_partner/src/platform/push.dart';
import 'package:rizqim_partner/src/services.dart';

/// Push that is on and has a token, with no Firebase.
class FakePush implements PushService {
  FakePush({this.value = 'fcm-token-0123456789-abcdefghij'});

  String? value;
  final StreamController<String> changes = StreamController<String>.broadcast();

  @override
  bool get enabled => true;

  @override
  Future<void> start() async {}

  @override
  Future<String?> token() async => value;

  @override
  Stream<String> get tokenChanges => changes.stream;
}

/// A phone whose alarm would ring: notifications on, the alarm channel as the app made it.
const AlertStatus healthyPhone = AlertStatus(
  known: true,
  notificationsEnabled: true,
  interruptionFilter: 1,
  alarm: AlertChannelState(
    exists: true,
    importance: 4,
    sound: true,
    ownSound: true,
    vibration: true,
  ),
  plain: AlertChannelState(
    exists: true,
    importance: 4,
    sound: true,
    ownSound: true,
  ),
  service: AlertChannelState(exists: true, importance: 4),
  info: AlertChannelState(exists: true, importance: 2),
  alarmVolume: 5,
  alarmVolumeMax: 7,
  manufacturer: 'Xiaomi',
  model: '2201117TG',
  sdk: 34,
  release: '14',
  fieldTest: true,
);

/// The app's services with fakes: no platform channel, no network, no Firebase.
class Harness {
  Harness({
    FakePartnerServer? server,
    FakeAlertPlatform? alerts,
    PushService push = const DisabledPush(),
    AppLanguage language = AppLanguage.uz,
    DateTime Function()? clock,
    bool fieldTest = true,
  }) : server = server ?? FakePartnerServer(clock: clock),
       alerts =
           alerts ??
           FakeAlertPlatform(
             status: healthyPhone.copyWith(fieldTest: fieldTest),
           ) {
    services = PartnerServices(
      server: this.server,
      alerts: this.alerts,
      push: push,
      language: LanguageController(initial: language),
      clock: clock ?? DateTime.now,
      buildName: fieldTest ? '0.1.0+1 · field-test · 1a2b3c4' : '0.1.0+1',
      fieldTest: fieldTest,
      serverName: 'fake',
    );
  }

  final FakePartnerServer server;
  final FakeAlertPlatform alerts;
  late final PartnerServices services;
}

/// A line of the Kotlin receipt journal.
String receiptLine({
  int at = 1800000000000,
  int? sinceBoot,
  String boot = '7',
  String sentAt = '',
  String event = 'ring',
  String id = '41',
  int seq = 1,
  String outcome = 'rang',
  int shown = 1,
  String priority = 'high',
  int dnd = 0,
  int flutter = 0,
  String source = 'fcm',
}) =>
    // the phone of FakeAlertPlatform.phoneClock: started an hour before 1800000000000 of its own wall clock
    'R;$at;${sinceBoot ?? at - 1800000000000 + 3600000};$boot;$event;$id;$seq;'
    '$outcome;$shown;${outcome == 'rang' ? 1 : 0};$priority;high;$dnd;0;alarm;'
    '0;$flutter;$sentAt;$source;.\n';
