import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart' show PhoneAccount, RizqimClient;

import '../cash/cash_account.dart';
import '../earnings/earnings.dart';
import '../models/delivery.dart';
import '../models/enums.dart';
import '../models/json.dart';
import '../models/me.dart';
import '../models/sync.dart';

/// How a request ended when it did not end well.
enum ApiFailure {
  /// No answer at all (no connection, a timeout): the server may or may not have done it.
  network,

  /// 5xx.
  server,

  /// 429 ([CourierApiException.retryAfter]).
  rateLimited,

  /// 401 and the session is really over (revoked, `refresh_reused`, a blocked account): sign in again. The journal
  /// stays.
  unauthorized,

  /// A 4xx with a reason: the server's final answer to this request.
  refused,

  /// 2xx that this build cannot read.
  unexpected,
}

/// A failed courier request. Built in one place ([CourierApiException.from]) from the fixtures' refusal shapes:
/// `{success: false, message, data: {reason, ...}}`, 401 `{message}`, 422 with `errors`.
class CourierApiException implements Exception {
  const CourierApiException({
    required this.failure,
    required this.message,
    this.statusCode,
    this.reason = RefusalReason.unknown,
    this.reasonCode,
    this.data = const <String, Object?>{},
    this.errors = const <String, List<String>>{},
    this.retryAfter,
  });

  factory CourierApiException.from(Object error) {
    if (error is CourierApiException) return error;
    if (error is! DioException) {
      return CourierApiException(
        failure: ApiFailure.unexpected,
        message: error.toString(),
      );
    }
    final Response<Object?>? response = error.response;
    if (response == null) {
      return CourierApiException(
        failure: ApiFailure.network,
        message: error.message ?? 'no connection',
      );
    }
    final int status = response.statusCode ?? 0;
    final Json body = jsonOf(response.data) ?? const <String, Object?>{};
    // `data` is an object; older refusals (403 without a reason, 429) send a list: read as empty
    final Json data = jsonOf(body['data']) ?? const <String, Object?>{};
    final Object? errors = body['errors'] ?? data['errors'];
    Duration? retryAfter;
    final int? header = int.tryParse(
      response.headers.value('retry-after') ?? '',
    );
    final int? inBody = intOf(data['retry_after']);
    if (header != null || inBody != null) {
      retryAfter = Duration(seconds: header ?? inBody!);
    }
    return CourierApiException(
      failure: switch (status) {
        401 => ApiFailure.unauthorized,
        429 => ApiFailure.rateLimited,
        >= 500 => ApiFailure.server,
        >= 400 => ApiFailure.refused,
        _ => ApiFailure.unexpected,
      },
      statusCode: status,
      message: stringOf(body['message']) ?? '',
      reason: RefusalReason.parse(data['reason']),
      reasonCode: stringOf(data['reason']),
      data: data,
      errors: <String, List<String>>{
        if (errors is Map)
          for (final MapEntry<Object?, Object?> e in errors.entries)
            '${e.key}': stringsOf(e.value),
      },
      retryAfter: retryAfter,
    );
  }

  final ApiFailure failure;
  final int? statusCode;

  /// The server's text (Uzbek) for the courier; empty when there was no answer.
  final String message;
  final RefusalReason reason;

  /// `data.reason` as written (also when [reason] is `unknown`).
  final String? reasonCode;
  final Json data;
  final Map<String, List<String>> errors;
  final Duration? retryAfter;

  /// Send the same request again later (same Idempotency-Key, same `op_id`s).
  bool get isTransient =>
      failure == ApiFailure.network ||
      failure == ApiFailure.server ||
      failure == ApiFailure.rateLimited ||
      failure == ApiFailure.unexpected;

  bool get isUnauthorized => failure == ApiFailure.unauthorized;

  /// `409 shift_on_other_device`: sent again with `takeover: true` the shift moves here.
  bool get canTakeOver =>
      reason == RefusalReason.shiftOnOtherDevice && boolOf(data['takeover']);

  /// `409 active_deliveries`.
  List<DeliveryRef> get deliveries => <DeliveryRef>[
    for (final Json d in jsonListOf(data['deliveries']))
      DeliveryRef.fromJson(d),
  ];

  /// `409 cash_in_hand`.
  String? get balance => moneyOf(data['balance']);

  /// `426 app_outdated`.
  String? get currentVersion => stringOf(data['current']);
  String? get minimumVersion => stringOf(data['minimum']);
  String? get updateUrl => stringOf(data['url']);

  @override
  String toString() =>
      'CourierApiException(${failure.name}, $statusCode, ${reasonCode ?? '-'})';
}

/// A conditional GET's answer: the value with its ETag, or "not modified".
class Conditional<T> {
  const Conditional.fresh(T this.value, this.etag) : notModified = false;
  const Conditional.same(this.etag) : value = null, notModified = true;

  final T? value;
  final String? etag;
  final bool notModified;
}

/// `/api/v1/courier/*` (RIZQIM's own courier: `/api/v1/fleet/courier/*`, the same shapes) over the app's
/// [RizqimClient] (token, refresh on 401). The one place the routes, headers and envelopes are written; every failure
/// leaves as [CourierApiException].
class CourierApi {
  CourierApi(this.client) {
    // One per Dio: a second CourierApi of the same client shares it
    if (!dio.interceptors.any((Interceptor i) => i is _CourierRequests)) {
      dio.interceptors.add(_CourierRequests());
    }
  }

  final RizqimClient client;
  Dio get dio => client.dio;

  _CourierRequests get _requests =>
      dio.interceptors.whereType<_CourierRequests>().first;

  /// The courier's session on this phone is over: a request that was made for it and has not left yet never leaves.
  /// The token is put on a request at the last moment (and again after a refresh), so without this an action of the
  /// courier who signed out could go out as the next one's, whom the server answers with a final `not_assigned`.
  void endSession() => _requests.session++;

  static const String idempotencyHeader = 'Idempotency-Key';

  /// The signed-in person is RIZQIM's own courier, who has no store (docs/FLEET_API.md): the server's word at the
  /// sign-in (`user.role`), kept with the token.
  bool get isFleet => client.auth.user?.role == PhoneAccount.fleetCourierRole;

  String get _root => isFleet ? '/v1/fleet/courier' : '/v1/courier';

  Future<Conditional<CourierMe>> me({String? etag}) =>
      _conditional('$_root/me', etag: etag, parse: CourierMe.fromJson);

  /// `scope=active`: every delivery the courier still has something to do with.
  Future<Conditional<DeliveryPage>> activeDeliveries({String? etag}) =>
      _conditional(
        '$_root/deliveries',
        query: const <String, Object?>{'scope': 'active'},
        etag: etag,
        parse: DeliveryPage.fromJson,
      );

  /// `scope=history`: final deliveries, newest first, without the customer; days in the store's zone (`YYYY-MM-DD`).
  Future<DeliveryPage> history({String? from, String? to, String? cursor}) =>
      _send(
        () => dio.get<Object?>(
          '$_root/deliveries',
          queryParameters: <String, Object?>{
            'scope': 'history',
            'from': ?from,
            'to': ?to,
            'cursor': ?cursor,
          },
          options: _options(),
        ),
        DeliveryPage.fromJson,
      );

  Future<Delivery> delivery(String uuid) => _send(
    () => dio.get<Object?>('$_root/deliveries/$uuid', options: _options()),
    Delivery.fromJson,
  );

  /// The courier's cash account; [cursor]: `next_cursor` of the page before.
  Future<CashAccountPage> cash({String? cursor}) => _send(
    () => dio.get<Object?>(
      '$_root/cash',
      queryParameters: <String, Object?>{'cursor': ?cursor},
      options: _options(),
    ),
    CashAccountPage.fromJson,
  );

  /// Days in the store's zone (`YYYY-MM-DD`), both included; left out: the last 30.
  Future<Earnings> earnings({String? from, String? to}) => _send(
    () => dio.get<Object?>(
      '$_root/earnings',
      queryParameters: <String, Object?>{'from': ?from, 'to': ?to},
      options: _options(),
    ),
    Earnings.fromJson,
  );

  Future<ShiftStartResult> startShift({
    required String deviceUuid,
    required String idempotencyKey,
    bool takeover = false,
    bool? notificationsEnabled,
    bool? locationEnabled,
    CourierPoint? at,
  }) => _send(
    () => dio.post<Object?>(
      '$_root/shift/start',
      data: <String, Object?>{
        'device_uuid': deviceUuid,
        'takeover': takeover,
        // Left out = unknown: the server never refuses on it
        'notifications_enabled': ?notificationsEnabled,
        'location_enabled': ?locationEnabled,
        'lat': ?at?.lat,
        'lng': ?at?.lng,
      },
      options: _options(key: idempotencyKey),
    ),
    ShiftStartResult.fromJson,
  );

  Future<Shift> endShift({required String idempotencyKey}) => _send(
    () => dio.post<Object?>(
      '$_root/shift/end',
      data: const <String, Object?>{},
      options: _options(key: idempotencyKey),
    ),
    (Json j) => Shift.fromJson(jsonOf(j['shift']) ?? const <String, Object?>{}),
  );

  Future<AcceptResult> accept(String uuid, {required String idempotencyKey}) =>
      _send(
        () => dio.post<Object?>(
          '$_root/deliveries/$uuid/accept',
          data: const <String, Object?>{},
          options: _options(key: idempotencyKey),
        ),
        AcceptResult.fromJson,
      );

  Future<void> decline(
    String uuid, {
    required String reason,
    required String idempotencyKey,
    String? note,
  }) => _send(
    () => dio.post<Object?>(
      '$_root/deliveries/$uuid/decline',
      data: <String, Object?>{'reason': reason, 'note': note},
      options: _options(key: idempotencyKey),
    ),
    (Json _) {},
  );

  /// The body of `POST /courier/sync`.
  static Json syncBody({
    required String deviceUuid,
    required DateTime sentAt,
    required List<SyncOpWire> ops,
  }) => <String, Object?>{
    'device_uuid': deviceUuid,
    'sent_at': isoUtc(sentAt),
    'ops': <Json>[for (final SyncOpWire o in ops) o.toJson()],
  };

  Future<SyncResponse> sync({
    required String deviceUuid,
    required DateTime sentAt,
    required List<SyncOpWire> ops,
  }) => _send(
    () => dio.post<Object?>(
      '$_root/sync',
      data: syncBody(deviceUuid: deviceUuid, sentAt: sentAt, ops: ops),
      options: _options(),
    ),
    SyncResponse.fromJson,
  );

  Options _options({String? key, String? etag}) => Options(
    headers: <String, Object?>{idempotencyHeader: ?key},
    extra: <String, Object?>{
      _sessionExtra: _requests.session,
      _etagExtra: ?etag,
    },
  );

  /// A 401 is the end of the session only when the refresh said so ([AuthSession] dropped the user) or when the
  /// request was refused again with a fresh token. A refresh that got no answer proves nothing: it is tried again.
  CourierApiException _failure(Object error) {
    final CourierApiException e = CourierApiException.from(error);
    if (!e.isUnauthorized ||
        client.auth.user == null ||
        (error is DioException &&
            error.requestOptions.extra['rizqim.retried'] == true)) {
      return e;
    }
    return CourierApiException(
      failure: ApiFailure.network,
      statusCode: e.statusCode,
      message: 'the session could not be refreshed',
    );
  }

  Future<Conditional<T>> _conditional<T>(
    String path, {
    required T Function(Json) parse,
    Map<String, Object?>? query,
    String? etag,
  }) async {
    final Response<Object?> response;
    try {
      response = await dio.get<Object?>(
        path,
        queryParameters: query,
        options: _options(etag: etag).copyWith(
          validateStatus: (int? s) =>
              s != null && (s >= 200 && s < 300 || s == 304),
        ),
      );
    } on Object catch (e) {
      throw _failure(e);
    }
    final String? newTag = response.headers.value('etag');
    if (response.statusCode == 304) return Conditional<T>.same(newTag ?? etag);
    return Conditional<T>.fresh(parse(_data(response)), newTag);
  }

  Future<T> _send<T>(
    Future<Response<Object?>> Function() request,
    T Function(Json) parse,
  ) async {
    final Response<Object?> response;
    try {
      response = await request();
    } on Object catch (e) {
      throw _failure(e);
    }
    return parse(_data(response));
  }

  /// `data` of the envelope `{success, message, data}`.
  static Json _data(Response<Object?> response) {
    final Json? body = jsonOf(response.data);
    if (body == null || body['success'] == false) {
      throw CourierApiException(
        failure: ApiFailure.unexpected,
        statusCode: response.statusCode,
        message: 'unreadable answer',
      );
    }
    // An empty answer is `{}`; a list is tolerated
    return jsonOf(body['data']) ?? const <String, Object?>{};
  }
}

const String _sessionExtra = 'courier.session';
const String _etagExtra = 'courier.etag';

/// Runs after the client's own interceptors (it is added last): the token is on the request by then, and
/// `RizqimClient`'s conditional-GET interceptor, which removes `If-None-Match` from every GET outside its own list,
/// has done its part.
class _CourierRequests extends Interceptor {
  int session = 0;

  @override
  void onRequest(RequestOptions options, RequestInterceptorHandler handler) {
    final Object? made = options.extra[_sessionExtra];
    if (made != null && made != session) {
      return handler.reject(
        DioException.requestCancelled(
          requestOptions: options,
          reason: 'the session ended',
        ),
      );
    }
    final Object? etag = options.extra[_etagExtra];
    if (etag != null) options.headers['If-None-Match'] = etag;
    handler.next(options);
  }
}
