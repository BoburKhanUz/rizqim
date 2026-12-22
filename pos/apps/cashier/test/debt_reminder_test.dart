import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_cashier/src/features/billing/cashier_ui.dart';

import 'support/harness.dart';
import 'support/p22.dart';

/// U-1: the manual nasiya reminder on the account page — the button (only with `customer_accounts.manage` and the
/// branch's switch), the server's text, "Telegramga yuborish", the refusal reason and "Matndan nusxa olish".
void main() {
  const String manager = 'Malika Rahimova';
  const String phone = '+998901112233';

  P22 seeded({bool enabled = true}) {
    final P22 p = P22();
    p.state.debtReminders = enabled;
    p.backend.seedAccount(name: 'Jamshid aka', phone: phone, debt: '850000.00');
    return p;
  }

  Future<void> openAccount(
    WidgetTester tester,
    P22 p, {
    String name = manager,
  }) async {
    await pumpHome(tester, p.h, name: name);
    await openSection(tester, 'Nasiya');
    await tester.tap(find.text('Jamshid aka'));
    await tester.pumpAndSettle();
  }

  const ValueKey<String> remind = ValueKey<String>('account-remind');
  const ValueKey<String> send = ValueKey<String>('reminder-send');

  String? notice(WidgetTester tester) {
    final Finder f = find.byKey(const ValueKey<String>('reminder-notice'));
    return f.evaluate().isEmpty ? null : tester.widget<NoticeBanner>(f).message;
  }

  testWidgets('a manager sends it once; the key goes with it', (
    WidgetTester tester,
  ) async {
    final P22 p = seeded();
    p.backend.telegramPhones.add(phone);
    await openAccount(tester, p);
    await tapKey(tester, 'account-remind');
    expect(find.byKey(const ValueKey<String>('reminder-text')), findsOneWidget);
    await tapKey(tester, 'reminder-send');
    expect(notice(tester), 'Eslatma yuborildi.');
    expect(p.backend.sentReminders, hasLength(1));
    expect(
      p.h.adapter.to('POST', '/reminder').single.headers['Idempotency-Key'],
      isNotNull,
    );
    // The preview is read again: the cooldown closes the button and says why
    expect(find.text('Bu mijozga yaqinda eslatma yuborilgan.'), findsOneWidget);
    expect(
      tester
          .widget<FilledButton>(
            find.descendant(
              of: find.byKey(send),
              matching: find.byType(FilledButton),
            ),
          )
          .onPressed,
      isNull,
    );
  });

  testWidgets('no Telegram: the reason is shown and the text is copied', (
    WidgetTester tester,
  ) async {
    final List<String> copied = <String>[];
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.platform,
      (MethodCall call) async {
        if (call.method == 'Clipboard.setData') {
          copied.add(
            (call.arguments as Map<Object?, Object?>)['text']! as String,
          );
        }
        return null;
      },
    );
    final P22 p = seeded();
    await openAccount(tester, p);
    await tapKey(tester, 'account-remind');
    expect(
      find.textContaining("Telegram orqali yozib bo'lmaydi"),
      findsOneWidget,
    );
    await tapKey(tester, 'reminder-copy');
    expect(copied.single, contains('nasiya hisobingizda'));
    expect(p.backend.sentReminders, isEmpty);
  });

  testWidgets('a lost answer is sent again with the same key', (
    WidgetTester tester,
  ) async {
    final P22 p = seeded();
    p.backend.telegramPhones.add(phone);
    var lose = true;
    p.h.adapter.respond = (RequestOptions o) {
      if (!lose || o.method != 'POST' || !o.uri.path.endsWith('/reminder')) {
        return null;
      }
      lose = false;
      throw DioException.connectionError(requestOptions: o, reason: 'lost');
    };
    await openAccount(tester, p);
    await tapKey(tester, 'account-remind');
    await tapKey(tester, 'reminder-send');
    expect(notice(tester), contains("noma'lum"));
    await tapKey(tester, 'reminder-send');
    expect(notice(tester), 'Eslatma yuborildi.');
    final List<Object?> keys = <Object?>[
      for (final RequestOptions o in p.h.adapter.to('POST', '/reminder'))
        o.headers['Idempotency-Key'],
    ];
    expect(keys, hasLength(2));
    expect(keys.first, keys.last);
  });

  testWidgets('hidden when the branch has reminders off', (
    WidgetTester tester,
  ) async {
    final P22 p = seeded(enabled: false);
    await openAccount(tester, p);
    expect(find.text("Ko'chirma"), findsOneWidget);
    expect(find.byKey(remind), findsNothing);
  });

  testWidgets('hidden from a cashier without the permission', (
    WidgetTester tester,
  ) async {
    final P22 p = seeded();
    await openAccount(tester, p, name: 'Kamola Karimova');
    expect(find.text("Ko'chirma"), findsOneWidget);
    expect(find.byKey(remind), findsNothing);
  });
}
