import 'dart:async';

import 'package:courier_data/courier_data.dart';
import 'package:courier_data/testing.dart';
import 'package:dio/dio.dart' show RequestOptions;
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_api/rizqim_api.dart' hide NamedRef;
import 'package:rizqim_courier/src/app.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/platform/courier_platform.dart';
import 'package:rizqim_courier/src/platform/fake_location_tracker.dart';
import 'package:rizqim_courier/src/platform/links.dart';
import 'package:rizqim_courier/src/platform/notifications.dart';
import 'package:rizqim_courier/src/platform/permission_flow.dart';
import 'package:rizqim_courier/src/platform/permissions.dart';
import 'package:rizqim_courier/src/platform/push.dart';
import 'package:rizqim_courier/src/services.dart';
import 'package:rizqim_courier/src/shell/session_controller.dart';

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
    final RizqimClient client = RizqimClient(
      baseUrl: 'http://test.invalid/api',
      store: MemoryKeyValueStore(),
      app: 'courier',
      appVersion: '0.1.0+1',
    );
    services = CourierServices(
      client: client,
      tracker: this.tracker,
      permissions: this.permissions,
      push: push,
      language: LanguageController(initial: language),
      clock: clock ?? DateTime.now,
      fieldTestUrl: fieldTestUrl,
      memory: MemoryKeyValueStore(),
      openStore: (String Function() deviceUuid) => CourierStore.open(
        api: CourierApi(client),
        storage: MemorySyncStorage(),
        deviceUuid: deviceUuid,
        timers: false,
      ),
    );
  }

  final FakeLocationTracker tracker;
  final FakePermissions permissions;
  late final CourierServices services;
}

const int sardor = 41;
const int botir = 42;

/// RIZQIM's own courier, without a store ([PhoneWorld.addRizqim]).
const int rizqim = 90;

/// `/v1/auth/phone/*` as the backend answers it.
class FakePhoneLogin {
  FakePhoneLogin(this.server);

  final FakeCourierServer server;

  /// The accounts of the number; one: signed in at once, several: 409 with a choice.
  List<int> accounts = <int>[sardor];
  String code = '123456';

  /// Answers in place of the routes (by the last part of the path) until removed.
  final Map<String, FakeResponse> answers = <String, FakeResponse>{};
  final List<Map<String, Object?>> sent = <Map<String, Object?>>[];
  int _devices = 0;
  final Map<int, Set<String>> _known = <int, Set<String>>{};

  static FakeResponse refusal(
    int status,
    String? reason, {
    String message = 'server text',
    Map<String, Object?> data = const <String, Object?>{},
    Map<String, String> headers = const <String, String>{},
  }) => FakeResponse(status, <String, Object?>{
    'success': false,
    'message': message,
    'data': <String, Object?>{'reason': ?reason, ...data},
  }, headers: headers);

  FakeResponse? call(RequestOptions o) {
    final String path = o.uri.path;
    if (path.endsWith('/push-token')) {
      return const FakeResponse(200, <String, Object?>{
        'success': true,
        'message': 'OK',
        'data': <String, Object?>{},
      });
    }
    if (!path.contains('/v1/auth/phone/')) return null;
    final String step = path.split('/').last;
    final Map<String, Object?> body = (o.data! as Map<Object?, Object?>)
        .cast<String, Object?>();
    sent.add(<String, Object?>{'step': step, ...body});
    final FakeResponse? given = answers[step];
    if (given != null) return given;
    switch (step) {
      case 'send-code':
        // the test server puts the code in its answer: the app must not show it
        return FakeResponse(200, <String, Object?>{
          'success': true,
          'message': 'OK',
          'data': <String, Object?>{'code': code},
        });
      case 'verify':
        if (body['code'] != code) return refusal(422, null);
        if (accounts.length == 1) return _signedIn(accounts.single, body);
        return refusal(
          409,
          'account_selection_required',
          data: <String, Object?>{
            'selection_token': 'pick-1',
            'selection_expires_in': 300,
            'accounts': <Object?>[
              for (final int id in accounts)
                if (server.couriers[id]!.fleet)
                  <String, Object?>{
                    'user_id': id,
                    'name': 'Sardor',
                    'role': 'fleet_courier',
                    'role_label': 'RIZQIM kuryeri',
                    'store': null,
                    'branch': null,
                  }
                else
                  <String, Object?>{
                    'user_id': id,
                    'name': 'Sardor',
                    'role': id == sardor ? 'courier' : 'cashier',
                    'role_label': id == sardor ? 'Kuryer' : 'Kassir',
                    'store': <String, Object?>{
                      'id': id,
                      'name': id == sardor ? 'Oqtepa Lavash' : 'Bellissimo',
                    },
                    'branch': <String, Object?>{'id': 3, 'name': 'Chilonzor'},
                  },
            ],
          },
        );
      case 'select-account':
        return _signedIn(body['user_id']! as int, body);
    }
    return null;
  }

  FakeResponse _signedIn(int id, Map<String, Object?> body) {
    if (server.couriers[id]!.blocked) return refusal(403, 'account_blocked');
    final Map<Object?, Object?> device =
        body['device']! as Map<Object?, Object?>;
    // The server names the device; sent back, the name counts only for the account it was given to
    final Object? sent = device['uuid'];
    final Set<String> known = _known[id] ??= <String>{};
    final String uuid = sent is String && known.contains(sent)
        ? sent
        : '7b6d1f1e-52a4-4d0e-9f0b-${(++_devices).toString().padLeft(12, '0')}';
    known.add(uuid);
    final UserSession s = server.session(id, deviceUuid: uuid);
    final bool fleet = server.couriers[id]!.fleet;
    return FakeResponse(200, <String, Object?>{
      'success': true,
      'message': 'OK',
      'data': <String, Object?>{
        'token': s.accessToken,
        'token_expires_at': s.accessExpiresAt.toIso8601String(),
        'refresh_token': s.refreshToken,
        'refresh_token_expires_at': s.refreshExpiresAt.toIso8601String(),
        'device': <String, Object?>{'uuid': uuid},
        'user': <String, Object?>{
          'id': id,
          'name': 'Sardor',
          'role': server.couriers[id]!.role,
          'branch_id': fleet ? null : 3,
        },
        'store': fleet
            ? null
            : <String, Object?>{'id': 7, 'name': 'Oqtepa Lavash'},
      },
    });
  }
}

/// Secure storage that can be locked ([failing]).
class PhoneKeys extends MemoryKeyValueStore {
  bool failing = false;

  @override
  Future<String?> read(String key) =>
      failing ? Future<String?>.error(StateError('locked')) : super.read(key);

  @override
  Future<void> write(String key, String value) => failing
      ? Future<void>.error(StateError('locked'))
      : super.write(key, value);
}

/// One phone with the whole app on it, the fake server behind it. What is on the phone ([disk], [secure]) outlives
/// the app's process: [boot] starts a new one.
class PhoneWorld {
  PhoneWorld({
    this.language = AppLanguage.uz,
    bool onboarded = true,
    this.timers = false,
  }) {
    server
      ..addCourier()
      ..addCourier(id: botir)
      ..onUnhandled = login.call;
    if (onboarded) permissionMemory.marks.add('seen');
    boot();
  }

  final AppLanguage language;

  /// The store asks by itself, as in the app; otherwise only when it is told to.
  final bool timers;
  final FakeCourierServer server = FakeCourierServer();
  late final FakePhoneLogin login = FakePhoneLogin(server);
  final MemorySyncStorage disk = MemorySyncStorage();
  final PhoneKeys secure = PhoneKeys();
  final MemoryPermissionMemory permissionMemory = MemoryPermissionMemory();
  final MemoryChoiceStore navigator = MemoryChoiceStore();

  late FakePush push;
  late FakeNotifications notifications;
  late FakePermissions permissions;
  late FakeLinkLauncher links;
  late CourierServices services;
  late CourierPlatform platform;
  final List<Object> errors = <Object>[];

  /// Opening the journal fails while this is set.
  Object? diskError;

  SessionController get session => services.session;
  CourierStore get store => session.store!;

  /// The app's process starts (nothing is shown or read yet).
  void boot() {
    final RizqimClient client = server.client(
      store: secure,
      clock: () => server.now,
    );
    push = FakePush();
    permissions = FakePermissions();
    links = FakeLinkLauncher(schemes: <String>{'tel', 'geo', 'https'});
    notifications = FakeNotifications()
      ..channels[CourierPlatform.offersChannelId] = const ChannelState(
        importance: 4,
        hasSound: true,
      );
    services = CourierServices(
      client: client,
      tracker: FakeLocationTracker(),
      permissions: permissions,
      push: push,
      language: LanguageController(initial: language),
      clock: () => server.now,
      launcher: links,
      memory: secure,
      openStore: (String Function() deviceUuid) async {
        final Object? error = diskError;
        if (error != null) throw error;
        return CourierStore.open(
          api: CourierApi(client),
          storage: disk,
          deviceUuid: deviceUuid,
          clock: () => server.now,
          timers: timers,
          wait: (Duration _) async {},
        );
      },
      onError: (Object error, StackTrace? _) => errors.add(error),
    );
    platform = CourierPlatform.fake(
      permissions: permissions,
      notifications: notifications,
      push: push,
      launcher: links,
      memory: permissionMemory,
      navigatorStore: navigator,
      clock: () => server.now,
    );
  }

  Widget app({ThemeMode themeMode = ThemeMode.light}) => PlatformScope(
    platform: platform,
    child: CourierApp(services: services, themeMode: themeMode),
  );

  /// The process is killed: what it had in memory is gone.
  Future<void> kill() async {
    await session.store?.dispose();
    session.dispose();
  }

  /// A kept token of [courier] with nothing read yet, as after a sign-in.
  Future<void> giveToken([int courier = sardor]) =>
      services.auth.signInUser(server.session(courier));

  /// RIZQIM's own courier is one of the people the server knows.
  void addRizqim({bool approved = true, bool shift = true}) {
    server.addFleetCourier(id: rizqim, approved: approved);
    if (shift) openShift(rizqim);
  }

  /// Signs [courier] in the way the login screen ends.
  Future<void> signIn([int courier = sardor, String? deviceUuid]) async {
    await session.signedIn(
      deviceUuid == null
          ? server.session(courier)
          : server.session(courier, deviceUuid: deviceUuid),
    );
    await idle();
  }

  /// The shift of [courier] is open on [device] (default: the phone of [FakeCourierServer.session]).
  void openShift([
    int courier = sardor,
    String device = '7b6d1f1e-52a4-4d0e-9f0b-3f5d7c9e1a01',
  ]) {
    server.couriers[courier]!
      ..shift = server.newShift()
      ..shiftDevice = device;
  }

  Future<void> idle() async {
    for (var quiet = 0; quiet < 4;) {
      await Future<void>.delayed(Duration.zero);
      final CourierStore? s = session.store;
      quiet = s != null && (s.refresher.running || s.sending) ? 0 : quiet + 1;
    }
  }

  /// Everything that is written on the phone outside the secure store, by document.
  Future<Map<String, String>> documents() async => <String, String>{
    for (final String key in await disk.docKeys())
      key: await disk.readDoc(key) ?? '',
  };

  int count(String path) => server.requests
      .where((RequestOptions o) => o.uri.path.endsWith(path))
      .length;
}

/// Pumps the whole app of [w] on a screen of [size] and lets it settle.
Future<void> pumpApp(
  WidgetTester tester,
  PhoneWorld w, {
  Size size = const Size(412, 860),
  double textScale = 1,
  ThemeMode themeMode = ThemeMode.light,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  tester.platformDispatcher.textScaleFactorTestValue = textScale;
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
  await w.services.auth.restore();
  await w.platform.start();
  await tester.pumpWidget(w.app(themeMode: themeMode));
  await settle(tester);
}

/// Requests and documents of the fakes, then the animations. Not `pumpAndSettle`: a spinner never settles.
Future<void> settle(WidgetTester tester) async {
  for (int i = 0; i < 12; i++) {
    await tester.pump(const Duration(milliseconds: 60));
  }
}

Future<void> tapKey(WidgetTester tester, String key) async {
  await tester.ensureVisible(find.byKey(Key(key)));
  await tester.pump();
  await tester.tap(find.byKey(Key(key)));
  await settle(tester);
}

/// The app leaves the screen. Not awaited: cancelling a subscription ends outside the fake time of a widget test.
Future<void> closeApp(WidgetTester tester, PhoneWorld w) async {
  await tester.pumpWidget(const SizedBox());
  unawaited(w.kill());
  await tester.pump();
}
