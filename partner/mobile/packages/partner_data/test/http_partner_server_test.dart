import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

/// Answers from a table and records what was asked: no network.
class StubAdapter implements HttpClientAdapter {
  final List<RequestOptions> requests = <RequestOptions>[];
  final List<Object?> bodies = <Object?>[];
  final Map<String, (int, Object?)> answers = <String, (int, Object?)>{};

  /// The `Date` header of every answer; `null`: none.
  String? date;

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    bodies.add(options.data);
    final (int status, Object? data) =
        answers['${options.method} ${options.path}'] ??
        (
          200,
          <String, Object?>{'success': true, 'message': 'OK', 'data': null},
        );
    return ResponseBody.fromString(
      jsonEncode(data),
      status,
      headers: <String, List<String>>{
        'content-type': <String>['application/json'],
        'date': ?(date == null ? null : <String>[date!]),
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

Object ok(Object? data) => <String, Object?>{
  'success': true,
  'message': 'OK',
  'data': data,
};

const String uuid = '3f0c9a52-6f5e-4d8b-9a55-0b1c2d3e4f50';

Future<(HttpPartnerServer, StubAdapter, RizqimClient)> server({
  bool signedIn = true,
}) async {
  final StubAdapter adapter = StubAdapter();
  final Dio dio = Dio()..httpClientAdapter = adapter;
  final RizqimClient client = RizqimClient(
    baseUrl: 'https://api.test.invalid/api',
    store: MemoryKeyValueStore(),
    app: 'partner',
    appVersion: '0.1.0+1',
    dio: dio,
  );
  if (signedIn) {
    await client.auth.signInUser(
      UserSession(
        accessToken: 'access',
        accessExpiresAt: DateTime.now().add(const Duration(hours: 1)),
        refreshToken: 'refresh',
        refreshExpiresAt: DateTime.now().add(const Duration(days: 30)),
        deviceUuid: uuid,
      ),
    );
  }
  return (HttpPartnerServer(client), adapter, client);
}

void main() {
  test('every alert call goes to the path and body of plan 6.2', () async {
    final (HttpPartnerServer api, StubAdapter http, _) = await server();
    expect(api.isFake, isFalse);
    expect(api.deviceUuid, uuid);
    await api.registerPushToken('fcm-token');
    await api.ack(41);
    await api.mute(41);
    await api.requestTest();
    await api.confirmTest();
    await api.sendReceipts(
      channelEnabled: false,
      items: <ReceiptItem>[
        ReceiptItem(
          alertId: 41,
          seq: 2,
          receivedAt: DateTime.utc(2027, 1, 1, 12),
          shown: true,
          priority: 'high',
          dnd: false,
        ),
      ],
    );
    await api.setAway(DateTime.utc(2027, 1, 2));
    await api.setAway(null);
    expect(
      <String>[
        for (final RequestOptions r in http.requests) '${r.method} ${r.path}',
      ],
      <String>[
        'PUT /v1/devices/$uuid/push-token',
        'POST /v1/staff/alerts/41/ack',
        'POST /v1/staff/alerts/41/mute',
        'POST /v1/staff/alerts/test',
        'POST /v1/staff/alerts/test/confirm',
        'POST /v1/staff/alerts/receipts',
        'PUT /v1/me/order-alert-away',
        'PUT /v1/me/order-alert-away',
      ],
    );
    expect(http.bodies, <Object?>[
      <String, Object?>{'push_token': 'fcm-token'},
      null,
      <String, Object?>{'device_uuid': uuid},
      null,
      <String, Object?>{'device_uuid': uuid},
      <String, Object?>{
        'device_uuid': uuid,
        'channel_enabled': false,
        'items': <Object?>[
          <String, Object?>{
            'alert_id': 41,
            'seq': 2,
            'received_at': '2027-01-01T12:00:00.000Z',
            'clock': 'phone',
            'shown': true,
            'priority': 'high',
            'dnd': false,
          },
        ],
      },
      <String, Object?>{'until': '2027-01-02T00:00:00.000Z'},
      <String, Object?>{'until': null},
    ]);
    // the session's token and the app's name go with every call
    for (final RequestOptions r in http.requests) {
      expect(r.headers['Authorization'], 'Bearer access');
      expect(r.headers['X-Rizqim-App'], 'partner');
    }
  });

  test(
    'open alerts: the plan\'s rows are read, a bad row is skipped',
    () async {
      final (HttpPartnerServer api, StubAdapter http, _) = await server();
      final Map<String, Object?> row = <String, Object?>{
        'id': 41,
        'order_uuid': '0b9c2f6e-1d2a-4c3b-9e8f-a1b2c3d4e5f6',
        'short_code': 'A12',
        'store_id': 7,
        'branch_id': 3,
        'kind': 'accept',
        'state': 'ringing',
        'started_at': '2027-01-01T12:00:00Z',
        'ring_until': '2027-01-01T12:10:00Z',
        'tier': 1,
        'type': 'delivery',
        'paid': true,
        'version': 4,
      };
      http.answers['GET /v1/staff/alerts'] = (
        200,
        ok(<Object?>[
          row,
          <String, Object?>{'id': 'x'},
          'rubbish',
          null,
        ]),
      );
      final OpenAlert alert = (await api.openAlerts(branchId: 3)).single;
      expect(http.requests.single.queryParameters, <String, Object?>{
        'branch_id': 3,
      });
      expect(
        <Object?>[
          alert.id,
          alert.shortCode,
          alert.kind,
          alert.tier,
          alert.paid,
        ],
        <Object?>[41, 'A12', 'accept', 1, true],
      );
      expect(alert.needsDecision, isTrue);
      expect(alert.ringUntil, DateTime.utc(2027, 1, 1, 12, 10));
      // the list may also come wrapped
      http.answers['GET /v1/staff/alerts'] = (
        200,
        ok(<String, Object?>{
          'alerts': <Object?>[row],
        }),
      );
      expect(await api.openAlerts(branchId: 3), hasLength(1));
    },
  );

  test('subscriptions are read and written', () async {
    final (HttpPartnerServer api, StubAdapter http, _) = await server();
    final Object answer = ok(<Object?>[
      <String, Object?>{'branch_id': null, 'mode': 'ring'},
      <String, Object?>{'branch_id': 3, 'mode': null},
      <String, Object?>{'branch_id': 4, 'mode': 'loud'},
    ]);
    http.answers['GET /v1/me/order-alert-subscriptions'] = (200, answer);
    http.answers['PUT /v1/me/order-alert-subscriptions'] = (200, answer);
    const List<AlertSubscription> expected = <AlertSubscription>[
      AlertSubscription(mode: 'ring'),
      AlertSubscription(branchId: 3),
    ];
    expect(await api.subscriptions(), expected);
    expect(await api.saveSubscriptions(expected), expected);
    expect(http.bodies.last, <String, Object?>{
      'subscriptions': <Object?>[
        <String, Object?>{'branch_id': null, 'mode': 'ring'},
        <String, Object?>{'branch_id': 3, 'mode': null},
      ],
    });
  });

  test('an alert without a branch has none: never branch 0', () async {
    final (HttpPartnerServer api, StubAdapter http, _) = await server();
    http.answers['GET /v1/staff/alerts'] = (
      200,
      ok(<String, Object?>{
        'alerts': <Object?>[
          for (final Object? branch in <Object?>[null, 3, 'x'])
            <String, Object?>{
              'id': 41,
              'order_uuid': '0b9c2f6e-1d2a-4c3b-9e8f-a1b2c3d4e5f6',
              'branch_id': branch,
            },
        ],
      }),
    );
    expect(
      <int?>[
        for (final OpenAlert a in await api.openAlerts(branchId: 3)) a.branchId,
      ],
      <int?>[null, 3, null],
    );
  });

  test('away for a length: minutes by the server\'s clock', () async {
    final (HttpPartnerServer api, StubAdapter http, _) = await server();
    http.answers['PUT /v1/me/order-alert-away'] = (
      200,
      ok(<String, Object?>{'away_until': '2027-01-15T10:00:00.000Z'}),
    );
    expect(
      await api.setAwayFor(const Duration(hours: 2)),
      DateTime.utc(2027, 1, 15, 10),
    );
    // a part of a minute is a whole one: "away" never ends before the person said
    await api.setAwayFor(const Duration(seconds: 90));
    expect(http.bodies, <Object?>[
      <String, Object?>{'minutes': 120},
      <String, Object?>{'minutes': 2},
    ]);
  });

  test('the test alert answers how many phones it goes to', () async {
    final (HttpPartnerServer api, StubAdapter http, _) = await server();
    http.answers['POST /v1/staff/alerts/test'] = (
      200,
      ok(<String, Object?>{
        'send_at': '2027-01-15T08:00:15.000Z',
        'devices': 0,
      }),
    );
    expect(await api.requestTest(), 0);
    http.answers['POST /v1/staff/alerts/test'] = (200, ok(null));
    expect(await api.requestTest(), isNull);
  });

  test('saving subscriptions: refused for the last listener, with the '
      'branches', () async {
    final (HttpPartnerServer api, StubAdapter http, _) = await server();
    http.answers['PUT /v1/me/order-alert-subscriptions'] = (
      409,
      <String, Object?>{
        'success': false,
        'message': "Bu filialda boshqa xodim yo'q.",
        'data': <String, Object?>{
          'reason': 'last_listener',
          'branches': <Object?>[
            <String, Object?>{'id': 12, 'name': 'Chilonzor'},
            'rubbish',
          ],
        },
      },
    );
    await expectLater(
      api.saveSubscriptions(const <AlertSubscription>[
        AlertSubscription(branchId: 12, mode: 'off'),
      ]),
      throwsA(
        isA<ApiException>()
            .having((ApiException e) => e.statusCode, 'status', 409)
            .having(
              (ApiException e) => e.reason,
              'reason',
              PartnerReason.lastListener,
            )
            .having(PartnerReason.branchesOf, 'branches', <String>[
              'Chilonzor',
            ]),
      ),
    );
    expect(PartnerReason.branchesOf(const ApiException(message: 'x')), isEmpty);
  });

  test('a refusal is an ApiException with the server\'s reason', () async {
    final (HttpPartnerServer api, StubAdapter http, _) = await server();
    http.answers['POST /v1/staff/alerts/41/ack'] = (
      422,
      <String, Object?>{
        'success': false,
        'message': 'Buyurtmani qabul qiling yoki rad eting.',
        'data': <String, Object?>{'reason': 'decision_required'},
      },
    );
    http.answers['PUT /v1/me/order-alert-away'] = (
      409,
      <String, Object?>{
        'success': false,
        'message': "Sizdan boshqa signal oluvchi yo'q.",
        'data': <String, Object?>{'reason': 'last_listener'},
      },
    );
    await expectLater(
      api.ack(41),
      throwsA(
        isA<ApiException>()
            .having((ApiException e) => e.statusCode, 'status', 422)
            .having(
              (ApiException e) => e.reason,
              'reason',
              PartnerReason.decisionRequired,
            ),
      ),
    );
    await expectLater(
      api.setAway(DateTime.utc(2027)),
      throwsA(
        isA<ApiException>().having(
          (ApiException e) => e.reason,
          'reason',
          PartnerReason.lastListener,
        ),
      ),
    );
  });

  test(
    'signed out: a call that needs the device is refused before any request',
    () async {
      final (HttpPartnerServer api, StubAdapter http, _) = await server(
        signedIn: false,
      );
      expect(api.deviceUuid, isNull);
      await expectLater(api.mute(1), throwsA(isA<ApiException>()));
      await expectLater(
        api.registerPushToken('t'),
        throwsA(isA<ApiException>()),
      );
      expect(http.requests, isEmpty);
    },
  );

  test('the receipts answer gives the server\'s time: its own field, else the Date header', () async {
    final (HttpPartnerServer api, StubAdapter http, _) = await server();
    Future<ServerTime?> ask() =>
        api.sendReceipts(channelEnabled: true, items: const <ReceiptItem>[]);
    // nothing to read a time from
    expect(await ask(), isNull);
    // an empty list is a call of its own
    expect(http.bodies.last, <String, Object?>{
      'device_uuid': uuid,
      'channel_enabled': true,
      'items': <Object?>[],
    });
    http.date = 'Sun, 27 Dec 2026 05:15:07 GMT';
    ServerTime? time = await ask();
    expect(time!.time, DateTime.utc(2026, 12, 27, 5, 15, 7));
    expect(time.source, ServerTime.dateHeader);
    // the field wins: it has milliseconds
    http.answers['POST /v1/staff/alerts/receipts'] = (
      200,
      ok(<String, Object?>{'server_time': '2026-12-27T10:15:07.250+05:00'}),
    );
    time = await ask();
    expect(time!.time, DateTime.utc(2026, 12, 27, 5, 15, 7, 250));
    expect(time.source, ServerTime.field);
    // a field without a zone, or one that is no time, is not believed: the header it is
    for (final Object? bad in <Object?>[
      '2026-12-27T10:15:07',
      'now',
      5,
      null,
    ]) {
      http.answers['POST /v1/staff/alerts/receipts'] = (
        200,
        ok(<String, Object?>{'server_time': bad}),
      );
      expect((await ask())!.source, ServerTime.dateHeader, reason: '$bad');
    }
    http.date = 'yesterday';
    expect(await ask(), isNull);
  });

  test('more than 50 receipts are never sent', () async {
    final (HttpPartnerServer api, StubAdapter http, _) = await server();
    final ReceiptItem item = ReceiptItem(
      alertId: 1,
      seq: 1,
      receivedAt: DateTime.utc(2027),
      shown: true,
      priority: 'high',
      dnd: false,
    );
    expect(
      () => api.sendReceipts(
        channelEnabled: true,
        items: List<ReceiptItem>.filled(51, item),
      ),
      throwsArgumentError,
    );
    expect(http.requests, isEmpty);
  });

  test('sign-in is the partner app\'s device and stores the session', () async {
    final (HttpPartnerServer api, StubAdapter http, RizqimClient client) =
        await server(signedIn: false);
    http.answers['POST /v1/auth/phone/verify'] = (
      200,
      ok(<String, Object?>{
        'token': 'access-2',
        'token_expires_at': '2099-01-01T00:00:00Z',
        'refresh_token': 'refresh-2',
        'refresh_token_expires_at': '2099-02-01T00:00:00Z',
        'device': <String, Object?>{'uuid': uuid},
        'user': <String, Object?>{'id': 5, 'name': 'Ali', 'role': 'manager'},
        'store': <String, Object?>{'id': 7, 'name': 'Osh markazi'},
      }),
    );
    await api.sendCode('+998901112233');
    final PartnerSignIn result = await api.verifyCode(
      phone: '+998901112233',
      code: '12345',
      device: const PartnerDevice(
        name: 'Redmi',
        appVersion: '0.1.0+1',
        pushToken: 'fcm-token',
      ),
    );
    expect(result.deviceUuid, uuid);
    expect(client.auth.user?.deviceUuid, uuid);
    expect(http.requests.last.path, '/v1/auth/phone/verify');
    final Map<Object?, Object?> body =
        http.bodies.last! as Map<Object?, Object?>;
    expect(body['account'], 'staff');
    expect(body['device'], <String, Object?>{
      'type': 'partner_mobile',
      'name': 'Redmi',
      'platform': 'android',
      'app_version': '0.1.0+1',
      'push_token': 'fcm-token',
    });
  });
}
