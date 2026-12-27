@Timeout(Duration(minutes: 3))
library;

import 'package:test/test.dart';

import 'support/stage.dart';

/// `ring` of `GET /staff/alerts`: the open app sounds exactly where the pushes go, and somebody always hears it.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test('at every step the open apps sound where the push went', () async {
    final Shop shop = await stack.shop();
    final int branch = shop.branches.first;
    final AppPhone rings = await stack.phone(await stack.person(shop, 'Ali'));
    final AppPhone off = await stack.phone(await stack.person(shop, 'Vali'));
    final AppPhone away = await stack.phone(await stack.person(shop, 'Gani'));
    final AppPhone owner = await stack.phone(
      await stack.person(shop, 'Karim', role: 'owner'),
    );
    await off.data.alertSettings.setMode(branch, 'off');
    await away.data.alertSettings.awayFor(const Duration(hours: 1));
    final Map<String, AppPhone> phones = <String, AppPhone>{
      'ring': rings,
      'off': off,
      'away': away,
      'escalation': owner,
    };

    final String order = await stack.order(shop);
    await rings.push('ring', order);
    await stack.settled(order);
    Future<void> agree(int seq, Set<String> who) async {
      expect((await stack.books(order)).rings, seq);
      for (final MapEntry<String, AppPhone> p in phones.entries) {
        final bool expected = who.contains(p.key);
        expect(
          (await p.value.rings(order)).contains(seq),
          expected,
          reason: 'push $seq to ${p.key}',
        );
        expect(
          await p.value.sounds(order),
          expected,
          reason: 'app of ${p.key}',
        );
        // Quiet or not, everybody sees it
        await p.value.alarm(order);
      }
    }

    await agree(1, <String>{'ring'});
    // "Only quiet here"
    await rings.data.alarms.mute(await rings.alarm(order));
    await until(
      'the mute at the server',
      () async => await rings.sounds(order) == false,
    );
    await stack.pass(order, const Duration(seconds: 90));
    await agree(2, <String>{'escalation'});
    // Back at work in the middle of an alarm
    await away.data.alertSettings.back();
    await stack.pass(order, const Duration(seconds: 30));
    await agree(3, <String>{'escalation', 'away'});
  });

  test('the last phone that is left sounds whatever its owner chose', () async {
    final Shop shop = await stack.shop();
    final AppPhone manager = await stack.phone(await stack.person(shop, 'Ali'));
    final AppPhone owner = await stack.phone(
      await stack.person(shop, 'Karim', role: 'owner'),
    );
    await owner.data.alertSettings.setMode(null, 'off');
    final String order = await stack.order(shop);
    await manager.push('ring', order);
    expect(await owner.sounds(order), isFalse);
    await manager.data.session.signOut();
    await until(
      'the owner alone',
      () async => await owner.sounds(order) == true,
    );
  });
}
