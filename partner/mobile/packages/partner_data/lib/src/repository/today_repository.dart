import '../api/partner_api.dart';
import '../models/day_story.dart';
import '../models/today.dart';

/// "Bugun": today's orders, revenue and alarms, and yesterday explained. Needs `reports.view`.
class TodayRepository {
  TodayRepository(this._api);

  final PartnerApi _api;

  /// [branchId] `null`: every branch the person may see (a person of one branch gets that one). Throws
  /// `PartnerException`; an answer without its figures is a failure too, never an empty day.
  Future<TodaySummary> load({int? branchId}) => _api.today(branchId: branchId);

  /// "Kechagi kun": yesterday and why it earned more or less. Throws as [load] does.
  Future<DayStory> yesterday({int? branchId}) =>
      _api.dayStory(branchId: branchId);
}
