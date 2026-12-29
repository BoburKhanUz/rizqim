@Timeout(Duration(minutes: 3))
library;

import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

import 'support/stage.dart';

/// Who gets the SMS of an alarm that nobody answers for three minutes: set by the owner in the app.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test(
    'the owner and a confirmed extra number; to nobody when it is switched off',
    () async {
      final Shop shop = await stack.shop();
      final int branch = shop.branches.single;
      final Person owner = await stack.person(shop, 'Karim', role: 'owner');
      final AppPhone o = await stack.phone(owner);
      final SmsSettingsRepository settings = o.data.smsSettings;
      final String extra = await stack.number();
      final String unconfirmed = await stack.number();
      Future<String> codeTo(String phone) async {
        await stack.forgetCodes(owner);
        await settings.sendCode(branch, phone);
        return until(
          'the SMS with the code',
          () async =>
              RegExp(r'\d{6}')
                  .firstMatch((await stack.sms(phone)).lastOrNull ?? '')
                  ?.group(0),
        );
      }

      /// Three minutes without an answer; the texts of the alarm that came to [phone].
      Future<void> unanswered(String order) async {
        await stack.settled(order);
        await stack.pass(order, const Duration(seconds: 90));
        await stack.pass(order, const Duration(seconds: 90));
        expect((await stack.books(order)).tier, 3);
      }

      Future<List<String>> alarms(String phone) async => <String>[
        for (final String t in await stack.sms(phone))
          if (t.contains('javobsiz')) t,
      ];

      // A number gets nothing until its own code came back
      final SmsSettings added = await settings.confirm(
        branch,
        extra,
        await codeTo(extra),
      );
      expect(added.phones.single.phone, maskPhone(extra));
      await codeTo(unconfirmed);
      expect((await settings.load(branch)).phones, hasLength(1));

      final String first = await stack.order(shop);
      await unanswered(first);
      expect(await alarms(owner.phone), hasLength(1));
      expect(await alarms(extra), <Matcher>[
        matches(r'^RIZQIM: #\S+ buyurtma 3 daqiqadan beri javobsiz$'),
      ]);
      expect(await alarms(unconfirmed), isEmpty);
      expect(
        (await stack.books(first)).deliveries
            .where((Delivery d) => d.channel == 'sms')
            .map((Delivery d) => (d.user, d.extra, d.status)),
        unorderedEquals(<(int?, int?, String)>[
          (owner.id, null, 'sent'),
          (null, 1, 'sent'),
        ]),
      );

      expect(
        (await settings.setEnabled(branch, value: false)).enabled,
        isFalse,
      );
      final String second = await stack.order(shop);
      await o.push('ring', second);
      await unanswered(second);
      expect(await alarms(owner.phone), hasLength(1));
      expect(await alarms(extra), hasLength(1));
      // Only the SMS are off
      expect(await o.rings(second), isNotEmpty);

      // On again, without the extra number
      await settings.setEnabled(branch, value: true);
      await settings.remove(branch, added.phones.single);
      await unanswered(await stack.order(shop));
      expect(await alarms(owner.phone), hasLength(2));
      expect(await alarms(extra), hasLength(1));
    },
  );
}
