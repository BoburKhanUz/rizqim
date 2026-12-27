import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:rizqim_api/rizqim_api.dart';

import '../features/onboarding/l10n.dart';
import '../l10n/l10n.dart';
import '../services.dart';
import 'device_settings.dart';
import 'links.dart';
import 'notifications.dart';
import 'offer_readiness.dart';
import 'permission_flow.dart';
import 'permissions.dart';
import 'private_screen.dart';
import 'push.dart';
import 'push_center.dart';
import 'token_sync.dart';

/// The phone as the courier app's screens use it: permissions, the offers channel, push, the ring, links.
///
/// This is the one file of `platform/` that names what is the courier app's own (channel ids, the push type, the
/// sound, the Kotlin channel); every class it wires takes those as parameters, so the classes can move to the
/// shared package later (docs/PHASE7_PLAN.md, "U qadami").
///
/// Screens take it from [PlatformScope.of]; tests put a [CourierPlatform.fake] above the app.
class CourierPlatform {
  CourierPlatform({
    required this.permissions,
    required this.device,
    required this.ringer,
    required ScreenSecurity screen,
    required this.notifications,
    required this.offers,
    required this.push,
    required this.tokens,
    required this.links,
  }) : screen = PrivateScreens(screen);

  /// The ringing channel of docs/PHASE7_PLAN.md 7.4. A new sound is a new id (`_v2`).
  static const String offersChannelId = 'courier_offers_v1';

  /// The channel of every other push; the server's `push.android_channel_id` default.
  static const String plainChannelId = 'orders';

  /// `data.type` of the courier's pushes.
  static const String pushType = 'courier_tasks';

  /// `res/raw/courier_offer.wav`, made by `tool/make_offer_ring.py`.
  static const String offerRing = 'courier_offer';

  /// `res/drawable/ic_stat_courier.xml`.
  static const String noticeIcon = 'ic_stat_courier';

  /// The method channel of `android/.../DeviceChannel.kt`.
  static const String deviceChannel = 'uz.rizqim.courier/device';

  static const PushSetup pushSetup = PushSetup(
    type: pushType,
    channels: <ChannelSpec>[
      ChannelSpec(
        id: offersChannelId,
        nameKey: 'onboarding.channel.offers',
        descriptionKey: 'onboarding.channel.offers.about',
        ring: offerRing,
      ),
      ChannelSpec(
        id: plainChannelId,
        nameKey: 'onboarding.channel.orders',
        descriptionKey: 'onboarding.channel.orders.about',
      ),
    ],
    ringingChannelId: offersChannelId,
    plainChannelId: plainChannelId,
    textPrefix: 'onboarding.push',
  );

  /// The real phone, for [services].
  factory CourierPlatform.device(CourierServices services) {
    final MethodChannelDevice device = MethodChannelDevice(deviceChannel);
    final LocalNotifications notifications = LocalNotifications(
      icon: noticeIcon,
    );
    String text(String key) =>
        AppL10n(services.language.language, onboardingL10n).t(key);
    final PushCenter push = PushCenter(
      push: services.push,
      notifications: notifications,
      setup: pushSetup,
      text: text,
      clock: services.clock,
    );
    final CourierPlatform platform = CourierPlatform(
      permissions: PermissionFlow(
        permissions: services.permissions,
        device: device,
        memory: const PrefsPermissionMemory('courier.permissions'),
      ),
      device: device,
      ringer: device,
      screen: device,
      notifications: notifications,
      offers: OfferGate(
        notifications: notifications,
        device: device,
        channelId: offersChannelId,
        pushEnabled: () => services.push.enabled,
        createChannels: push.renameChannels,
      ),
      push: push,
      tokens: TokenSync(
        push: services.push,
        target: ClientPushTokenTarget(services.client),
      ),
      links: LinkOpener(
        launcher: const UrlLauncherLinks(),
        store: const PrefsChoiceStore('courier.navigator'),
      ),
    );
    platform
      .._language = services.language
      .._auth = services.client.auth.events;
    return platform;
  }

  /// Everything fake, for widget tests of any screen. Each part can be given, to set its state and read its calls.
  factory CourierPlatform.fake({
    FakePermissions? permissions,
    FakeDeviceSettings? device,
    FakeNotifications? notifications,
    PushService? push,
    PushTokenTarget? tokenTarget,
    LinkLauncher? launcher,
    PermissionMemory? memory,
    ChoiceStore? navigatorStore,
    DateTime Function() clock = DateTime.now,
  }) {
    final FakeDeviceSettings fakeDevice = device ?? FakeDeviceSettings();
    final FakeNotifications fakeNotifications =
        notifications ?? FakeNotifications();
    final PushService fakePush = push ?? FakePush();
    return CourierPlatform(
      permissions: PermissionFlow(
        permissions: permissions ?? FakePermissions(),
        device: fakeDevice,
        memory: memory ?? MemoryPermissionMemory(),
      ),
      device: fakeDevice,
      ringer: fakeDevice,
      screen: fakeDevice,
      notifications: fakeNotifications,
      offers: OfferGate(
        notifications: fakeNotifications,
        device: fakeDevice,
        channelId: offersChannelId,
        pushEnabled: () => fakePush.enabled,
      ),
      push: PushCenter(
        push: fakePush,
        notifications: fakeNotifications,
        setup: pushSetup,
        text: (String key) => AppL10n(AppLanguage.uz, onboardingL10n).t(key),
        clock: clock,
      ),
      tokens: TokenSync(
        push: fakePush,
        target: tokenTarget ?? FakeTokenTarget(),
      ),
      links: LinkOpener(
        launcher:
            launcher ??
            FakeLinkLauncher(schemes: <String>{'tel', 'geo', 'https'}),
        store: navigatorStore ?? MemoryChoiceStore(),
      ),
    );
  }

  /// Permission states and their system dialogs (the onboarding screens are built on it).
  final PermissionFlow permissions;

  /// Battery and notification pages of the system, Do Not Disturb, alarm volume.
  final DeviceSettings device;

  /// The looping ring of an offer shown while the app is in front.
  final OfferRinger ringer;

  /// The screens nobody may take a picture of.
  final PrivateScreens screen;
  final AppNotifications notifications;

  /// Whether an offer can be heard: asked by the shift screen before a shift starts.
  final OfferGate offers;

  /// Task pushes: events while the app is in front, taps, clearing.
  final PushCenter push;

  /// The push token's way to the server.
  final TokenSync tokens;

  /// Phone calls and navigator apps.
  final LinkOpener links;

  LanguageController? _language;
  Stream<AuthEvent>? _auth;
  AppLifecycleListener? _lifecycle;
  StreamSubscription<AuthEvent>? _authSubscription;
  Future<void>? _starting;

  /// Creates the channels, reads the permissions, uploads the push token and starts listening: for pushes, for the
  /// app coming back to the screen (token and permissions are read again), for a sign-in or sign-out (the token is
  /// uploaded again) and for a language change (the channels are renamed). Safe to call again; never throws.
  Future<void> start() => _starting ??= _start();

  Future<void> _start() async {
    try {
      _lifecycle = AppLifecycleListener(onResume: () => unawaited(resumed()));
    } on Object {
      // no binding (a plain Dart test): the caller calls resumed() itself
    }
    _language?.addListener(_renamed);
    _authSubscription = _auth?.listen((AuthEvent event) {
      if (event.kind == AuthEventKind.userSignedIn) {
        unawaited(tokens.sessionChanged());
      } else if (event.kind == AuthEventKind.userSignedOut) {
        unawaited(tokens.sessionChanged());
        // nothing of the courier who left stays in the notification shade
        unawaited(push.clearAll());
      }
    }, onError: (Object _) {});
    await push.start();
    await permissions.refresh();
    await tokens.start();
  }

  /// The app is on screen again.
  Future<void> resumed() async {
    await permissions.refresh();
    await tokens.resumed();
  }

  void _renamed() => unawaited(push.renameChannels().catchError((Object _) {}));

  void dispose() {
    _lifecycle?.dispose();
    _language?.removeListener(_renamed);
    unawaited(_authSubscription?.cancel());
  }
}

/// The push token's way to the server with the app's client: `PUT /v1/devices/{uuid}/push-token`, for the device
/// of the signed-in session.
class ClientPushTokenTarget implements PushTokenTarget {
  ClientPushTokenTarget(this._client);

  final RizqimClient _client;

  @override
  bool get ready => _client.auth.user != null;

  @override
  Future<void> upload(String token) async {
    final String? uuid = _client.auth.user?.deviceUuid;
    if (uuid == null) throw StateError('not signed in');
    await _client.dio.put<Object?>(
      '/v1/devices/$uuid/push-token',
      data: <String, Object?>{'push_token': token},
    );
  }
}

/// Hands a [CourierPlatform] down the tree. Without one above (the real app until the shell puts one there), the
/// phone's own is built once for the app's services and started.
class PlatformScope extends InheritedWidget {
  const PlatformScope({
    super.key,
    required this.platform,
    required super.child,
  });

  final CourierPlatform platform;

  static final Expando<CourierPlatform> _devices = Expando<CourierPlatform>();

  /// The platform of [services]: built and started on first use, the same object afterwards. The shell calls this
  /// right after `runApp` so that the token is uploaded and a tap is read at start, not at the first screen that
  /// needs the phone.
  static CourierPlatform forServices(CourierServices services) =>
      _devices[services] ??= CourierPlatform.device(services)..start().ignore();

  static CourierPlatform of(BuildContext context) {
    final PlatformScope? scope = context
        .dependOnInheritedWidgetOfExactType<PlatformScope>();
    return scope?.platform ?? forServices(CourierScope.of(context));
  }

  @override
  bool updateShouldNotify(PlatformScope oldWidget) =>
      oldWidget.platform != platform;
}
