import 'package:partner_data/testing.dart';

/// Waits until the phone and the fake server have nothing more to say to each other. It counts turns of the event loop
/// without a new request, not milliseconds: a busy machine changes nothing. A request held by a gate is no work.
Future<void> settled(FakePartnerServer server) async {
  int seen = -1;
  for (int quiet = 0; quiet < 60;) {
    await Future<void>.delayed(const Duration(milliseconds: 1));
    final int now = server.requests.length;
    quiet = now == seen ? quiet + 1 : 0;
    seen = now;
  }
}
