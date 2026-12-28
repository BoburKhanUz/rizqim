import 'dart:io';

import 'package:courier_data/courier_data.dart';
import 'package:path_provider/path_provider.dart';
// The file storage of the journal. courier_data takes it as a parameter but does not export it, and the app's package
// list is frozen (docs/PHASE7_PLAN.md 4): goes away with an export there.
// ignore: depend_on_referenced_packages
import 'package:pos_sync/pos_sync.dart' show FileSyncStorage;
import 'package:rizqim_api/rizqim_api.dart' hide NamedRef;

import '../app_config.dart';

/// Opens the courier's journal and snapshot in the app's private folder. Not the cache: the system may empty that,
/// and an action that was not sent yet exists nowhere else.
Future<CourierStore> openCourierStore({
  required RizqimClient client,
  required String Function() deviceUuid,
  void Function(CourierProblem problem)? onProblem,
}) async {
  final Directory support = await getApplicationSupportDirectory();
  return CourierStore.open(
    api: CourierApi(client),
    storage: FileSyncStorage(Directory('${support.path}/courier')),
    deviceUuid: deviceUuid,
    live: _live(client),
    plan: const RefreshPlan(
      pollInterval: AppConfig.pollInterval,
      liveInterval: AppConfig.livePollInterval,
    ),
    onProblem: onProblem,
  );
}

/// The live channel, when this build was given a Reverb key; without one the lists are polled.
CourierLiveChannel _live(RizqimClient client) {
  if (AppConfig.reverbKey.isEmpty) return const NoCourierLive();
  return PusherCourierLive(
    PusherClient(
      uri: realtimeUri(
        apiBaseUrl: AppConfig.apiBaseUrl,
        appKey: AppConfig.reverbKey,
        override: AppConfig.reverbUrl,
        clientName: 'rizqim-courier',
      ),
      headers: <String, String>{
        'Origin': AppConfig.reverbOrigin.isNotEmpty
            ? AppConfig.reverbOrigin
            : originOf(AppConfig.apiBaseUrl),
      },
      connector: ioRealtimeConnector,
      backoff: Backoff.reconnect,
      authorize: client.channelAuth.current,
    ),
  );
}
