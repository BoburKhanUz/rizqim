import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:test/test.dart';

import 'support/fake_backend.dart';

/// Phase 7A, wave K0-A: phone + SMS code sign-in of a store staff account (docs/AUTH.md, section 1; the courier app
/// sends `account: staff`, `device.type: courier`).
void main() {
  const PhoneLoginDevice device = PhoneLoginDevice(
    type: PhoneLoginDevice.courier,
    name: 'Redmi Note 12',
    platform: 'android',
    appVersion: '0.1.0+1',
  );

  // Built at run time: nothing here is shaped like a real key
  final String access = 'access-${'a' * 8}';
  final String refresh = 'refresh-${'b' * 8}';

  Map<String, Object?> signedIn({
    String uuid = 'c0ffee00-0000-4000-8000-000000000001',
  }) => <String, Object?>{
    'token': access,
    'token_expires_at': '2027-01-01T10:15:00Z',
    'refresh_token': refresh,
    'refresh_token_expires_at': '2027-02-01T10:00:00Z',
    'user': <String, Object?>{
      'id': 41,
      'name': 'Sardor',
      'role': 'courier',
      'store_id': 7,
      'branch_id': 3,
    },
    'store': <String, Object?>{'id': 7, 'name': 'Osh markazi'},
    'sms_verification_required': true,
    'is_new_user': false,
    'device': <String, Object?>{
      'uuid': uuid,
      'type': 'courier',
      'name': 'Redmi Note 12',
    },
  };

  ({RizqimClient client, FakeAdapter adapter}) make(Handler handler) {
    final FakeAdapter adapter = FakeAdapter(handler);
    final RizqimClient client = RizqimClient(
      baseUrl: 'https://api.test/api',
      store: MemoryKeyValueStore(),
      dio: Dio()..httpClientAdapter = adapter,
      app: 'courier',
      appVersion: '0.1.0+1',
    );
    addTearDown(client.auth.dispose);
    return (client: client, adapter: adapter);
  }

  Map<String, Object?> bodyOf(RequestOptions o) =>
      (o.data as Map<Object?, Object?>).cast<String, Object?>();

  test('send-code posts the phone without a token and returns nothing of the answer', () async {
    final ({RizqimClient client, FakeAdapter adapter}) t = make(
      // a test server answers with the code itself: the client must not hand it on
      (RequestOptions o) => ok(<String, Object?>{'code': '123456'}),
    );
    await t.client.auth.remote.sendPhoneCode('+998901234567');
    final RequestOptions sent = t.adapter.requests.single;
    expect(sent.method, 'POST');
    expect(sent.uri.path, '/api/v1/auth/phone/send-code');
    expect(bodyOf(sent), <String, Object?>{'phone': '+998901234567'});
    expect(sent.headers.containsKey('Authorization'), isFalse);
  });

  test('verify signs a staff account in: body shape and the session', () async {
    final ({RizqimClient client, FakeAdapter adapter}) t = make(
      (RequestOptions o) => ok(signedIn()),
    );
    final PhoneSignIn result = await t.client.auth.remote.verifyPhoneCode(
      phone: '+998901234567',
      code: '123456',
      device: device,
    );
    final RequestOptions sent = t.adapter.requests.single;
    expect(sent.uri.path, '/api/v1/auth/phone/verify');
    expect(sent.headers.containsKey('Authorization'), isFalse);
    expect(bodyOf(sent), <String, Object?>{
      'phone': '+998901234567',
      'code': '123456',
      'account': 'staff',
      'device': <String, Object?>{
        'type': 'courier',
        'name': 'Redmi Note 12',
        'platform': 'android',
        'app_version': '0.1.0+1',
      },
    });
    expect(result.session.accessToken, access);
    expect(result.session.refreshToken, refresh);
    expect(result.session.deviceUuid, 'c0ffee00-0000-4000-8000-000000000001');
    expect(result.userId, 41);
    expect(result.userName, 'Sardor');
    expect(result.role, 'courier');
    expect(result.store?.id, 7);
    expect(result.store?.name, 'Osh markazi');
    expect(result.branchId, 3);
    // Tokens never reach a log through toString
    expect('$result', isNot(contains(access)));
    expect('$result', isNot(contains(refresh)));

    // The session is what AuthSession keeps and sends from then on
    await t.client.auth.signInUser(result.session);
    await t.client.dio.get<Object?>('/v1/courier/me');
    expect(t.adapter.requests.last.headers['Authorization'], 'Bearer $access');
  });

  test(
    'a known device sends its uuid and the push token when there is one',
    () async {
      final ({RizqimClient client, FakeAdapter adapter}) t = make(
        (RequestOptions o) =>
            ok(signedIn(uuid: 'c0ffee00-0000-4000-8000-000000000009')),
      );
      await t.client.auth.remote.verifyPhoneCode(
        phone: '+998901234567',
        code: '123456',
        device: const PhoneLoginDevice(
          type: PhoneLoginDevice.courier,
          uuid: 'c0ffee00-0000-4000-8000-000000000009',
          pushToken: 'push-1',
        ),
      );
      expect(bodyOf(t.adapter.requests.single)['device'], <String, Object?>{
        'type': 'courier',
        'uuid': 'c0ffee00-0000-4000-8000-000000000009',
        'push_token': 'push-1',
      });
    },
  );

  test(
    'several staff accounts: 409 carries the choice, select-account finishes',
    () async {
      final ({RizqimClient client, FakeAdapter adapter}) t = make((
        RequestOptions o,
      ) {
        if (o.uri.path.endsWith('/verify')) {
          return json(409, <String, Object?>{
            'success': false,
            'message': 'Bu raqam bir nechta hisobga biriktirilgan. Qaysi biriga kirishni tanlang.',
            'data': <String, Object?>{
              'reason': 'account_selection_required',
              'selection_token': 'ticket-1',
              'selection_expires_in': 300,
              'accounts': <Object?>[
                <String, Object?>{
                  'user_id': 41,
                  'name': 'Sardor',
                  'role': 'courier',
                  'role_label': 'Kuryer',
                  'store': <String, Object?>{'id': 7, 'name': 'Osh markazi'},
                  'branch': <String, Object?>{'id': 3, 'name': 'Chilonzor'},
                },
                <String, Object?>{
                  'user_id': 58,
                  'name': 'Sardor',
                  'role': 'manager',
                  'role_label': 'Menejer',
                  'store': <String, Object?>{'id': 9, 'name': 'Somsa uyi'},
                  'branch': null,
                },
              ],
            },
          });
        }
        return ok(signedIn());
      });

      AccountSelectionRequiredException? choice;
      try {
        await t.client.auth.remote.verifyPhoneCode(
          phone: '+998901234567',
          code: '123456',
          device: device,
        );
      } on AccountSelectionRequiredException catch (e) {
        choice = e;
      }
      expect(choice, isNotNull);
      expect(choice!.statusCode, 409);
      expect(choice.reason, PhoneLoginReason.accountSelectionRequired);
      expect(choice.selectionToken, 'ticket-1');
      expect(choice.expiresIn, const Duration(seconds: 300));
      expect(choice.accounts.map((PhoneAccount a) => a.userId), <int>[41, 58]);
      expect(choice.accounts.first.roleLabel, 'Kuryer');
      expect(choice.accounts.first.store?.name, 'Osh markazi');
      expect(choice.accounts.first.branch?.name, 'Chilonzor');
      expect(choice.accounts.last.branch, isNull);
      // an old handler still catches it
      expect(choice, isA<ApiException>());

      final PhoneSignIn result = await t.client.auth.remote.selectPhoneAccount(
        selectionToken: choice.selectionToken,
        userId: 41,
        device: device,
      );
      final RequestOptions sent = t.adapter.requests.last;
      expect(sent.uri.path, '/api/v1/auth/phone/select-account');
      expect(sent.headers.containsKey('Authorization'), isFalse);
      expect(bodyOf(sent), <String, Object?>{
        'selection_token': 'ticket-1',
        'user_id': 41,
        'device': <String, Object?>{
          'type': 'courier',
          'name': 'Redmi Note 12',
          'platform': 'android',
          'app_version': '0.1.0+1',
        },
      });
      expect(result.userId, 41);
    },
  );

  // Stage 2 of docs/PHASE8_COURIERS_PLAN.md (docs/FLEET_API.md): RIZQIM's own couriers have no store
  test(
    'fleet: the sign-in says so, and an account without a store is offered',
    () async {
      final ({RizqimClient client, FakeAdapter adapter}) t = make(
        (RequestOptions o) => json(409, <String, Object?>{
          'success': false,
          'message': 'Tanlang.',
          'data': <String, Object?>{
            'reason': 'account_selection_required',
            'selection_token': 'ticket-1',
            'accounts': <Object?>[
              <String, Object?>{
                'user_id': 90,
                'name': 'Sardor',
                'role': 'fleet_courier',
                'role_label': 'RIZQIM kuryeri',
                'store': null,
                'branch': null,
              },
            ],
          },
        }),
      );
      AccountSelectionRequiredException? choice;
      try {
        await t.client.auth.remote.verifyPhoneCode(
          phone: '+998901234567',
          code: '123456',
          device: device,
          fleet: true,
        );
      } on AccountSelectionRequiredException catch (e) {
        choice = e;
      }
      expect(bodyOf(t.adapter.requests.single)['fleet'], isTrue);
      expect(choice!.accounts.single.userId, 90);
      expect(choice.accounts.single.store, isNull);
      expect(choice.accounts.single.roleLabel, 'RIZQIM kuryeri');
    },
  );

  test('the session keeps the role over a restart and a refresh', () async {
    final MemoryKeyValueStore secure = MemoryKeyValueStore();
    RizqimClient open() {
      final RizqimClient client = RizqimClient(
        baseUrl: 'https://api.test/api',
        store: secure,
        dio: Dio()
          ..httpClientAdapter = FakeAdapter((RequestOptions o) {
            final Map<String, Object?> data = signedIn();
            if (o.uri.path.endsWith('/refresh')) {
              // A server that does not name the person again
              return ok(data..remove('user'));
            }
            return ok(
              data
                ..['store'] = null
                ..['user'] = <String, Object?>{
                  'id': 90,
                  'name': 'Sardor',
                  'role': 'fleet_courier',
                  'store_id': null,
                },
            );
          }),
      );
      addTearDown(client.auth.dispose);
      return client;
    }

    final RizqimClient first = open();
    final PhoneSignIn signIn = await first.auth.remote.verifyPhoneCode(
      phone: '+998901234567',
      code: '123456',
      device: device,
      fleet: true,
    );
    expect(signIn.store, isNull);
    expect(signIn.session.role, 'fleet_courier');
    await first.auth.signInUser(signIn.session);
    await first.auth.refresh();
    expect(first.auth.user!.role, 'fleet_courier');

    final RizqimClient second = open();
    await second.auth.restore();
    expect(second.auth.user!.role, 'fleet_courier');
  });

  test('a 409 without a usable choice stays a plain ApiException', () async {
    final ({RizqimClient client, FakeAdapter adapter}) t = make(
      (RequestOptions o) =>
          refuse(409, 'x', reason: 'account_selection_required'),
    );
    await expectLater(
      t.client.auth.remote.verifyPhoneCode(
        phone: '+998901234567',
        code: '123456',
        device: device,
      ),
      throwsA(
        isA<ApiException>()
            .having(
              (ApiException e) => e is AccountSelectionRequiredException,
              'typed',
              isFalse,
            )
            .having((ApiException e) => e.statusCode, 'status', 409),
      ),
    );
  });

  test('refusals keep their reason: not a staff phone, wrong code, too many attempts', () async {
    final List<ResponseBody> answers = <ResponseBody>[
      refuse(
        403,
        "Bu raqam hech qaysi do'kon xodimiga biriktirilmagan.",
        reason: 'staff_account_not_found',
      ),
      refuse(422, "Tasdiqlash kodi noto'g'ri yoki muddati tugagan."),
      refuse(
        429,
        "Juda ko'p urinish.",
        headers: <String, List<String>>{
          'retry-after': <String>['60'],
        },
      ),
      refuse(422, 'x', reason: 'selection_invalid'),
    ];
    final ({RizqimClient client, FakeAdapter adapter}) t = make(
      (RequestOptions o) => answers.removeAt(0),
    );
    Future<PhoneSignIn> verify() => t.client.auth.remote.verifyPhoneCode(
      phone: '+998901234567',
      code: '000000',
      device: device,
    );

    await expectLater(
      verify(),
      throwsA(
        isA<ApiException>()
            .having((ApiException e) => e.statusCode, 'status', 403)
            .having(
              (ApiException e) => e.reason,
              'reason',
              PhoneLoginReason.staffAccountNotFound,
            ),
      ),
    );
    await expectLater(
      verify(),
      throwsA(
        isA<ApiException>()
            .having((ApiException e) => e.statusCode, 'status', 422)
            .having(
              (ApiException e) => e.message,
              'message',
              contains("noto'g'ri"),
            ),
      ),
    );
    await expectLater(
      t.client.auth.remote.sendPhoneCode('+998901234567'),
      throwsA(
        isA<ApiException>()
            .having((ApiException e) => e.isRateLimited, 'limited', isTrue)
            .having(
              (ApiException e) => e.retryAfter,
              'wait',
              const Duration(seconds: 60),
            ),
      ),
    );
    await expectLater(
      t.client.auth.remote.selectPhoneAccount(
        selectionToken: 'old',
        userId: 41,
        device: device,
      ),
      throwsA(
        isA<ApiException>().having(
          (ApiException e) => e.reason,
          'reason',
          PhoneLoginReason.selectionInvalid,
        ),
      ),
    );
  });

  test(
    '426 app_outdated at sign-in is the typed exception with the download link',
    () async {
      final ({RizqimClient client, FakeAdapter adapter}) t = make(
        (RequestOptions o) => json(426, <String, Object?>{
          'success': false,
          'message': 'Ilova eskirgan, yangilang.',
          'data': <String, Object?>{
            'reason': 'app_outdated',
            'current': '0.1.0+1',
            'minimum': '0.2.0+4',
            'url': 'https://pos.rizqim.uz/files/courier/android/a.apk',
          },
        }),
      );
      await expectLater(
        t.client.auth.remote.verifyPhoneCode(
          phone: '+998901234567',
          code: '123456',
          device: device,
        ),
        throwsA(
          isA<AppOutdatedException>()
              .having(
                (AppOutdatedException e) => e.minimum,
                'minimum',
                '0.2.0+4',
              )
              .having(
                (AppOutdatedException e) => e.url,
                'url',
                endsWith('/a.apk'),
              ),
        ),
      );
    },
  );

  test('an answer without the refresh token is refused, and the error holds no part of it', () async {
    final ({RizqimClient client, FakeAdapter adapter}) t = make(
      // what the server answers when no `device` reached it: a plain token only
      (RequestOptions o) => ok(<String, Object?>{
        'token': access,
        'user': <String, Object?>{
          'id': 41,
          'name': 'Sardor',
          'role': 'courier',
        },
      }),
    );
    try {
      await t.client.auth.remote.verifyPhoneCode(
        phone: '+998901234567',
        code: '123456',
        device: device,
      );
      fail('must throw');
    } on ApiException catch (e) {
      expect(e.isUnexpectedResponse, isTrue);
      expect(e.isNetworkError, isFalse);
      expect('$e', isNot(contains(access)));
      expect(jsonEncode(e.errors), isNot(contains(access)));
    }
  });

  test(
    'a phone that is not +998 and nine digits never reaches the server',
    () async {
      final ({RizqimClient client, FakeAdapter adapter}) t = make(
        (RequestOptions o) => ok(<String, Object?>{}),
      );
      for (final String bad in <String>[
        '901234567',
        '+99890123456',
        '+7 900 123 45 67',
        '',
      ]) {
        expect(
          () => t.client.auth.remote.sendPhoneCode(bad),
          throwsA(isA<InvalidPhoneException>()),
        );
      }
      expect(t.adapter.requests, isEmpty);
      expect(
        PhoneLoginDevice.normalizePhone(' +998 (90) 123-45-67 '),
        '+998901234567',
      );
      expect(PhoneLoginDevice.normalizePhone('90 123 45 67'), isNull);
    },
  );
}
