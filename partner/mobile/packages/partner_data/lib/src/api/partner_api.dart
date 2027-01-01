import 'dart:io' show HttpDate;
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart'
    show RizqimClient, isReplayed, userSessionExtraKey;

import '../alerts/alert_models.dart';
import '../clock/server_clock.dart';
import '../models/bootstrap.dart';
import '../models/branch.dart';
import '../models/day_story.dart';
import '../models/json.dart';
import '../models/order.dart';
import '../models/phone.dart';
import '../models/stock_import.dart';
import '../models/stop_list.dart';
import '../models/sms_settings.dart';
import '../models/today.dart';
import 'partner_exception.dart';

/// What `GET /staff/alerts` answered. [rows] `null`: 304, as before.
class AlertsAnswer {
  const AlertsAnswer({this.rows, this.etag});
  final List<OpenAlert>? rows;
  final String? etag;
}

/// The routes of the partner app over the app's [RizqimClient]: the one place their paths, bodies and envelopes are
/// written. Every failure leaves as [PartnerException].
///
/// By hand for now: the API description and the generated client of this branch are older than these routes. Nothing
/// above this class changes when it moves to the generated one.
class PartnerApi {
  PartnerApi(this.client, this.clock) {
    dio.interceptors.removeWhere((Interceptor i) => i is _PartnerRequests);
    // Last: the token is on the request by then, and RizqimClient's conditional GET, which takes `If-None-Match` off
    // every GET outside its own list, has done its part
    dio.interceptors.add(_PartnerRequests(clock));
  }

  final RizqimClient client;
  final ServerClock clock;
  Dio get dio => client.dio;

  /// Called for a 401 that is the end of the session.
  void Function()? onUnauthorized;

  /// `false`: the person signed out (the server may still have to hear of it): nothing is sent for them any more and
  /// no answer of theirs is handed out.
  bool open = false;

  // --- the app -------------------------------------------------------------------------------------------------

  Future<Bootstrap> bootstrap() async {
    final Bootstrap b = Bootstrap.fromJson(
      await _get('/v1/staff/app/bootstrap'),
    );
    if (b.userId == 0 || b.storeId == 0) {
      throw const PartnerException(failure: ApiFailure.unexpected);
    }
    return b;
  }

  // --- orders --------------------------------------------------------------------------------------------------

  Future<OrderPage> orders({
    String? scope,
    int? branchId,
    DateTime? day,
    String? query,
    String? cursor,
    int perPage = 100,
  }) async {
    final Response<Object?> r = await _send(
      () => dio.get<Object?>(
        '/v1/staff/orders',
        queryParameters: <String, Object?>{
          'scope': ?scope,
          'branch_id': ?branchId,
          if (day != null) 'date': isoDay(day),
          'q': ?query,
          'cursor': ?cursor,
          'per_page': perPage,
        },
        options: _options(),
      ),
    );
    final Json body = jsonOf(r.data)!;
    final Object? rows = body['data'];
    if (rows is! List) {
      throw const PartnerException(failure: ApiFailure.unexpected);
    }
    return OrderPage(
      List<PartnerOrder>.unmodifiable(<PartnerOrder>[
        for (final Object? row in rows) ?PartnerOrder.tryParse(row),
      ]),
      nextCursor: stringOf(jsonOf(body['meta'])?['next_cursor']),
      day: day,
    );
  }

  Future<PartnerOrder> order(String uuid) async =>
      _order(await _get('/v1/staff/orders/$uuid'));

  /// [refund] and [paidAmount]: the cancel preview's, as they came; other money by now is 409 `stale` with the new
  /// preview ([CancelPreview.renewedBy]).
  ///
  /// [key]: the same on every attempt of one press. The route does not ask for it today (a repeat is harmless by
  /// [expectStatus] and the unchanged 200); it is there for the server's log and for the day it does.
  Future<PartnerOrder> setStatus(
    String uuid, {
    required String status,
    required String expectStatus,
    String? reason,
    String? note,
    String? refund,
    String? paidAmount,
    String? key,
  }) async => _order(
    await _postWith('/v1/staff/orders/$uuid/status', <String, Object?>{
      'status': status,
      'expect_status': expectStatus,
      'reason': ?reason,
      'note': ?note,
      'refund': ?refund,
      'paid_amount': ?paidAmount,
    }, key),
  );

  Future<CancelPreview> cancelPreview(
    String uuid, {
    required bool rejecting,
  }) async => CancelPreview.fromJson(
    await _get(
      '/v1/staff/orders/$uuid/cancel-preview',
      query: <String, Object?>{'status': rejecting ? 'rejected' : 'canceled'},
    ),
    orderUuid: uuid,
    rejecting: rejecting,
  );

  Future<List<CourierOption>> couriers({int? branchId}) async {
    final Response<Object?> r = await _send(
      () => dio.get<Object?>(
        '/v1/couriers',
        queryParameters: <String, Object?>{'branch_id': ?branchId},
        options: _options(),
      ),
    );
    return <CourierOption>[
      for (final Json c in jsonListOf(jsonOf(r.data)!['data']))
        CourierOption.fromJson(c),
    ];
  }

  /// Answers another shape than the staff routes: read the order again.
  Future<void> assignCourier(
    String uuid,
    int courierId, {
    required String expectStatus,
  }) => _post('/v1/orders/$uuid/assign-courier', <String, Object?>{
    'courier_id': courierId,
    'expect_status': expectStatus,
  });

  // --- the branches: working hours, pauses, the stop-list (H2-A5) -------------------------------------------------

  Future<List<StoreBranch>> branches() async => <StoreBranch>[
    for (final Object? b in await _list('/v1/owner/branches'))
      ?StoreBranch.tryParse(b),
  ];

  Future<StoreBranch> branch(int id) async =>
      _branch(await _get('/v1/owner/branches/$id'));

  /// The hours of every day; round the clock: the same time twice (both `null` would be "as the store").
  Future<StoreBranch> setBranchHours(int id, BranchHours hours) async =>
      _branch(
        _data(
          await _send(
            () => dio.patch<Object?>(
              '/v1/owner/branches/$id',
              data: <String, Object?>{
                'open_time': hours.isAllDay ? '00:00' : hours.open,
                'close_time': hours.isAllDay ? '00:00' : hours.close,
              },
              options: _options(),
            ),
          ),
        ),
      );

  /// [minutes] `null`: until the end of the working hours. The answer is for [StoreBranch.withPause].
  Future<Json> pauseBranch(int id, {int? minutes}) => _post(
    '/v1/owner/branches/$id/pause',
    minutes == null
        ? const <String, Object?>{'until_close': true}
        : <String, Object?>{'minutes': minutes},
  );

  Future<Json> resumeBranch(int id) async => _data(
    await _send(
      () => dio.delete<Object?>(
        '/v1/owner/branches/$id/pause',
        options: _options(),
      ),
    ),
  );

  Future<List<StopEntry>> stopList(int branchId) async {
    final Json data = await _get(
      '/v1/owner/stop-list',
      query: <String, Object?>{'branch_id': branchId},
    );
    if (data['entries'] is! List) {
      throw const PartnerException(failure: ApiFailure.unexpected);
    }
    return <StopEntry>[
      for (final Json e in jsonListOf(data['entries'])) ?StopEntry.tryParse(e),
    ];
  }

  /// One that is there already gets the new time and reason.
  Future<StopEntry> addStop(
    int branchId,
    StopSubject type,
    int subjectId, {
    DateTime? until,
    String? reason,
  }) async =>
      StopEntry.tryParse(
        await _post('/v1/owner/stop-list', <String, Object?>{
          'branch_id': branchId,
          'type': type.code,
          'id': subjectId,
          'until': until == null ? null : isoUtc(until),
          'reason': reason,
        }),
      ) ??
      (throw const PartnerException(failure: ApiFailure.unexpected));

  Future<void> removeStop(int entryId) => _send(
    () => dio.delete<Object?>(
      '/v1/owner/stop-list/$entryId',
      options: _options(),
    ),
  );

  Future<List<MenuDish>> branchMenu(int branchId) async => <MenuDish>[
    for (final Object? d in await _list(
      '/v1/owner/branch-variants',
      query: <String, Object?>{'branch_id': branchId},
    ))
      ?MenuDish.tryParse(d),
  ];

  /// Sells the size again that was switched off for the branch.
  Future<void> showVariant(int branchId, int dishId, MenuVariant v) =>
      _post('/v1/owner/branch-variants', <String, Object?>{
        'branch_id': branchId,
        'product_id': dishId,
        'product_variant_id': v.id,
        'is_active': true,
        'sort_order': v.sortOrder,
      });

  // --- alarms --------------------------------------------------------------------------------------------------

  Future<AlertsAnswer> alerts({String? etag}) async {
    final Response<Object?> r = await _send(
      () => dio.get<Object?>(
        '/v1/staff/alerts',
        options: _options(etag: etag).copyWith(
          validateStatus: (int? s) =>
              s != null && (s >= 200 && s < 300 || s == 304),
        ),
      ),
    );
    if (r.statusCode == 304) return AlertsAnswer(etag: etag);
    final Json data = _data(r);
    if (data['alerts'] is! List) {
      throw const PartnerException(failure: ApiFailure.unexpected);
    }
    return AlertsAnswer(
      rows: <OpenAlert>[
        for (final Json a in jsonListOf(data['alerts'])) ?OpenAlert.tryParse(a),
      ],
      etag: r.headers.value('etag'),
    );
  }

  Future<AlertAck> ack(int alertId) async =>
      AlertAck.fromJson(await _post('/v1/staff/alerts/$alertId/ack'));

  Future<void> mute(int alertId) => _post(
    '/v1/staff/alerts/$alertId/mute',
    <String, Object?>{'device_uuid': _device()},
  );

  Future<AlarmTest> testAlarm() async {
    final Json data = await _post('/v1/staff/alerts/test');
    return AlarmTest(
      sendAt: timeOf(data['send_at']),
      devices: intOf(data['devices']) ?? 0,
    );
  }

  Future<DateTime?> confirmTest() async => timeOf(
    (await _post('/v1/staff/alerts/test/confirm', <String, Object?>{
      'device_uuid': _device(),
    }))['alert_ready_at'],
  );

  Future<void> receipts({
    required bool channelEnabled,
    required List<ReceiptItem> items,
  }) async {
    await _post('/v1/staff/alerts/receipts', <String, Object?>{
      'device_uuid': _device(),
      'channel_enabled': channelEnabled,
      'items': <Json>[for (final ReceiptItem i in items) i.toJson()],
    });
  }

  Future<AlertPreferences> preferences() async =>
      AlertPreferences.fromJson(await _get('/v1/me/order-alert-subscriptions'));

  Future<AlertPreferences> savePreferences(
    List<AlertSubscription> subscriptions,
  ) async => AlertPreferences.fromJson(
    await _put('/v1/me/order-alert-subscriptions', <String, Object?>{
      'subscriptions': <Json>[
        for (final AlertSubscription s in subscriptions) s.toJson(),
      ],
    }),
  );

  /// Exactly one of the two is written: [minutes], or `until` (`null`: back at work).
  Future<DateTime?> away({int? minutes, DateTime? until}) async => timeOf(
    (await _put(
      '/v1/me/order-alert-away',
      minutes != null
          ? <String, Object?>{'minutes': minutes}
          : <String, Object?>{'until': until == null ? null : isoUtc(until)},
    ))['away_until'],
  );

  // --- today, and the SMS of the alarm -------------------------------------------------------------------------

  Future<TodaySummary> today({int? branchId}) async =>
      TodaySummary.tryParse(
        await _get(
          '/v1/partner/today',
          query: <String, Object?>{'branch_id': ?branchId},
        ),
      ) ??
      (throw const PartnerException(failure: ApiFailure.unexpected));

  /// The store's yesterday: the server chooses the day, by the hour its business day begins.
  Future<DayStory> dayStory({int? branchId}) async =>
      DayStory.tryParse(
        await _get(
          '/v1/owner/reports/day-story',
          query: <String, Object?>{'branch_id': ?branchId},
        ),
      ) ??
      (throw const PartnerException(failure: ApiFailure.unexpected));

  static const String _smsPath = '/v1/partner/alert-settings';

  Future<SmsSettings> smsSettings(int branchId) async => _sms(
    await _get(_smsPath, query: <String, Object?>{'branch_id': branchId}),
  );

  Future<SmsSettings> setSmsEnabled(int branchId, bool enabled) async => _sms(
    await _put(_smsPath, <String, Object?>{
      'branch_id': branchId,
      'sms_enabled': enabled,
    }),
  );

  Future<SmsCode> sendSmsCode(int branchId, String phone) async =>
      SmsCode.fromJson(
        await _post('$_smsPath/sms-phones', <String, Object?>{
          'branch_id': branchId,
          'phone': phone,
        }),
      );

  Future<SmsSettings> confirmSmsPhone(
    int branchId,
    String phone,
    String code,
  ) async => _sms(
    await _post('$_smsPath/sms-phones/confirm', <String, Object?>{
      'branch_id': branchId,
      'phone': phone,
      'code': code,
    }),
  );

  Future<SmsSettings> removeSmsPhone(int branchId, int n) async => _sms(
    _data(
      await _send(
        () => dio.delete<Object?>(
          '$_smsPath/sms-phones/$n',
          queryParameters: <String, Object?>{'branch_id': branchId},
          options: _options(),
        ),
      ),
    ),
  );

  static SmsSettings _sms(Json data) =>
      SmsSettings.tryParse(data) ??
      (throw const PartnerException(failure: ApiFailure.unexpected));

  // --- the store room: a stock-in from photos of its paper (docs/STOCK_PHOTO.md) ---------------------------------

  /// What is switched on for the store.
  Future<Set<String>> features() async => <String>{
    for (final MapEntry<String, Object?> f
        in (jsonOf((await _get('/v1/features'))['features']) ??
                const <String, Object?>{})
            .entries)
      if (f.value == true) f.key,
  };

  static const String _imports = '/v1/owner/stock/imports';

  /// The person's own import that is not over; `null`: none.
  Future<StockImport?> openStockImport(int branchId) async {
    final Object? data = await _raw(
      '$_imports/open',
      query: <String, Object?>{'branch_id': branchId},
    );
    return data == null ? null : _import(data);
  }

  Future<StockImport> stockImport(int id) async =>
      _import(await _raw('$_imports/$id'));

  Future<StockImport> startStockImport(
    int branchId,
    List<Uint8List> photos,
    String key,
  ) async => _import(
    await _upload(
      _imports,
      () => FormData()
        ..fields.add(MapEntry<String, String>('branch_id', '$branchId'))
        ..files.addAll(<MapEntry<String, MultipartFile>>[
          for (final (int i, Uint8List photo) in photos.indexed)
            MapEntry<String, MultipartFile>('photos[]', _jpeg(photo, i + 1)),
        ]),
      key: key,
    ),
  );

  Future<void> replaceStockPhoto(int id, int n, Uint8List photo) => _upload(
    '$_imports/$id/photos/$n',
    () => FormData()
      ..files.add(MapEntry<String, MultipartFile>('photo', _jpeg(photo, n))),
  );

  Future<void> removeStockPhoto(int id, int n) =>
      _delete('$_imports/$id/photos/$n');

  Future<void> discardStockImport(int id) => _delete('$_imports/$id');

  /// The photo itself.
  Future<Uint8List> stockPhoto(int id, int n) async {
    final Response<Object?> r = await _send(
      () => dio.get<Object?>(
        '$_imports/$id/photos/$n',
        options: _options().copyWith(responseType: ResponseType.bytes),
      ),
      isPicture: true,
    );
    return Uint8List.fromList(r.data! as List<int>);
  }

  /// `already`: it was applied before this request.
  Future<({StockResult result, bool already})> applyStockImport(
    int id,
    Json body,
    String key,
  ) async {
    final Json data = await _postWith('$_imports/$id/apply', body, key);
    final StockResult? result = StockResult.tryParse(data);
    if (result == null) {
      throw const PartnerException(failure: ApiFailure.unexpected);
    }
    return (result: result, already: boolOf(data['already']));
  }

  Future<ReceiptPage> stockReceipts(int branchId, {String? cursor}) async {
    final Json data = await _get(
      '/v1/owner/stock/receipts',
      query: <String, Object?>{'branch_id': branchId, 'cursor': ?cursor},
    );
    if (data['receipts'] is! List) {
      throw const PartnerException(failure: ApiFailure.unexpected);
    }
    return ReceiptPage(<StockReceipt>[
      for (final Json r in jsonListOf(data['receipts']))
        ?StockReceipt.tryParse(r),
    ], nextCursor: stringOf(data['next_cursor']));
  }

  Future<StockReceipt> stockReceipt(String uuid) async =>
      StockReceipt.tryParse(await _get('/v1/owner/stock/receipts/$uuid')) ??
      (throw const PartnerException(failure: ApiFailure.unexpected));

  /// What a line may be: the store's ingredients that have a unit.
  Future<List<StockTarget>> stockIngredients(int branchId) async =>
      <StockTarget>[
        for (final Json i in jsonListOf(
          (await _get(
            '/v1/owner/stock/balances',
            query: <String, Object?>{'branch_id': branchId},
          ))['balances'],
        ))
          if (!boolOf(i['archived']))
            ?StockTarget.tryParse(<String, Object?>{
              'id': i['ingredient_id'] ?? 0,
              'name': i['name'],
              'base': i['base_unit'],
            }),
      ];

  static StockImport _import(Object? data) =>
      StockImport.tryParse(data) ??
      (throw const PartnerException(failure: ApiFailure.unexpected));

  static MultipartFile _jpeg(Uint8List photo, int n) => MultipartFile.fromBytes(
    photo,
    filename: '$n.jpg',
    contentType: DioMediaType('image', 'jpeg'),
  );

  /// A few megabytes over a phone's connection take their time.
  static const Duration _uploadTime = Duration(minutes: 3);

  Future<Object?> _upload(
    String path,
    FormData Function() form, {
    String? key,
  }) async => jsonOf(
    (await _send(
      () => dio.post<Object?>(
        path,
        data: form(),
        options: _options(key: key)
            .copyWith(sendTimeout: _uploadTime, receiveTimeout: _uploadTime),
      ),
    )).data,
  )?['data'];

  // --- phones --------------------------------------------------------------------------------------------------

  Future<List<PartnerPhone>> devices() async {
    final Response<Object?> r = await _send(
      () => dio.get<Object?>('/v1/devices', options: _options()),
    );
    final String? mine = client.auth.user?.deviceUuid;
    return <PartnerPhone>[
      for (final Json d in jsonListOf(jsonOf(r.data)!['data']))
        PartnerPhone.fromJson(d, mine: mine),
    ];
  }

  Future<void> removeDevice(String uuid) => _send(
    () => dio.delete<Object?>('/v1/devices/$uuid', options: _options()),
  );

  Future<void> pushToken(String? token) => _put(
    '/v1/devices/${_device()}/push-token',
    <String, Object?>{'push_token': token},
  );

  // --- plumbing -----------------------------------------------------------------------------------------------

  String _device() =>
      client.auth.user?.deviceUuid ?? (throw PartnerException.ended);

  PartnerOrder _order(Json data) =>
      PartnerOrder.tryParse(data) ??
      (throw const PartnerException(failure: ApiFailure.unexpected));

  /// The request belongs to the session it was made for: it never leaves with the token of the person who signed in
  /// since ([userSessionExtraKey]).
  Options _options({String? key, String? etag}) {
    if (!open || client.auth.user == null) throw PartnerException.ended;
    return Options(
      headers: <String, Object?>{'Idempotency-Key': ?key},
      extra: <String, Object?>{
        userSessionExtraKey: client.auth.userSessionId,
        _etagExtra: ?etag,
      },
    );
  }

  Future<Json> _get(String path, {Json? query}) async => _data(
    await _send(
      () => dio.get<Object?>(path, queryParameters: query, options: _options()),
    ),
  );

  /// `data` as it is, `null` too.
  Future<Object?> _raw(String path, {Json? query}) async => jsonOf(
    (await _send(
      () => dio.get<Object?>(path, queryParameters: query, options: _options()),
    )).data,
  )!['data'];

  Future<void> _delete(String path) =>
      _send(() => dio.delete<Object?>(path, options: _options()));

  /// The answer of a route whose `data` is a list.
  Future<List<Object?>> _list(String path, {Json? query}) async {
    final Object? rows = jsonOf(
      (await _send(
        () =>
            dio.get<Object?>(path, queryParameters: query, options: _options()),
      )).data,
    )!['data'];
    return rows is List
        ? rows
        : throw const PartnerException(failure: ApiFailure.unexpected);
  }

  StoreBranch _branch(Json data) =>
      StoreBranch.tryParse(data) ??
      (throw const PartnerException(failure: ApiFailure.unexpected));

  Future<Json> _post(String path, [Json? body]) => _postWith(path, body, null);

  Future<Json> _postWith(String path, Json? body, String? key) async => _data(
    await _send(
      () => dio.post<Object?>(
        path,
        data: body,
        options: _options(key: key),
      ),
    ),
  );

  Future<Json> _put(String path, Json body) async => _data(
    await _send(() => dio.put<Object?>(path, data: body, options: _options())),
  );

  Future<Response<Object?>> _send(
    Future<Response<Object?>> Function() request, {
    bool isPicture = false,
  }) async {
    final int session = client.auth.userSessionId;
    final Response<Object?> r;
    try {
      r = await request();
    } on Object catch (e) {
      throw _failure(e, session);
    }
    if (isPicture) {
      // A Wi-Fi sign-in page has bytes too
      final Object? bytes = r.data;
      if (bytes is! List<int> || bytes.length < 2 || bytes.first != 0xFF) {
        throw const PartnerException(failure: ApiFailure.unexpected);
      }
    } else if (r.statusCode != 304) {
      final Json? body = jsonOf(r.data);
      if (body == null || body['success'] != true) {
        throw PartnerException(
          failure: ApiFailure.unexpected,
          statusCode: r.statusCode,
        );
      }
    }
    // The answer came after the person changed: it is not the present one's
    if (!open || client.auth.userSessionId != session) {
      throw PartnerException.ended;
    }
    return r;
  }

  /// A 401 is the end of the session only when the refresh said so (the user is dropped) or when the request was
  /// refused again with a fresh token. A refresh without an answer proves nothing: it is tried again.
  PartnerException _failure(Object error, int session) {
    final PartnerException e = PartnerException.from(error);
    if (!open) return PartnerException.ended;
    final bool dropped = client.auth.user == null;
    if (!dropped && client.auth.userSessionId != session) {
      return PartnerException.ended;
    }
    if (e.failure != ApiFailure.unauthorized) return e;
    final bool again =
        error is DioException &&
        error.requestOptions.extra['rizqim.retried'] == true;
    if (!dropped && !again) {
      return const PartnerException(
        failure: ApiFailure.network,
        statusCode: 401,
      );
    }
    onUnauthorized?.call();
    return e;
  }

  static Json _data(Response<Object?> r) =>
      jsonOf(jsonOf(r.data)?['data']) ?? const <String, Object?>{};
}

/// `YYYY-MM-DD` of the day as given (the store's day, which the screen chose).
String isoDay(DateTime d) =>
    '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}'
    '-${d.day.toString().padLeft(2, '0')}';

const String _etagExtra = 'partner.etag';
const String _sentExtra = 'partner.sent';

class _PartnerRequests extends Interceptor {
  _PartnerRequests(this.clock);

  final ServerClock clock;

  @override
  void onRequest(RequestOptions options, RequestInterceptorHandler handler) {
    options.extra[_sentExtra] = clock.elapsed;
    final Object? etag = options.extra[_etagExtra];
    if (etag != null) options.headers['If-None-Match'] = etag;
    handler.next(options);
  }

  @override
  void onResponse(
    Response<Object?> response,
    ResponseInterceptorHandler handler,
  ) {
    // The API answers with an object. A Wi-Fi sign-in page says 200 to everything: no code was sent, no token was taken,
    // and its clock is not the server's
    if (response.data case final String page when page.trim().isNotEmpty) {
      return handler.reject(
        DioException.badResponse(
          statusCode: response.statusCode ?? 0,
          requestOptions: response.requestOptions,
          response: response,
        ),
      );
    }
    // A body kept from before has its old times
    if (!isReplayed(response)) _time(response);
    handler.next(response);
  }

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) {
    final Response<Object?>? r = err.response;
    // Only the API's own refusals: a Wi-Fi sign-in page has a clock of its own
    if (r != null && r.data is Map) _time(r);
    handler.next(err);
  }

  void _time(Response<Object?> r) {
    final Object? sent = r.requestOptions.extra[_sentExtra];
    if (sent is! Duration) return;
    final Duration took = clock.elapsed - sent;
    final DateTime? exact = timeOf(
      jsonOf(jsonOf(r.data)?['data'])?['server_time'],
    );
    if (exact != null) return clock.observe(exact, took: took);
    final String? header = r.headers.value('date');
    if (header == null) return;
    try {
      // Whole seconds, cut off
      clock.observe(
        HttpDate.parse(header),
        took: took + const Duration(seconds: 1),
      );
    } on Exception {
      // Not a date: nothing learnt
    }
  }
}
