import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/testing.dart';

import 'support/shell_harness.dart';

const String _new = '+998930000009';
const String _other = '+998900000067';

Finder _key(String k) => find.byKey(Key(k));

Future<ShellWorld> _open(
  WidgetTester tester, {
  int as = 30,
  void Function(FakePartnerServer s)? before,
}) async {
  final ShellWorld w = ShellWorld();
  before?.call(w.server);
  await openApp(tester, w, signedIn: as);
  await tapKey(tester, 'shell-settings');
  await tapKey(tester, 'settings-sms');
  return w;
}

Future<void> _sendCode(WidgetTester tester, {String phone = _new}) async {
  await tapKey(tester, 'sms-add');
  await typeIn(tester, 'sms-phone', phone.substring(4));
  await tapKey(tester, 'sms-send');
}

int _codes(ShellWorld w) =>
    w.server.requestsTo('sms-phones', method: 'POST').length;

/// A second passes on the phone too, so that the waits on the buttons are counted again.
Future<void> _pass(WidgetTester tester, ShellWorld w, Duration time) async {
  w.server.advance(time);
  await tester.pump(const Duration(seconds: 1));
  await settle(tester);
}

void main() {
  testWidgets('who gets it, in one sentence; off only after a question that '
      'says what it means', (WidgetTester tester) async {
    final ShellWorld w = await _open(
      tester,
      before: (FakePartnerServer s) => s.smsSettings.add(12, _other),
    );
    final String who = tester.widget<Text>(_key('sms-who')).data!;
    expect(who.indexOf('egasiga'), lessThan(who.indexOf("qo'shimcha")));
    expect(who.indexOf("qo'shimcha"), lessThan(who.indexOf('menejerlarga')));
    expect(who, contains("ko'pi bilan 3 ta"));
    await tapKey(tester, 'sms-switch');
    expect(find.textContaining("restoran egasiga ham"), findsWidgets);
    await tapKey(tester, 'sms-ask-cancel');
    expect(w.server.smsSettings.of(12).enabled, isTrue);
    expect(w.server.requestsTo('alert-settings', method: 'PUT'), isEmpty);
    await tapKey(tester, 'sms-switch');
    await tapKey(tester, 'sms-ask-yes');
    expect(w.server.smsSettings.of(12).enabled, isFalse);
    expect(_key('sms-is-off'), findsOneWidget);
    expect(find.text('+99890*****67'), findsOneWidget);
    // On again: no question
    await tapKey(tester, 'sms-switch');
    expect(w.server.smsSettings.of(12).enabled, isTrue);
    expect(_key('sms-is-off'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('a manager reads and finds nothing to press', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(
      tester,
      as: 31,
      before: (FakePartnerServer s) => s.smsSettings.add(12, _other),
    );
    expect(_key('sms-read-only'), findsOneWidget);
    expect(_key('sms-state'), findsOneWidget);
    expect(find.text('+99890*****67'), findsOneWidget);
    for (final String k in <String>['sms-switch', 'sms-add', 'sms-remove-1']) {
      expect(_key(k), findsNothing);
    }
    await closeApp(tester, w);
  });

  testWidgets('without orders.manage there is no row in the settings', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = ShellWorld();
    w.server.staff[31]!.permissions = <String>{'orders.view'};
    await openApp(tester, w, signedIn: 31);
    await tapKey(tester, 'shell-settings');
    expect(_key('settings-sms'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('a number is added with the code sent to it, and only masked', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(tester);
    await _sendCode(tester);
    expect(find.textContaining('+99893*****09'), findsOneWidget);
    expect(find.textContaining('0000009'), findsNothing);
    expect(w.server.smsSettings.of(12).phones, isEmpty);
    await typeIn(tester, 'sms-code', w.server.code);
    expect(_key('sms-phone-1'), findsOneWidget);
    expect(find.text('+99893*****09'), findsOneWidget);
    expect(find.text("Raqam qo'shildi"), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('half a number is not sent', (WidgetTester tester) async {
    final ShellWorld w = await _open(tester);
    await _sendCode(tester, phone: '+99893000');
    expect(_key('sms-problem-phoneInvalid'), findsOneWidget);
    expect(_codes(w), 0);
    await closeApp(tester, w);
  });

  testWidgets('another code only after the wait of the server', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(tester);
    await _sendCode(tester);
    TextButton resend() => tester.widget<TextButton>(_key('sms-resend'));
    expect(resend().onPressed, isNull);
    await _pass(tester, w, const Duration(seconds: 59));
    expect(resend().onPressed, isNull);
    await _pass(tester, w, const Duration(seconds: 1));
    expect(resend().onPressed, isNotNull);
    await tapKey(tester, 'sms-resend');
    expect(_codes(w), 2);
    expect(resend().onPressed, isNull);
    await closeApp(tester, w);
  });

  testWidgets('a wrong code, then one that is over: another one helps', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(tester);
    await _sendCode(tester);
    await typeIn(tester, 'sms-code', '000000');
    expect(_key('sms-problem-codeInvalid'), findsOneWidget);
    expect(tester.widget<TextField>(_key('sms-code')).controller!.text, '');
    await _pass(tester, w, const Duration(minutes: 5));
    await typeIn(tester, 'sms-code', w.server.code);
    expect(_key('sms-problem-codeExpired'), findsOneWidget);
    expect(w.server.smsSettings.of(12).phones, isEmpty);
    await tapKey(tester, 'sms-resend');
    await typeIn(tester, 'sms-code', w.server.code);
    expect(_key('sms-phone-1'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('a number that is there already; the SMS that did not leave', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(
      tester,
      before: (FakePartnerServer s) => s.smsSettings.add(12, _new),
    );
    await _sendCode(tester);
    expect(_key('sms-problem-exists'), findsOneWidget);
    await _pass(tester, w, const Duration(minutes: 1));
    w.server.fault(
      'sms-phones',
      kind: FaultKind.status,
      fixture: 'sms_phones.send.503.sms_failed',
    );
    await typeIn(tester, 'sms-phone', '900000067');
    await tapKey(tester, 'sms-send');
    expect(_key('sms-problem-smsFailed'), findsOneWidget);
    expect(_key('sms-code'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('the limit of an hour: until when, not 3300 seconds', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(tester);
    w.server.fault(
      'sms-phones',
      kind: FaultKind.status,
      status: 429,
      headers: const <String, String>{'retry-after': '3300'},
    );
    await _sendCode(tester);
    expect(_key('sms-problem-tooMany'), findsOneWidget);
    expect(find.text('Kuting: 13:56 gacha'), findsOneWidget);
    expect(tester.widget<FilledButton>(_key('sms-send')).onPressed, isNull);
    await closeApp(tester, w);
  });

  testWidgets('two numbers: no third, and it says what to do', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(
      tester,
      before: (FakePartnerServer s) => s.smsSettings
        ..add(12, _other)
        ..add(12, '+998911111111'),
    );
    expect(_key('sms-add'), findsNothing);
    expect(_key('sms-full'), findsOneWidget);
    await tapKey(tester, 'sms-remove-1');
    expect(find.textContaining('+99890*****67 raqamiga'), findsOneWidget);
    await tapKey(tester, 'sms-ask-cancel');
    expect(w.server.smsSettings.of(12).phones, hasLength(2));
    await tapKey(tester, 'sms-remove-1');
    await tapKey(tester, 'sms-ask-yes');
    expect(w.server.smsSettings.of(12).phones.single.phone, '+998911111111');
    expect(_key('sms-phone-1'), findsNothing);
    expect(_key('sms-phone-2'), findsOneWidget);
    expect(_key('sms-add'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('a colleague filled the list before the code: back to it', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(
      tester,
      before: (FakePartnerServer s) => s.smsSettings.add(12, _other),
    );
    await _sendCode(tester);
    w.server.smsSettings.add(12, '+998911111111');
    await typeIn(tester, 'sms-code', w.server.code);
    expect(_key('sms-problem-full'), findsOneWidget);
    await tapKey(tester, 'sms-to-list');
    expect(_key('sms-phone-2'), findsOneWidget);
    expect(_key('sms-full'), findsOneWidget);
    await closeApp(tester, w);
  });

  group('the answer to the code is lost', () {
    testWidgets('the settings are read: the number is there', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await _open(tester);
      await _sendCode(tester);
      w.server.fault('/confirm', kind: FaultKind.lostAnswer);
      await typeIn(tester, 'sms-code', w.server.code);
      expect(_key('sms-phone-1'), findsOneWidget);
      expect(find.text("Raqam qo'shildi"), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('it is not there: said, and the same code works', (
      WidgetTester tester,
    ) async {
      final ShellWorld w = await _open(tester);
      await _sendCode(tester);
      w.server.fault('/confirm');
      await typeIn(tester, 'sms-code', w.server.code);
      expect(_key('sms-problem-notAdded'), findsOneWidget);
      expect(w.server.smsSettings.of(12).phones, isEmpty);
      await tapKey(tester, 'sms-confirm');
      expect(_key('sms-phone-1'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('nobody can be asked: "not known", and it is checked by '
        'itself when the server answers', (WidgetTester tester) async {
      final ShellWorld w = await _open(tester);
      await _sendCode(tester);
      w.server
        ..fault('/confirm', kind: FaultKind.lostAnswer)
        ..fault('/partner/alert-settings');
      await typeIn(tester, 'sms-code', w.server.code);
      expect(_key('sms-problem-unsure'), findsOneWidget);
      expect(_key('sms-code'), findsNothing);
      await read(tester, w);
      expect(_key('sms-phone-1'), findsOneWidget);
      await closeApp(tester, w);
    });

    testWidgets('left while it is not known: the list before is not shown as '
        'if it were the one of now', (WidgetTester tester) async {
      final ShellWorld w = await _open(tester);
      await _sendCode(tester);
      w.server.fault('/confirm', kind: FaultKind.lostAnswer);
      w.server.fault('/partner/alert-settings', times: -1);
      await typeIn(tester, 'sms-code', w.server.code);
      expect(_key('sms-problem-unsure'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await settle(tester);
      expect(_key('sms-unsure'), findsOneWidget);
      expect(_key('sms-no-phones'), findsNothing);
      w.server.faults.clear();
      await tapKey(tester, 'load-retry');
      expect(_key('sms-phone-1'), findsOneWidget);
      expect(_key('sms-reread'), findsOneWidget);
      await closeApp(tester, w);
    });
  });

  testWidgets('the answer to "send" is lost: who has the code enters it', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(tester);
    w.server.fault('sms-phones', kind: FaultKind.lostAnswer);
    await _sendCode(tester);
    expect(_key('sms-problem-sendUnsure'), findsOneWidget);
    await tapKey(tester, 'sms-have-code');
    await typeIn(tester, 'sms-code', w.server.code);
    expect(_key('sms-phone-1'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('the answer to "off" is lost: read again, or "not known"', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(tester);
    w.server.fault('alert-settings', kind: FaultKind.lostAnswer);
    await tapKey(tester, 'sms-switch');
    await tapKey(tester, 'sms-ask-yes');
    expect(_key('sms-is-off'), findsOneWidget);
    expect(_key('sms-reread'), findsOneWidget);

    w.server.fault('alert-settings', kind: FaultKind.lostAnswer);
    w.server.fault('alert-settings');
    await tapKey(tester, 'sms-switch');
    expect(_key('sms-unsure'), findsOneWidget);
    expect(_key('sms-switch'), findsNothing);
    await read(tester, w);
    expect(_key('sms-unsure'), findsNothing);
    expect(_key('sms-is-off'), findsNothing);
    expect(_key('sms-switch'), findsOneWidget);
    await closeApp(tester, w);
  });

  testWidgets('the right was taken away meanwhile: said, nothing changed, '
      'read-only from then on', (WidgetTester tester) async {
    final ShellWorld w = await _open(tester);
    w.server.staff[30]!.permissions = <String>{
      ...w.server.staff[30]!.permissions,
    }..remove('settings.manage');
    await tapKey(tester, 'sms-switch');
    await tapKey(tester, 'sms-ask-yes');
    expect(w.server.smsSettings.of(12).enabled, isTrue);
    expect(_key('sms-problem'), findsOneWidget);
    expect(_key('sms-read-only'), findsOneWidget);
    expect(_key('sms-switch'), findsNothing);
    await closeApp(tester, w);
  });

  testWidgets('each branch has its own; a failed load shows none', (
    WidgetTester tester,
  ) async {
    final ShellWorld w = await _open(
      tester,
      before: (FakePartnerServer s) {
        s
          ..addBranch(id: 13, name: 'Yunusobod')
          ..smsSettings.add(12, _other);
        s.smsSettings.of(13).enabled = false;
      },
    );
    expect(_key('sms-phone-1'), findsOneWidget);
    w.server.fault('alert-settings');
    await tapKey(tester, 'sms-branch');
    await tapKey(tester, 'sms-branch-13');
    expect(_key('load-problem'), findsOneWidget);
    expect(_key('sms-phone-1'), findsNothing);
    expect(_key('sms-content'), findsNothing);
    await tapKey(tester, 'load-retry');
    expect(_key('sms-is-off'), findsOneWidget);
    await tapKey(tester, 'sms-switch');
    expect(w.server.smsSettings.of(13).enabled, isTrue);
    expect(w.server.smsSettings.of(12).phones, hasLength(1));
    await _sendCode(tester);
    await typeIn(tester, 'sms-code', w.server.code);
    expect(w.server.smsSettings.of(13).phones.single.phone, _new);
    expect(w.server.smsSettings.of(12).phones.single.phone, _other);
    await closeApp(tester, w);
  });
}
