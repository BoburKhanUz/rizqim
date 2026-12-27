import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/courier_platform.dart';
import 'package:rizqim_courier/src/platform/offer_readiness.dart';
import 'package:rizqim_courier/src/platform/push.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'support/harness.dart';

const MethodChannel _plugin = MethodChannel(
  'dexterous.com/flutter/local_notifications',
);
const MethodChannel _device = MethodChannel('uz.rizqim.courier/device');
const String _delivery = '019a2b3c-0000-7000-8000-000000000001';
const String _install = '019a2b3c-0000-7000-8000-0000000000aa';

/// The real [CourierPlatform.device] over the platform channels: what the app really sends to the plugin, to the
/// Kotlin code and to the server. The other tests use the fakes.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  final TestDefaultBinaryMessenger messenger =
      TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger;
  late Map<String, Map<Object?, Object?>> channels;
  late List<MethodCall> posted;
  late List<Map<Object?, Object?>> onScreen;

  setUp(() {
    debugDefaultTargetPlatformOverride = TargetPlatform.android;
    AndroidFlutterLocalNotificationsPlugin.registerWith();
    SharedPreferences.setMockInitialValues(<String, Object>{});
    channels = <String, Map<Object?, Object?>>{};
    posted = <MethodCall>[];
    onScreen = <Map<Object?, Object?>>[];
    messenger
      ..setMockMethodCallHandler(_plugin, (MethodCall call) async {
        final Object? a = call.arguments;
        switch (call.method) {
          case 'initialize':
            return true;
          case 'createNotificationChannel':
            channels[(a! as Map<Object?, Object?>)['id']! as String] =
                a as Map<Object?, Object?>;
            return null;
          case 'getNotificationChannels':
            // as the plugin's Java code answers: the light's colour is one number
            return <Map<Object?, Object?>>[
              for (final Map<Object?, Object?> c in channels.values)
                <Object?, Object?>{...c, 'ledColor': 0},
            ];
          case 'areNotificationsEnabled':
            return true;
          case 'getNotificationAppLaunchDetails':
            return null;
          case 'getActiveNotifications':
            return onScreen;
          case 'show' || 'cancel':
            posted.add(call);
            return null;
        }
        return null;
      })
      ..setMockMethodCallHandler(
        _device,
        (MethodCall call) async => switch (call.method) {
          'soundState' => <String, Object?>{
            'interruptionFilter': 1,
            'alarmVolume': 0,
            'alarmVolumeMax': 7,
          },
          'batteryExempt' => false,
          'notificationDialog' => true,
          _ => null,
        },
      );
  });
  tearDown(() {
    debugDefaultTargetPlatformOverride = null;
    messenger
      ..setMockMethodCallHandler(_plugin, null)
      ..setMockMethodCallHandler(_device, null);
  });

  test('start: both channels, the ring on the alarm stream; the check reads them back', () async {
    final CourierPlatform platform = CourierPlatform.device(
      Harness(language: AppLanguage.ru, push: FakePush()).services,
    );
    addTearDown(platform.dispose);
    await platform.start();
    expect(channels.keys, <String>['courier_offers_v1', 'orders']);
    final Map<Object?, Object?> offers = channels['courier_offers_v1']!;
    expect(offers['name'], 'Новые заказы');
    expect(offers['importance'], 4);
    expect(offers['playSound'], isTrue);
    expect(offers['enableVibration'], isTrue);
    expect(offers['sound'], 'courier_offer');
    // android.media.AudioAttributes.USAGE_ALARM
    expect(offers['audioAttributesUsage'], 4);
    expect(channels['orders']!['sound'], isNull);

    OfferReadiness readiness = await platform.offers.check();
    expect(readiness.notificationsEnabled, isTrue);
    expect(readiness.warnings, <OfferWarning>{OfferWarning.alarmVolumeZero});
    // the person lowered the channel in the settings
    channels['courier_offers_v1'] = <Object?, Object?>{
      ...offers,
      'importance': 2,
    };
    readiness = await platform.offers.check();
    expect(readiness.problems, <OfferProblem>[OfferProblem.channelQuiet]);
  });

  test('an offer in front: id 0, the delivery\'s tag, a time limit; cleared by the same id and tag', () async {
    final FakePush push = FakePush();
    final CourierPlatform platform = CourierPlatform.device(
      Harness(push: push, clock: () => DateTime.utc(2026, 12, 27, 9)).services,
    );
    addTearDown(platform.dispose);
    await platform.start();
    push.receive(
      const IncomingPush(
        data: <String, String>{
          'type': 'courier_tasks',
          'event': 'offer',
          'delivery_uuid': _delivery,
          'expires_at': '2026-12-27T09:01:00Z',
        },
        title: 'Yangi buyurtma',
        body: 'A-12, Chilonzor filiali',
        channelId: 'courier_offers_v1',
      ),
    );
    await pumpEventQueue();
    final Map<Object?, Object?> shown =
        posted.single.arguments! as Map<Object?, Object?>;
    final Map<Object?, Object?> details =
        shown['platformSpecifics']! as Map<Object?, Object?>;
    expect(shown['id'], 0);
    expect(shown['title'], 'Yangi buyurtma');
    expect(details['tag'], 'delivery-$_delivery');
    expect(details['channelId'], 'courier_offers_v1');
    expect(details['timeoutAfter'], 60000);

    onScreen.add(<Object?, Object?>{
      'id': 0,
      'tag': 'delivery-$_delivery',
      'channelId': 'courier_offers_v1',
    });
    posted.clear();
    await platform.push.clearDelivery(_delivery);
    expect(posted.single.method, 'cancel');
    expect(posted.single.arguments, <String, Object?>{
      'id': 0,
      'tag': 'delivery-$_delivery',
    });
  });

  test(
    'the token goes to PUT /v1/devices/{uuid}/push-token after the sign-in',
    () async {
      final Harness h = Harness(
        push: FakePush()..currentToken = 'install-token',
      );
      final List<String> sent = <String>[];
      h.services.client.dio.interceptors.insert(
        0,
        InterceptorsWrapper(
          onRequest: (RequestOptions o, RequestInterceptorHandler handler) {
            sent.add('${o.method} ${o.path} ${jsonEncode(o.data)}');
            handler.resolve(
              Response<Object?>(requestOptions: o, statusCode: 200),
            );
          },
        ),
      );
      final CourierPlatform platform = CourierPlatform.device(h.services);
      addTearDown(platform.dispose);
      await platform.start();
      expect(sent, isEmpty);
      final DateTime later = DateTime.now().add(const Duration(days: 1));
      await h.services.auth.signInUser(
        UserSession(
          accessToken: 'a',
          accessExpiresAt: later,
          refreshToken: 'r',
          refreshExpiresAt: later,
          deviceUuid: _install,
        ),
      );
      await pumpEventQueue();
      expect(sent, <String>[
        'PUT /v1/devices/$_install/push-token {"push_token":"install-token"}',
      ]);
      expect(platform.tokens.sent, isTrue);
    },
  );
}
