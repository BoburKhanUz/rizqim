import 'dart:io' show HttpDate;

import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart';

import '../alerts/alert_models.dart';
import '../alerts/time_fix.dart';
import 'partner_server.dart';

/// The real server (docs/PHASE8_PLAN.md 6.2), over the app's [RizqimClient]: its token handling, its headers and
/// its error type. Written against the plan's shapes before rows H0-S0 and H0-S1 existed; the generated client of
/// H0-S0 replaces the hand-written paths here, and nothing above [PartnerServer] changes.
class HttpPartnerServer implements PartnerServer {
  HttpPartnerServer(this._client);

  final RizqimClient _client;

  Dio get _dio => _client.dio;

  @override
  bool get isFake => false;

  @override
  String? get deviceUuid => _client.auth.user?.deviceUuid;

  @override
  Future<void> sendCode(String phone) =>
      _client.auth.remote.sendPhoneCode(phone);

  @override
  Future<PartnerSignIn> verifyCode({
    required String phone,
    required String code,
    required PartnerDevice device,
  }) async => _signedIn(
    await _client.auth.remote.verifyPhoneCode(
      phone: phone,
      code: code,
      device: _device(device),
    ),
  );

  @override
  Future<PartnerSignIn> selectAccount({
    required String selectionToken,
    required int userId,
    required PartnerDevice device,
  }) async => _signedIn(
    await _client.auth.remote.selectPhoneAccount(
      selectionToken: selectionToken,
      userId: userId,
      device: _device(device),
    ),
  );

  @override
  Future<void> signOut() => _client.auth.signOutUser();

  @override
  Future<void> registerPushToken(String token) async {
    final String uuid = _uuid();
    await _send(
      () => _dio.put<Object?>(
        '/v1/devices/$uuid/push-token',
        data: <String, Object?>{'push_token': token},
      ),
    );
  }

  @override
  Future<List<OpenAlert>> openAlerts({required int branchId}) async {
    final Object? data = await _send(
      () => _dio.get<Object?>(
        '/v1/staff/alerts',
        queryParameters: <String, Object?>{'branch_id': branchId},
      ),
    );
    return <OpenAlert>[
      for (final Object? row in _list(data, 'alerts')) ?OpenAlert.tryParse(row),
    ];
  }

  @override
  Future<void> ack(int alertId) =>
      _send(() => _dio.post<Object?>('/v1/staff/alerts/$alertId/ack'));

  @override
  Future<void> mute(int alertId) => _send(
    () => _dio.post<Object?>(
      '/v1/staff/alerts/$alertId/mute',
      data: <String, Object?>{'device_uuid': _uuid()},
    ),
  );

  @override
  Future<int?> requestTest() async {
    final Object? data = await _send(
      () => _dio.post<Object?>('/v1/staff/alerts/test'),
    );
    final Object? devices = data is Map ? data['devices'] : null;
    return devices is num ? devices.toInt() : null;
  }

  @override
  Future<void> confirmTest() => _send(
    () => _dio.post<Object?>(
      '/v1/staff/alerts/test/confirm',
      data: <String, Object?>{'device_uuid': _uuid()},
    ),
  );

  @override
  Future<ServerTime?> sendReceipts({
    required bool channelEnabled,
    required List<ReceiptItem> items,
  }) async {
    if (items.length > PartnerServer.maxReceiptItems) {
      throw ArgumentError.value(items.length, 'items', 'more than 50');
    }
    final String uuid = _uuid();
    try {
      final Response<Object?> response = await _dio.post<Object?>(
        '/v1/staff/alerts/receipts',
        data: <String, Object?>{
          'device_uuid': uuid,
          'channel_enabled': channelEnabled,
          'items': <Object?>[for (final ReceiptItem i in items) i.toJson()],
        },
      );
      return _serverTime(response);
    } on DioException catch (error) {
      throw ApiException.from(error);
    }
  }

  /// The server's time of an answer: `data.server_time` (ISO-8601 with a zone, milliseconds) when the server
  /// sends it, else the HTTP `Date` header every answer has (whole seconds, RFC 7231).
  ServerTime? _serverTime(Response<Object?> response) {
    final Object? body = response.data;
    final Object? data = body is Map ? body['data'] : null;
    final Object? field = data is Map ? data['server_time'] : null;
    if (field is String) {
      final DateTime? time = DateTime.tryParse(field);
      // a time without a zone would be read as the phone's own: not a server time
      if (time != null && time.isUtc) return ServerTime(time, ServerTime.field);
    }
    final String? header = response.headers.value('date');
    if (header == null) return null;
    try {
      return ServerTime(HttpDate.parse(header), ServerTime.dateHeader);
    } on Exception {
      return null;
    }
  }

  @override
  Future<List<AlertSubscription>> subscriptions() async => _subscriptions(
    await _send(() => _dio.get<Object?>('/v1/me/order-alert-subscriptions')),
  );

  @override
  Future<List<AlertSubscription>> saveSubscriptions(
    List<AlertSubscription> subscriptions,
  ) async => _subscriptions(
    await _send(
      () => _dio.put<Object?>(
        '/v1/me/order-alert-subscriptions',
        data: <String, Object?>{
          'subscriptions': <Object?>[
            for (final AlertSubscription s in subscriptions) s.toJson(),
          ],
        },
      ),
    ),
  );

  @override
  Future<void> setAway(DateTime? until) => _send(
    () => _dio.put<Object?>(
      '/v1/me/order-alert-away',
      data: <String, Object?>{'until': until?.toUtc().toIso8601String()},
    ),
  );

  @override
  Future<DateTime?> setAwayFor(Duration length) async {
    final Object? data = await _send(
      () => _dio.put<Object?>(
        '/v1/me/order-alert-away',
        data: <String, Object?>{'minutes': wholeMinutes(length)},
      ),
    );
    final Object? until = data is Map ? data['away_until'] : null;
    return until is String ? DateTime.tryParse(until) : null;
  }

  /// [length] in minutes, rounded up: "away" never ends before the person said.
  static int wholeMinutes(Duration length) =>
      (length.inMilliseconds / Duration.millisecondsPerMinute).ceil();

  Future<PartnerSignIn> _signedIn(PhoneSignIn result) async {
    await _client.auth.signInUser(result.session);
    return PartnerSignIn(
      deviceUuid: result.session.deviceUuid,
      userName: result.userName,
      role: result.role,
      storeName: result.store?.name,
      branchId: result.branchId,
    );
  }

  PhoneLoginDevice _device(PartnerDevice device) => PhoneLoginDevice(
    type: PhoneLoginDevice.partnerMobile,
    uuid: device.uuid ?? deviceUuid,
    name: device.name,
    platform: 'android',
    appVersion: device.appVersion,
    pushToken: device.pushToken,
  );

  String _uuid() {
    final String? uuid = deviceUuid;
    if (uuid == null) {
      throw const ApiException(message: 'Kirilmagan.', statusCode: 401);
    }
    return uuid;
  }

  /// Sends and opens the `{success, message, data}` envelope; every failure becomes an [ApiException].
  Future<Object?> _send(Future<Response<Object?>> Function() call) async {
    try {
      final Object? body = (await call()).data;
      return body is Map ? body['data'] : null;
    } on DioException catch (error) {
      throw ApiException.from(error);
    }
  }

  /// A list answer: `data` itself, or `data.<key>`.
  List<Object?> _list(Object? data, String key) {
    if (data is List) return data;
    if (data is Map && data[key] is List) return data[key]! as List<Object?>;
    return const <Object?>[];
  }

  List<AlertSubscription> _subscriptions(Object? data) => <AlertSubscription>[
    for (final Object? row in _list(data, 'subscriptions'))
      ?AlertSubscription.tryParse(row),
  ];
}
