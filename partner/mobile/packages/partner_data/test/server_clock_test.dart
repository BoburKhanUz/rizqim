import 'package:partner_data/partner_data.dart';
import 'package:test/test.dart';

void main() {
  final DateTime t0 = DateTime.utc(2027, 1, 15, 8);
  late DateTime phone;
  late Duration counter;
  late ServerClock clock;
  setUp(() {
    phone = t0.add(const Duration(hours: 3));
    counter = Duration.zero;
    clock = ServerClock(phone: () => phone, elapsed: () => counter);
  });

  test('before the first answer: the phone', () {
    expect(clock.isKnown, isFalse);
    expect(clock.now(), phone);
    expect(clock.phoneAhead, isNull);
  });

  test('then the server, whatever happens to the phone', () {
    clock.observe(t0);
    counter = const Duration(minutes: 5);
    phone = DateTime(2000);
    expect(clock.now(), t0.add(const Duration(minutes: 5)));
  });

  test('a slow answer does not put the time back', () {
    clock.observe(t0);
    counter = const Duration(seconds: 20);
    // Written 18 seconds ago, on its way since
    clock.observe(
      t0.add(const Duration(seconds: 2)),
      took: const Duration(seconds: 18),
    );
    expect(clock.now(), t0.add(const Duration(seconds: 20)));
  });

  test(
    'the counter stood still while the phone slept: set right, and told',
    () {
      int jumps = 0;
      clock.onJump = () => jumps++;
      clock.observe(t0);
      expect(jumps, 1);
      counter = const Duration(seconds: 1);
      clock.observe(t0.add(const Duration(seconds: 1)));
      expect(jumps, 1);
      clock.observe(t0.add(const Duration(hours: 1)));
      expect(clock.now(), t0.add(const Duration(hours: 1)));
      expect(jumps, 2);
    },
  );
}
