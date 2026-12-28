@Timeout(Duration(minutes: 3))
library;

import 'package:test/test.dart';

import 'support/stage.dart';

/// Nothing is moved here: the queue's own delays, as long as they are.
void main() {
  late Stack stack;
  setUpAll(() async => stack = await Stack.open());
  tearDownAll(() => stack.close());

  test('the alarm comes again after 30 s, and the test alarm 15 s after the button', () async {
    final Shop shop = await stack.shop();
    final AppPhone a = await stack.phone(await stack.person(shop, 'Ali'));
    final String order = await stack.order(shop);
    final Json first = await a.push('ring', order);
    final Stopwatch watch = Stopwatch()..start();
    expect(await a.data.alertSettings.test().then((t) => t.devices), 1);
    await until(
      'the test alarm',
      () async => (await a.pushes('test')).isNotEmpty,
      most: const Duration(seconds: 25),
    );
    expect(watch.elapsed.inSeconds, inInclusiveRange(13, 20));

    await until(
      'the second ring',
      () async => (await a.rings(order)).length > 1,
      most: const Duration(seconds: 25),
    );
    final List<Json> rings = await a.pushes('ring');
    expect(rings.map((Json p) => p['seq']), <String>['1', '2']);
    final Duration between = DateTime.parse(rings.last['sent_at']! as String)
        .difference(DateTime.parse(first['sent_at']! as String));
    expect(between.inSeconds, inInclusiveRange(28, 34));
  });
}
