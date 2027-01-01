import 'package:dio/dio.dart' show RequestOptions;

import '../models/json.dart';
import 'fake_partner_server.dart';

/// `GET /owner/reports/day-story` of [FakePartnerServer]. It keeps no tills, so a test says what a day was ([tell]);
/// one that nobody told of had no sales, as on the server.
class FakeDayStory {
  FakeDayStory(this._server);

  final FakePartnerServer _server;
  final Map<(int, int?, String), ({Json story, Json? withoutCosts})> _told =
      <(int, int?, String), ({Json story, Json? withoutCosts})>{};

  /// [story]: the `data` of an answer, of its own `date`; of every branch unless [branchId] is given.
  /// [withoutCosts]: of the same day for a person who may not see costs; needed when [story] is a profit.
  void tell(Json story, {int storeId = 7, int? branchId, Json? withoutCosts}) =>
      _told[(storeId, branchId, story['date']! as String)] = (
        story: story,
        withoutCosts: withoutCosts,
      );

  /// `null`: not this route.
  FakeResponse? answer(RequestOptions o, FakeStaff me, String path) {
    if (path != '/owner/reports/day-story' || o.method != 'GET') return null;
    final int? asked = intOf(o.uri.queryParameters['branch_id']);
    if (asked != null && _server.branches[asked]?.storeId != me.storeId) {
      return const FakeResponse(404, <String, Object?>{
        'success': false,
        'message': 'Filial topilmadi.',
        'data': <Object?>[],
      });
    }
    if (!me.permissions.contains('reports.view') ||
        asked != null && !me.inBranch(asked)) {
      return const FakeResponse(403, <String, Object?>{
        'success': false,
        'message': 'Ruxsat etilmagan',
        'data': <Object?>[],
      });
    }
    // A business day begins at 05:00 in the store (UTC+5): its date is the UTC one
    final String day = _server.now
        .toUtc()
        .subtract(const Duration(days: 1))
        .toIso8601String()
        .substring(0, 10);
    return FakeResponse(200, <String, Object?>{
      'success': true,
      'message': '',
      'data':
          _storyOf(me, (me.storeId, asked ?? me.branchId, day)) ??
          <String, Object?>{
            ..._server.fixtures.data('day_story.no_sales'),
            'date': day,
          },
    });
  }

  Json? _storyOf(FakeStaff me, (int, int?, String) key) {
    final ({Json story, Json? withoutCosts})? told = _told[key];
    final bool costs =
        me.role == 'owner' ||
        me.permissions.contains('costs.view') ||
        me.permissions.contains('costs.manage');
    if (told == null || costs || told.story['mode'] != 'profit') {
      return told?.story;
    }
    return told.withoutCosts ??
        (throw StateError('a person without costs asked for the profit'));
  }
}
