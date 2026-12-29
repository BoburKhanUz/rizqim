import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:test/test.dart';

/// Who gets the SMS of a branch's unanswered alarm.
void main() {
  final PartnerFixtures fixtures = PartnerFixtures();
  late FakePartnerServer server;
  late PartnerData data;
  const String phone = '+998930000009';

  setUp(() {
    server = FakePartnerServer();
    data = server.data();
    addTearDown(data.dispose);
  });

  Future<PartnerException> failure(Future<Object?> request) async {
    try {
      await request;
    } on PartnerException catch (e) {
      return e;
    }
    fail('it was answered');
  }

  Future<void> passMinute() async => server.advance(const Duration(minutes: 1));

  group('the model', () {
    test('on, the numbers masked, how many there may be', () {
      final SmsSettings s = SmsSettings.tryParse(
        fixtures.data('sms_phones.confirm'),
      )!;
      expect(s.branchId, 12);
      expect(s.enabled, isTrue);
      expect(s.maxPhones, 2);
      expect(s.isFull, isTrue);
      expect(s.phones.map((SmsPhone p) => (p.n, p.phone)), <(int, String)>[
        (1, '+99890*****67'),
        (2, '+99893*****09'),
      ]);
      expect(s.phones.first.verifiedAt, DateTime.utc(2027, 1, 10, 9, 12));
    });

    test('an answer that does not say whether SMS are on is none', () {
      expect(SmsSettings.tryParse(const <String, Object?>{}), isNull);
      for (final String key in <String>['sms_enabled', 'sms_phones']) {
        expect(
          SmsSettings.tryParse(
            fixtures.data('alert_settings.show')..remove(key),
          ),
          isNull,
          reason: key,
        );
      }
    });

    test('the code on its way', () {
      final SmsCode c = SmsCode.fromJson(fixtures.data('sms_phones.send'));
      expect(c.phone, '+99893*****09');
      expect(c.expiresIn, const Duration(minutes: 5));
      expect(c.resendIn, const Duration(minutes: 1));
      // Without the times: those of the contract, never "at once, again and again"
      final SmsCode bare = SmsCode.fromJson(const <String, Object?>{});
      expect(bare.resendIn, const Duration(minutes: 1));
      expect(bare.expiresIn, const Duration(minutes: 5));
    });

    test('a number is masked as the server does it', () {
      expect(maskPhone(phone), '+99893*****09');
      expect(maskPhone('+998900000067'), '+99890*****67');
    });
  });

  test('nobody changed anything: on, no numbers', () async {
    await server.signIn(data, staffId: 30);
    final SmsSettings s = await data.smsSettings.load(12);
    expect((s.enabled, s.phones.length, s.maxPhones), (true, 0, 2));
  });

  test('the fake answers in the shape of the contract', () async {
    server.smsSettings.add(12, '+998900000067');
    await server.signIn(data, staffId: 30);
    final Object? answer = (await data.client.dio.get<Object?>(
      '/v1/partner/alert-settings',
      queryParameters: <String, Object?>{'branch_id': 12},
    )).data;
    final Map<String, Object?> contract = fixtures.response(
      'alert_settings.show',
    );
    ((contract['data']! as Map<String, Object?>)['sms_phones']!
                as List<Object?>)
            .cast<Map<String, Object?>>()
            .single['verified_at'] =
        '2027-01-15T08:00:00.000Z';
    expect(answer, contract);
  });

  test('off and on again; the numbers stay', () async {
    server.smsSettings.add(12, phone);
    await server.signIn(data, staffId: 30);
    final SmsSettings off = await data.smsSettings.setEnabled(12, value: false);
    expect((off.enabled, off.phones.length), (false, 1));
    expect(server.smsSettings.of(12).enabled, isFalse);
    expect(
      (await data.smsSettings.setEnabled(12, value: true)).enabled,
      isTrue,
    );
  });

  test('a number is there only after its code', () async {
    await server.signIn(data, staffId: 30);
    final SmsCode sent = await data.smsSettings.sendCode(12, phone);
    expect(sent.phone, '+99893*****09');
    expect(server.smsSettings.of(12).phones, isEmpty);
    expect(
      (await failure(data.smsSettings.confirm(12, phone, '000000'))).reason,
      PartnerRefusal.codeInvalid,
    );
    expect(server.smsSettings.of(12).phones, isEmpty);
    final SmsSettings s = await data.smsSettings.confirm(
      12,
      phone,
      server.code,
    );
    expect(s.phones.single.phone, '+99893*****09');
    // The answer was lost and the phone asks again: the same, whatever the code
    expect(
      (await data.smsSettings.confirm(12, phone, '000000')).phones,
      hasLength(1),
    );
  });

  test('the code is over after five minutes, or after five tries', () async {
    await server.signIn(data, staffId: 30);
    await data.smsSettings.sendCode(12, phone);
    server.advance(const Duration(minutes: 5));
    expect(
      (await failure(data.smsSettings.confirm(12, phone, server.code))).reason,
      PartnerRefusal.codeExpired,
    );
    await data.smsSettings.sendCode(12, phone);
    for (int i = 0; i < 5; i++) {
      expect(
        (await failure(data.smsSettings.confirm(12, phone, '000000'))).reason,
        // The fifth one says that the tries are used up
        i < 4 ? PartnerRefusal.codeInvalid : PartnerRefusal.codeExpired,
      );
    }
    expect(
      (await failure(data.smsSettings.confirm(12, phone, server.code))).reason,
      PartnerRefusal.codeExpired,
    );
  });

  test('one code a minute, with the wait', () async {
    await server.signIn(data, staffId: 30);
    await data.smsSettings.sendCode(12, phone);
    server.advance(const Duration(seconds: 20));
    final PartnerException e = await failure(
      data.smsSettings.sendCode(12, phone),
    );
    expect(e.failure, ApiFailure.rateLimited);
    expect(e.retryAfter, const Duration(seconds: 40));
    server.advance(const Duration(seconds: 40));
    await data.smsSettings.sendCode(12, phone);
  });

  test('five an hour for one person: the wait is long then', () async {
    await server.signIn(data, staffId: 30);
    for (int i = 0; i < 5; i++) {
      await data.smsSettings.sendCode(12, '+99893000001$i');
      await passMinute();
    }
    final PartnerException e = await failure(
      data.smsSettings.sendCode(12, phone),
    );
    expect(e.failure, ApiFailure.rateLimited);
    expect(e.retryAfter, const Duration(minutes: 55));
  });

  test('a number that is there, and a third one', () async {
    server.smsSettings
      ..add(12, phone)
      ..add(12, '+998900000067');
    await server.signIn(data, staffId: 30);
    expect(
      (await failure(data.smsSettings.sendCode(12, phone))).reason,
      PartnerRefusal.phoneExists,
    );
    await passMinute();
    expect(
      (await failure(data.smsSettings.sendCode(12, '+998911111111'))).reason,
      PartnerRefusal.phoneLimit,
    );
  });

  test('a colleague was faster: the code is not spent', () async {
    server.smsSettings.add(12, '+998900000067');
    await server.signIn(data, staffId: 30);
    await data.smsSettings.sendCode(12, phone);
    server.smsSettings.add(12, '+998911111111');
    expect(
      (await failure(data.smsSettings.confirm(12, phone, server.code))).reason,
      PartnerRefusal.phoneLimit,
    );
    final SmsSettings now = await data.smsSettings.load(12);
    await data.smsSettings.remove(12, now.phones.first);
    final SmsSettings s = await data.smsSettings.confirm(
      12,
      phone,
      server.code,
    );
    // Into the first free place
    expect(s.phones.map((SmsPhone p) => p.n), <int>[1, 2]);
    expect(s.phones.first.phone, '+99893*****09');
  });

  test('removed by its place, the other number keeps its own', () async {
    server.smsSettings
      ..add(12, phone)
      ..add(12, '+998900000067');
    await server.signIn(data, staffId: 30);
    final SmsSettings before = await data.smsSettings.load(12);
    final SmsSettings s = await data.smsSettings.remove(
      12,
      before.phones.first,
    );
    expect(s.phones.single.n, 2);
    // Already gone: nothing happens
    expect(
      (await data.smsSettings.remove(12, before.phones.first)).phones.single.n,
      2,
    );
  });

  test('another number in the same place meanwhile is not removed', () async {
    server.smsSettings.add(12, phone);
    await server.signIn(data, staffId: 30);
    final SmsSettings seen = await data.smsSettings.load(12);
    // A colleague removed it and put another one there
    server.smsSettings.of(12).phones.clear();
    server
      ..advance(const Duration(seconds: 5))
      ..smsSettings.add(12, '+998911111111');
    final SmsSettings now = await data.smsSettings.remove(
      12,
      seen.phones.single,
    );
    expect(now.phones.single.phone, '+99891*****11');
    expect(server.smsSettings.of(12).phones, hasLength(1));
    expect(server.requestsTo('sms-phones', method: 'DELETE'), isEmpty);
  });

  test('a manager reads, only settings.manage changes', () async {
    server.smsSettings.add(12, phone);
    await server.signIn(data);
    expect(data.session.can(PartnerPermission.settingsManage), isFalse);
    final SmsSettings s = await data.smsSettings.load(12);
    expect(s.phones, hasLength(1));
    for (final Future<Object?> Function() change
        in <Future<Object?> Function()>[
          () => data.smsSettings.setEnabled(12, value: false),
          () => data.smsSettings.sendCode(12, '+998911111111'),
          () => data.smsSettings.confirm(12, '+998911111111', server.code),
          () => data.smsSettings.remove(12, s.phones.single),
        ]) {
      expect((await failure(change())).isForbidden, isTrue);
    }
    expect(server.smsSettings.of(12).enabled, isTrue);
  });

  test('a branch of another store is not found', () async {
    server
      ..addStore(id: 9)
      ..addBranch(id: 21, storeId: 9);
    await server.signIn(data, staffId: 30);
    expect(
      (await failure(data.smsSettings.load(21))).reason,
      PartnerRefusal.notFound,
    );
  });

  test('no answer of the server holds a whole number', () async {
    server.smsSettings.add(12, phone);
    await server.signIn(data, staffId: 30);
    final SmsSettings s = await data.smsSettings.load(12);
    expect(s.phones.single.phone, isNot(contains('0000')));
    expect('$s ${s.phones.single}', isNot(contains('0000009')));
  });

  group('was the number added? (the answer to "confirm" was lost)', () {
    test('it is there now and was not before', () async {
      await server.signIn(data, staffId: 30);
      final SmsSettings before = await data.smsSettings.load(12);
      await data.smsSettings.sendCode(12, phone);
      server.fault('/confirm', kind: FaultKind.lostAnswer);
      final PartnerException e = await failure(
        data.smsSettings.confirm(12, phone, server.code),
      );
      expect(e.leavesUnsure, isTrue);
      final SmsSettings now = await data.smsSettings.load(12);
      expect(now.gained(phone, since: before), isTrue);
    });

    test('a number that looks the same behind its stars proves nothing', () {
      SmsSettings of(List<SmsPhone> phones) => SmsSettings(
        branchId: 12,
        enabled: true,
        phones: phones,
        maxPhones: 2,
      );
      final SmsPhone old = SmsPhone(
        n: 1,
        phone: '+99893*****09',
        verifiedAt: DateTime.utc(2027),
      );
      expect(
        of(<SmsPhone>[old]).gained(phone, since: of(<SmsPhone>[old])),
        isFalse,
      );
      expect(
        of(<SmsPhone>[
          old,
          SmsPhone(
            n: 2,
            phone: '+99893*****09',
            verifiedAt: DateTime.utc(2027, 1, 15),
          ),
        ]).gained(phone, since: of(<SmsPhone>[old])),
        isTrue,
      );
    });

    test(
      'a refusal, a limit and "the SMS did not leave" are answers',
      () async {
        await server.signIn(data, staffId: 30);
        server.fault(
          'sms-phones',
          kind: FaultKind.status,
          fixture: 'sms_phones.send.503.sms_failed',
        );
        final PartnerException e = await failure(
          data.smsSettings.sendCode(12, phone),
        );
        expect(e.reason, PartnerRefusal.smsFailed);
        expect(e.leavesUnsure, isFalse);
        expect(
          const PartnerException(failure: ApiFailure.rateLimited).leavesUnsure,
          isFalse,
        );
        expect(
          const PartnerException(failure: ApiFailure.server).leavesUnsure,
          isTrue,
        );
      },
    );
  });
}
