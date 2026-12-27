import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart' show ApiException;
import 'package:test/test.dart';

/// A Wi-Fi sign-in page answers everything with 200 and a page of its own. That is no answer of the server.
void main() {
  late FakePartnerServer server;
  late PartnerData data;

  setUp(() {
    server = FakePartnerServer();
    data = server.data();
    addTearDown(data.dispose);
  });

  void page() =>
      server.fault('/v1/', kind: FaultKind.html, status: 200, times: -1);

  final Matcher unexpected = throwsA(
    isA<PartnerException>().having(
      (PartnerException e) => e.failure,
      'failure',
      ApiFailure.unexpected,
    ),
  );

  test('no code was sent', () async {
    page();
    await expectLater(data.session.sendCode('+998901112233'), unexpected);
  });

  test('nobody is signed in by it', () async {
    await data.session.sendCode(server.staff[31]!.phone);
    page();
    await expectLater(
      data.session.verify(phone: server.staff[31]!.phone, code: server.code),
      unexpected,
    );
    expect(data.session.stage, SessionStage.signedOut);
  });

  test('the push token is not with the server', () async {
    await server.signIn(data);
    page();
    await expectLater(
      HttpPartnerServer(data.client).registerPushToken('push-of-ali'),
      throwsA(isA<ApiException>()),
    );
  });
}
