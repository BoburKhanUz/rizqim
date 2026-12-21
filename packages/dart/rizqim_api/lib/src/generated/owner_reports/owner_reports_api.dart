// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_owner_reports_branches_response.dart';
import '../models/get_v1_owner_reports_cancellations_response.dart';
import '../models/get_v1_owner_reports_daily_settings_response.dart';
import '../models/get_v1_owner_reports_day_response.dart';
import '../models/get_v1_owner_reports_hourly_response.dart';
import '../models/get_v1_owner_reports_kitchen_times_response.dart';
import '../models/get_v1_owner_reports_quality_response.dart';
import '../models/get_v1_owner_reports_sales_response.dart';
import '../models/get_v1_owner_reports_top_products_response.dart';
import '../models/post_v1_owner_reports_daily_settings_test_response.dart';
import '../models/put_v1_owner_reports_daily_settings_response.dart';
import '../models/v1_owner_reports_daily_settings_request_body.dart';
import '../models/v1_owner_reports_daily_settings_test_request_body.dart';

part 'owner_reports_api.g.dart';

@RestApi()
abstract class OwnerReportsApi {
  factory OwnerReportsApi(Dio dio, {String? baseUrl}) = _OwnerReportsApi;

  /// Accountant's workbook (Excel).
  ///
  /// One .xlsx for the period (`from`, `to`: business days, at most 93): "Kunlar" (the day report per branch and.
  /// day), "Sotuv" (dishes with MXIK, with the totals block that ends in the bills' total), "Chiqimlar" (cash taken.
  /// out of the drawers), "Qozon hosili" and "Hisobdan chiqarish" (branches with batches) and "Ma'lumot" (store,.
  /// period, limits). Recorded in the audit log. Rate limited (`report-csv`).
  ///
  /// [from] - Birinchi biznes kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi biznes kun (YYYY-MM-DD), ko'pi bilan 93 kun.
  ///
  /// [branchId] - Filial.
  @GET('/v1/owner/reports/accounting-export')
  Future<String> reportAccountingExport({
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
  });

  /// Branches side by side.
  ///
  /// One row per branch of the store (a branch with no orders is zeros; a branch-bound manager gets their own branch.
  /// only), plus a row for orders placed without a branch and `totals`. Orders by the day they were placed.
  /// (`period.basis` is `created_at`): orders, delivered, canceled (canceled + rejected) and its share in percent.
  /// with one decimal, `revenue` of the delivered, `average_check`, and the average kitchen start (accepted ->.
  /// preparing) and delivery time in seconds (the Mini App analytics' `times`). With `compare` every row has `delta`.
  /// against the earlier period (`previous_period` | `previous_year`); `cancel_rate_points` is the change in percentage.
  /// points. The result is kept for a minute.
  ///
  /// [from] - Birinchi kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.
  ///
  /// [branchId] - Filial (filialga bog'langan menejer uchun doim o'ziniki).
  ///
  /// [compare] - previous_period | previous_year.
  @GET('/v1/owner/reports/branches')
  Future<GetV1OwnerReportsBranchesResponse> reportBranches({
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
    @Query('compare') String? compare,
  });

  /// Cancellations.
  ///
  /// Canceled and rejected orders of the period (by the day they were placed; the same `canceled_count` as the sales.
  /// summary): `by_reason` (the cancel reason; `unspecified` for old cancellations without one), `by_actor` (customer,.
  /// the restaurant, the RIZQIM team, the system, unknown; always all five), the revenue lost (the orders' total), the.
  /// unpaid online orders that expired on their own (`unpaid_expired`, a part of the same count) and, on their own basis.
  /// (`decided_at`), the approved partial refunds. No customer data. `branch_id` narrows to a branch. Kept for a minute.
  ///
  /// [from] - Birinchi kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.
  ///
  /// [branchId] - Filial.
  @GET('/v1/owner/reports/cancellations')
  Future<GetV1OwnerReportsCancellationsResponse> reportCancellations({
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
  });

  /// Nightly Telegram report settings.
  ///
  /// The store's settings (the defaults while nothing was saved: on, 23:30, `owners`). `recipients`: `owners` — each.
  /// owner's private Telegram chat; `store_chat` — the store's group (the owners when no group is linked).
  /// `branch_ids` null: every branch. `send_times`: the local times that can be chosen. `paused`: why no report goes.
  /// out although it is on (`store_inactive`, `subscription_locked`, `subscription_ended`). `last_error`: `no_chat`.
  /// (nobody to send to), `chat_unreachable` (the bot is blocked or the group is gone: link it again) or.
  /// `telegram_failed`, until a report is delivered again. `last_run`: the latest report and its state (`pending`,.
  /// `sent`, `failed`, `unknown`, `skipped_empty`, `skipped_no_chat`, `skipped_paused`, `missed`).
  @GET('/v1/owner/reports/daily-settings')
  Future<GetV1OwnerReportsDailySettingsResponse> dailyReportSettingsShow();

  /// Change the nightly Telegram report settings.
  ///
  /// `send_time` is the store's local time, one of `send_times` (20:00–11:00, half-hour steps); the report sent at.
  /// it is about the business day twelve hours earlier (23:30: today, 06:00: yesterday). `per_branch`: one message.
  /// per branch instead of one for the store. Works with a locked subscription too. Audited.
  /// (`reports.daily_settings.updated`).
  @PUT('/v1/owner/reports/daily-settings')
  Future<PutV1OwnerReportsDailySettingsResponse> dailyReportSettingsUpdate({
    @Body() required V1OwnerReportsDailySettingsRequestBody body,
  });

  /// Send the nightly report now.
  ///
  /// Queues the report of the last business day (or of `date`, at most 7 days back) to the current recipients right.
  /// away: a test of the settings, and the way to send a report again. It is sent even for a day without sales, and.
  /// no report run is written or changed. 422 `paused`: the store gets no report now (it is not active, or its.
  /// subscription is locked or ended: `paused` of the settings says which); 422 `no_chat`: nobody to send to (link.
  /// the store's group, or an owner signs in to the bot); 422 `telegram_not_configured`. At most 6 an hour. Audited (`reports.daily_report.test_sent`).
  @POST('/v1/owner/reports/daily-settings/test')
  Future<PostV1OwnerReportsDailySettingsTestResponse> dailyReportSettingsTest({
    @Body() V1OwnerReportsDailySettingsTestRequestBody? body,
  });

  /// One business day (the nightly Telegram report's figures).
  ///
  /// The till's day as the sum of its shifts' reports (a closed shift's Z, an open shift's X as of now: `final` is.
  /// false then), so `sales` equals the day's Z reports to the tiyin; `basis` is `shifts`. `online`: delivered.
  /// online orders of the day that were not paid at the till; `grand_total` = `sales.received` + `online.revenue`.
  /// `unassigned_payments`: payments taken on a terminal that belong to no shift (not in the takings).
  /// `compare.*.percent`: the change of `sales.received` against the day before and a week before, null when that.
  /// day took nothing. `date` is a business day (YYYY-MM-DD, default: today's); `branch_id` narrows to a branch (a.
  /// branch-bound manager always gets theirs). The result is kept for a minute.
  ///
  /// [date] - Biznes kun (YYYY-MM-DD); standart: bugungi.
  ///
  /// [branchId] - Filial.
  @GET('/v1/owner/reports/day')
  Future<GetV1OwnerReportsDayResponse> reportDay({
    @Query('date') String? date,
    @Query('branch_id') int? branchId,
  });

  /// Download a report as CSV.
  ///
  /// `report`: `orders` (one row per order, at most 93 days and 50 000 orders), `sales` (the `group_by` series and a.
  /// total row, at most 366 days) or `products` (the top 50, `sort` as in top-products), and the analytics tables.
  /// `weekdays`, `heatmap`, `hours` (orders by the hour placed, `created_at` basis), `branches` (`compare` as in the branches report), `cancellations` and `quality` (at most.
  /// 366 days). `format` is `csv` (default) or `xlsx`: the analytics tables are also available as an Excel workbook.
  /// (a sheet per table, a title row with the period, time zone and basis first); `orders`, `sales` and `products` are CSV only. Streamed as `text/csv; charset=UTF-8` with a.
  /// BOM; money in UZS with two decimals; times in the store's timezone. No customer data in any file.
  /// Too many orders for one file: 422, pick a shorter period. Rate limited (`report-csv`).
  ///
  /// [report] - orders | sales | products | weekdays | heatmap | hours | branches | cancellations | quality.
  ///
  /// [format] - csv | xlsx (standart csv); xlsx faqat tahlil jadvallari uchun.
  ///
  /// [compare] - branches uchun: previous_period | previous_year.
  ///
  /// [from] - Birinchi kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi kun (YYYY-MM-DD).
  ///
  /// [branchId] - Filial.
  ///
  /// [groupBy] - sales uchun: day | week | month.
  ///
  /// [sort] - products uchun: quantity | revenue.
  @GET('/v1/owner/reports/export')
  @DioResponseType(ResponseType.stream)
  Stream<String> reportExport({
    @Query('report') String? report,
    @Query('format') String? format,
    @Query('compare') String? compare,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
    @Query('group_by') String? groupBy,
    @Query('sort') String? sort,
  });

  /// Sales by the hour of the day.
  ///
  /// `from` and `to` (YYYY-MM-DD, both included, at most 93 days) are business days. `hours` has the 24 hours of the.
  /// store's time zone in business-day order (05, 06 ... 04): the till's payments (money taken, by the hour it was.
  /// taken, an offline payment at its real time), their bills, `revenue`, the online orders that did not pass the.
  /// till and the revenue's `average_per_day`. The hours add up to the shifts' `received`; refunds are in `totals`.
  /// `peak` is the busiest hour by revenue (null when the till took nothing). The result is kept for a minute.
  /// `branch_id` narrows to a branch (a branch-bound manager always gets theirs).
  ///
  /// [from] - Birinchi biznes kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi biznes kun (YYYY-MM-DD), ko'pi bilan 93 kun.
  ///
  /// [branchId] - Filial.
  @GET('/v1/owner/reports/hourly')
  Future<GetV1OwnerReportsHourlyResponse> reportHourly({
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
  });

  /// Sales by the hour of the day, as a file.
  ///
  /// The table of GET /owner/reports/hourly (the till's payments by the hour, business days `from`..`to`, at most 93;.
  /// the same `reports.view` rule and never from a staff PIN session) as CSV (default) or an Excel workbook (`format`).
  /// Rate limited (`report-csv`).
  ///
  /// [from] - Birinchi biznes kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi biznes kun (YYYY-MM-DD), ko'pi bilan 93 kun.
  ///
  /// [branchId] - Filial.
  ///
  /// [format] - csv | xlsx (standart csv).
  @GET('/v1/owner/reports/hourly/export')
  @DioResponseType(ResponseType.stream)
  Stream<String> reportHourlyExport({
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
    @Query('format') String? format,
  });

  /// Kitchen prep time report (tayyorlash vaqti).
  ///
  /// P6-33 (KDS v2): how long the kitchen took for the lines that reached it in the branch's business days `from`..`to`.
  /// (YYYY-MM-DD, default today; at most 31 days; the branch's day start, the store's time zone): `count`, `median_seconds`,.
  /// `p90_seconds`, and against the time targets `with_target`, `over_target`, `over_target_share` (percent, a string),.
  /// for the whole branch (`summary`), per station, per dish (busiest first) and per local hour (0–23, all 24 rows).
  /// A line counts from when it reached the kitchen (`sent_at`; an online line: the order's acceptance) to its.
  /// `ready_at` bump; voided lines never. `orders`: each order's first line in to its kitchen done (the expo's.
  /// assembly, else its last line ready). `expo`: the expo station's assembly time (last line ready → assembled), null.
  /// without an expo station. `station_id` narrows the lines (not `orders`). Needs reports.view and the module `kds`.
  ///
  /// [branchId] - Required unless the caller is bound to a branch.
  ///
  /// [from] - First business day, YYYY-MM-DD (default: today).
  ///
  /// [to] - Last business day, YYYY-MM-DD (default: from; at most 31 days).
  ///
  /// [stationId] - Only this station's lines (a station of the branch).
  @GET('/v1/owner/reports/kitchen-times')
  Future<GetV1OwnerReportsKitchenTimesResponse> prepTimeReportShow({
    @Query('branch_id') int? branchId,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('station_id') int? stationId,
  });

  /// Service quality.
  ///
  /// How the restaurant handles its marketplace orders (Telegram and the mobile app) in the period, by the day they.
  /// were placed: `acceptance_rate` and `cancel_rate` (percent, one decimal), the average time to accept (not paid.
  /// online) and to get ready after acceptance in seconds, and the ratings of the period (count, average, 1-5 spread,.
  /// a weekly series; no comments or authors). Same rules as the platform's store quality check, for the restaurant's.
  /// own period. `branch_id` narrows to a branch.
  ///
  /// `closed_minutes`: the minutes the restaurant could not take orders during its working hours (the owner's switch,.
  /// a suspension or debt lock, with `branch_id` also that branch's pause), up to now; today's working hours are used.
  /// for the whole period. `closed_minutes_by` splits them into the restaurant's own (`owner`) and the platform's.
  /// (`platform`). `closed_minutes_from` is the first day counted when the period starts before the availability.
  /// journal does (else null); all three are null when the period ends before it.
  ///
  /// [from] - Birinchi kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.
  ///
  /// [branchId] - Filial.
  @GET('/v1/owner/reports/quality')
  Future<GetV1OwnerReportsQualityResponse> reportQuality({
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
  });

  /// Sales for a period.
  ///
  /// `from` and `to` (YYYY-MM-DD, both included, at most 366 days) are calendar days of the store's timezone; an.
  /// order counts on the day it was placed (`period.basis` is `created_at`). `revenue` is the total of the delivered.
  /// orders. `series` has one row per `group_by` bucket (day; week from Monday; month), zeros included. `branch_id`.
  /// narrows to a branch (a branch-bound manager always gets theirs). Money is a string with two decimals.
  ///
  /// `include` (comma list) adds `weekdays` (seven rows, Monday first: orders, delivered, revenue, and how many such.
  /// days the period has) and `heatmap` (7 weekdays x 24 hours of order counts, the hour the order was placed in the.
  /// store's timezone) and `hours` (24 rows, hour 0-23 of the store's timezone: orders placed, delivered, revenue; `basis` is.
  /// `created_at`, unlike the till's hours of /owner/reports/hourly); all add up to `summary`. `compare` (`previous_period` | `previous_year`) adds `previous` (the.
  /// same report for the earlier period; a period of whole weeks (7, 14, 28 ... days) goes back 52 weeks for the year so weekdays line up) and.
  /// `delta` (per summary figure: the difference and the whole-percent change, null when the earlier period had.
  /// none). The till's hours (money taken by the hour) are a different basis: GET /owner/reports/hourly.
  ///
  /// [from] - Birinchi kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.
  ///
  /// [branchId] - Filial.
  ///
  /// [groupBy] - day | week | month (standart day).
  ///
  /// [include] - Vergul bilan: weekdays, heatmap, hours.
  ///
  /// [compare] - previous_period | previous_year.
  @GET('/v1/owner/reports/sales')
  Future<GetV1OwnerReportsSalesResponse> reportSales({
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
    @Query('group_by') String? groupBy,
    @Query('include') String? include,
    @Query('compare') String? compare,
  });

  /// Best sellers for a period.
  ///
  /// Among the delivered orders, by the name the item had when sold: `sort` quantity (default) or revenue, `limit`.
  /// 1–50 (default 10). `quantity` is a whole number for pieces and a decimal for kg / l.
  ///
  /// P6-31: a combo is counted as the combo; `combo_parts` counts the dishes sold inside combos (`in_combos`), on their.
  /// own lines (`alone`) and both (`total`): "lavash 120 = 80 + 40". Empty without combos.
  ///
  /// [from] - Birinchi kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.
  ///
  /// [branchId] - Filial.
  ///
  /// [limit] - 1–50, standart 10.
  ///
  /// [sort] - quantity | revenue.
  @GET('/v1/owner/reports/top-products')
  Future<GetV1OwnerReportsTopProductsResponse> reportTopProducts({
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
    @Query('limit') int? limit,
    @Query('sort') String? sort,
  });
}
