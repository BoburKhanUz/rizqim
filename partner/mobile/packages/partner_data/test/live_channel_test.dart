import 'package:fake_async/fake_async.dart';
import 'package:partner_data/partner_data.dart';
import 'package:partner_data/testing.dart';
import 'package:rizqim_api/rizqim_api.dart'
    show
        Backoff,
        LiveChannel,
        MemoryKeyValueStore,
        PusherClient,
        RealtimeConfig;
import 'package:test/test.dart';

import 'support/fake_socket.dart';

/// The app's own channel over a socket: what the server names is used, an event becomes a sound.
void main() {
  test('the channel is signed, an event is read, the intervals are the '
      "server's, a lost socket goes back to the short poll", () {
    fakeAsync((FakeAsync async) {
      final FakePartnerServer server = FakePartnerServer();
      final FakeRealtimeServer sockets = FakeRealtimeServer();
      final List<String> signed = <String>[];
      final RealtimeConfig config = RealtimeConfig.fromJson(<String, Object?>{
        'status': 'on',
        'live': true,
        'heartbeat_seconds': 30,
        'silence_seconds': 90,
        'poll_seconds': <String, Object?>{'live': 45, 'fallback': 20},
        'reverb': <String, Object?>{
          'key': 'named-by-the-server',
          'host': 'ws.test',
          'port': 443,
          'scheme': 'https',
        },
      });
      late RizqimPartnerLive live;
      final PartnerData data = PartnerData.connect(
        baseUrl: FakePartnerServer.baseUrl,
        store: MemoryKeyValueStore(),
        appVersion: '1.0.0+15',
        dio: server.dio(),
        phoneClock: () => server.now,
        elapsed: () => async.elapsed,
        live: (client) => live = RizqimPartnerLive(
          client,
          channel: (String name) => LiveChannel(
            client: PusherClient(
              uri: Uri(),
              connector: sockets.connect,
              authorize: (String socket, String channel) async {
                signed.add(channel);
                return 'key:signature';
              },
              backoff: const Backoff(jitter: 0),
            ),
            channel: name,
            loadConfig: () async => config,
            uriFor: (RealtimeConfig? c) => RealtimeConfig.socketUri(
              apiBaseUrl: FakePartnerServer.baseUrl,
              appKey: '',
              config: c,
              clientName: 'rizqim-partner',
            ),
            waitForConfig: true,
          ),
        ),
      );
      void settle() => async.elapse(const Duration(milliseconds: 5));
      server.signIn(data);
      settle();
      expect(sockets.uris.single.toString(), contains('named-by-the-server'));
      expect(sockets.uris.single.host, 'ws.test');
      expect(live.isLive, isFalse);
      expect(live.intervals, (
        live: const Duration(seconds: 45),
        poll: const Duration(seconds: 20),
      ));

      sockets.last.establish();
      settle();
      expect(signed, <String>['private-branch.12']);
      sockets.last.push(
        'pusher_internal:subscription_succeeded',
        channel: 'private-branch.12',
      );
      settle();
      expect(live.isLive, isTrue);

      final FakeOrder order = server.addOrder();
      expect(data.alarms.open, isEmpty);
      sockets.last.push(
        'alert.opened',
        channel: 'private-branch.12',
        data: <String, Object?>{
          'alert_id': server.alertOf(order.uuid)!.id,
          'order_uuid': order.uuid,
          'state': 'ringing',
          'version': 1,
        },
      );
      settle();
      expect(data.alarms.open.single.orderUuid, order.uuid);

      server.requests.clear();
      async.elapse(const Duration(seconds: 44));
      expect(server.requestsTo('/staff/alerts'), isEmpty);
      sockets.last.drop();
      settle();
      expect(live.isLive, isFalse);
      async.elapse(const Duration(seconds: 21));
      expect(server.requestsTo('/staff/alerts'), isNotEmpty);

      data.session.signOut();
      settle();
      final int before = sockets.uris.length;
      async.elapse(const Duration(minutes: 5));
      expect(sockets.uris, hasLength(before), reason: 'nobody is signed in');
      data.dispose();
      settle();
      expect(async.pendingTimers, isEmpty);
    });
  });
}
