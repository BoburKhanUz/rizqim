// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_owner_reports_branches_response.dart';
import '../models/get_v1_owner_reports_cancellations_response.dart';
import '../models/get_v1_owner_reports_cohorts_response.dart';
import '../models/get_v1_owner_reports_customers_response.dart';
import '../models/get_v1_owner_reports_daily_settings_response.dart';
import '../models/get_v1_owner_reports_day_response.dart';
import '../models/get_v1_owner_reports_day_story_response.dart';
import '../models/get_v1_owner_reports_funnel_response.dart';
import '../models/get_v1_owner_reports_hourly_response.dart';
import '../models/get_v1_owner_reports_kitchen_times_response.dart';
import '../models/get_v1_owner_reports_menu_conversion_response.dart';
import '../models/get_v1_owner_reports_profit_response.dart';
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
  /// out of the drawers), "Qozondan qancha chiqdi" and "Hisobdan chiqarish" (branches with batches) and "Ma'lumot" (store,.
  /// period, limits). Recorded in the audit log. Rate limited (`report-csv`). The owner, and a manager with.
  /// `costs.view` (or `costs.manage`), also gets "Tannarx", "Foyda" and "Food cost %" on "Sotuv" (the recorded cost of the sold.
  /// lines, see GET /owner/reports/profit); for everyone else the workbook has no cost figure.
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

  /// Cohorts.
  ///
  /// Customers by the month of their first delivered order at the store (the store's time zone): one row per month,.
  /// the last `months` (6–24, default 12) ending with the current one, oldest first. Every list is `months` long.
  /// and its index is the number of months since the cohort's own (0): `retention` (the cohort's customers who.
  /// ordered that month, in percent with one decimal), `orders`, `revenue`, and `ltv` (revenue so far per customer.
  /// of the cohort). A month that has not started is null; a month with no new customer has `customers` 0 and no.
  /// share. Counts and sums only. From the nightly count (`computed_at`). Store-wide. An empty `months` is the.
  /// default. Not for a staff PIN session on a terminal (403 `staff_session_not_allowed`).
  ///
  /// [months] - 6–24, standart 12.
  @GET('/v1/owner/reports/cohorts')
  Future<GetV1OwnerReportsCohortsResponse> customerReportCohorts({
    @Query('months') int? months,
  });

  /// Customers of a period.
  ///
  /// New and returning customers among the period's delivered orders (`from`..`to`, YYYY-MM-DD, both included, at.
  /// most 366 days of the store's time zone; an order counts on the day it was placed, `period.basis` is.
  /// `created_at`). A customer is counted for the orders they placed themselves, in Telegram or the mobile app; the.
  /// till's and the aggregators' delivered orders have no customer and are the `anonymous` block, so.
  /// `summary.revenue` + `anonymous.revenue` is the revenue of GET /owner/reports/sales for the same query.
  ///
  /// `summary`: `new` (the first delivered order at the store is in the period), `returning` (it was before it),.
  /// `active` = both, `repeat_rate` = returning ÷ active in percent with one decimal, `frequency` = delivered orders.
  /// per active customer (two decimals); both null without a customer. `new_revenue` + `returning_revenue` =.
  /// `revenue`. `partially_refunded`: approved partial refunds of customer orders (not of the till's or the.
  /// aggregators') decided in the period (never taken off the revenue).
  /// `months`: the period's days of each calendar month; `returned_30d` is the share of the month's new customers who.
  /// ordered again less than 30 days after their first order, null (`complete` false) until 30 days after the.
  /// month's end. `histogram`: customers by the number of orders they placed in the period.
  ///
  /// `top`: the store's 20 regulars of ALL TIME (at least 2 delivered orders, most orders first): a short name.
  /// ("Aziz R."), a masked phone, their orders and revenue, the day of the last order and `key`, an opaque code of.
  /// the customer ("c" and 11 hex digits) that is the same in every answer of this store and means nothing.
  /// elsewhere. The store's own staff, the RIZQIM team and deleted accounts are left out. Null when one branch is.
  /// asked for (the list is the whole store's).
  ///
  /// `branch_id` narrows the period's figures to a branch; new and returning stay about the store (the first order.
  /// at any branch). A caller bound to one branch always gets their branch, and `new`, `returning`, `repeat_rate`,.
  /// `new_revenue`, `returning_revenue` and the months' `new`, `returning`, `returned_30d` are null for them: those.
  /// are figures about the whole store. First orders come from the nightly count (`computed_at`); a customer who.
  /// ordered since counts by their orders of the period. While `computed_at` is null (the first count has not run).
  /// the same fields are null with `collecting` true: not counted yet. `collecting` false: the customer statistics.
  /// are switched off platform-wide and everything is zero. Kept for two minutes (so a figure may be up to two.
  /// minutes old). Not for a staff PIN session on a terminal (403 `staff_session_not_allowed`).
  ///
  /// [from] - Birinchi kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.
  ///
  /// [branchId] - Filial (filialga bog'langan menejer uchun doim o'ziniki).
  @GET('/v1/owner/reports/customers')
  Future<GetV1OwnerReportsCustomersResponse> customerReportCustomers({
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
  ///
  /// `include_profit` (A1, off by default): after the report, a profit message of the day (recorded profit, food.
  /// cost %, recipe coverage %; with a low coverage it says so and gives no profit figure). It goes ONLY to.
  /// private chats — the owners, and the managers who hold `costs.view` or `costs.manage` (a manager tied to a.
  /// branch: that branch's figures only) — never to the store's group, whatever `recipients` is. Absent or null:.
  /// kept as it is.
  /// Switching it on needs `costs.view` or `costs.manage` (403 `costs_permission_required`).
  ///
  /// `include_low_stock` (A3, on by default): after the report, a stock message per branch of the report — the.
  /// ingredients at or below their threshold ("kam qoldi", at most 15 a branch), the counts waiting for approval.
  /// and the number of write-offs of the day. Quantities only, never a price or an amount, so it goes to the.
  /// report's own chats (the store's group too) and needs no costs permission. Not sent when there is nothing to.
  /// say. Absent or null: kept as it is.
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
  /// online orders of the day that were not paid at the till; `grand_total` = `sales.received` + `online.revenue` + `late_payments.amount`.
  /// `late_payments`: money a till took offline that reached the server after its shift was closed, adopted by a.
  /// shift of this day (not in `sales` or `by_tender`; revenue of this day).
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

  /// Why the day earned more or less ("Kechagi kun").
  ///
  /// A finished business day (default: yesterday) against the same weekday a week before; when that week was a holiday, sold.
  /// nothing or next to nothing (under 30 % of what these weekdays usually take) or its shift is still open: two, three or.
  /// four weeks before. `mode` is what the figures are: `profit`, the profit report's `profit_after_discount` to the tiyin.
  /// (for a caller who may see costs, when both days have enough costed sales), or `revenue`, the dishes' takings less the.
  /// discounts; then nothing in the answer tells of costs.
  ///
  /// `state`: `compared`; `no_base` (no day to compare with) and `base_open` (its shift, of `base_date`, is not closed): only.
  /// `value`; `no_sales`: nothing was sold; `open` (a shift is open) and `future`: no figures. `holiday`: the day is a.
  /// holiday of every branch that sold something.
  ///
  /// `coverage_percent`: the share of the sales that has a cost, when `value` is the profit of a part of them; null: of all.
  /// `compared_value`: a cost worked out by another recipe on one of the days would make a difference nobody earned, so the.
  /// dishes and additions whose recipe was written, corrected or missing are left out: `compared_value` (the day), `base_value`.
  /// and `difference` are without them; null: of all. When what is left out sold for much more or less, `mode` is `revenue`.
  /// `refunded`: the money given back on the day, taken off no figure here; null: none.
  ///
  /// `reasons`: at most four, the largest first; `amount` is signed (above zero it added to the day), and never more than the.
  /// facts beside it explain. They and `other` add up to `difference` exactly, no so'm is in two. `kind` says which facts a.
  /// reason has, the others are null: `branch_closed`, `branch_opened` (`name`: a branch that sold on one of the days only,.
  /// always first), `sold_at_loss` (`name`, `quantity`, `base_quantity`, `unit`, `price`: what each one sold below its cost.
  /// loses; `channel` and `branch` when it does so there alone; before the reasons below), `sold_out`, `taken_off` (`name`,.
  /// `branch` when there are more, `at`, `unit`, `base_quantity`: sold after that hour on the other day), `not_on_sale` (the same without `at`: the whole day), `dish_quantity` (`name`, `quantity`,.
  /// `base_quantity`, `unit`), `channel_orders` (`channel`, `count`, `base_count`: orders), `average_bill` (`channel`, `count`,.
  /// `price`, `base_price`: an order's average), `additions` (`price`, `base_price`: what they brought, less their cost in.
  /// mode `profit`), `discount` (`price`, `base_price`: given away), `menu_price` (`name`, `price`, `base_price`, `quantity`:.
  /// sold since the change, `unit`), `ingredient_price` (`name`, `price` and `base_price` per `unit`, `quantity`: how much was.
  /// used), `dish_cost` (none: the dishes cost more or less to make).
  ///
  /// `direction`: `up`, `down`, `same` (almost nothing changed: no reasons), `none` (not compared).
  /// A branch-bound manager always gets their branch. The result is kept for a minute.
  ///
  /// [date] - Biznes kun (YYYY-MM-DD); standart: kechagi.
  ///
  /// [branchId] - Filial.
  @GET('/v1/owner/reports/day-story')
  Future<GetV1OwnerReportsDayStoryResponse> reportDayStory({
    @Query('date') String? date,
    @Query('branch_id') int? branchId,
  });

  /// Download a report as CSV.
  ///
  /// `report`: `orders` (one row per order, at most 93 days and 50 000 orders), `sales` (the `group_by` series and a.
  /// total row, at most 366 days) or `products` (the top 50, `sort` as in top-products), and the analytics tables.
  /// `weekdays`, `heatmap`, `hours` (orders by the hour placed, `created_at` basis), `branches` (`compare` as in the branches report), `cancellations` and `quality` (at most.
  /// 366 days). `funnel` and `menu_conversion` (the Mini App funnel and menu conversion: whole finished weeks, only weeks with enough.
  /// visitors, store-wide; 403 `store_wide_report` for a caller bound to one branch; csv or xlsx). `customers` (the.
  /// customer report: summary, months, orders per customer and the regulars as a code, a short name, orders, revenue.
  /// and the last order, never a phone; a branch-bound caller gets their branch, no regulars and no new/returning.
  /// figures) and `cohorts` (the cohort table: `months` 6–24 instead of `from`/`to`; store-wide, 403.
  /// `store_wide_report`); csv or xlsx, not for a staff PIN session on a terminal (403 `staff_session_not_allowed`),.
  /// each download recorded in the audit log once the file is built (`reports.customers_exported`, with the branch).
  /// The `customers` file is the only one with customer data: the regulars' short names ("Aziz R."), no phone. `format` is `csv` (default) or `xlsx`: the analytics tables are also available as an Excel workbook.
  /// (a sheet per table, a title row with the period, time zone and basis first); `orders`, `sales` and `products` are CSV only. Streamed as `text/csv; charset=UTF-8` with a.
  /// BOM; money in UZS with two decimals; times in the store's timezone. No customer data in any other file.
  /// Too many orders for one file: 422, pick a shorter period. Rate limited (`report-csv`).
  ///
  /// [report] - orders | sales | products | weekdays | heatmap | hours | branches | cancellations | quality | funnel | menu_conversion | customers | cohorts.
  ///
  /// [months] - cohorts uchun: 6–24 (standart 12); from/to o'rniga.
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
    @Query('months') int? months,
    @Query('format') String? format,
    @Query('compare') String? compare,
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
    @Query('group_by') String? groupBy,
    @Query('sort') String? sort,
  });

  /// Mini App funnel of the store.
  ///
  /// How many Mini App sessions reached each step at this store: opened the store's page (`store_view`: any activity.
  /// at the store), added to the cart, pressed "order", placed the order, the order was confirmed and delivered (as.
  /// the orders are now). `confirmed` depends on the payment method: an online payment is confirmed when it is paid,.
  /// whatever the restaurant did; any other order (cash, card at the door) when the restaurant accepted it. A later.
  /// step implies the earlier ones (a session that ordered from a cart kept from yesterday still counts in "added to.
  ///      * the cart"), so no step is larger than the one before. One customer adds at most 3 sessions a week to each.
  /// count. `of_previous` and `of_first` are percents with one decimal, null when the base is 0. Staff accounts are.
  /// never counted.
  ///
  /// `from`..`to` (at most 366 days) is widened to whole weeks, Monday to Sunday of the store's time zone (`period`;.
  /// at most 53 widened weeks). A week is `shown` only when it has ended (a running week is never shown, not even.
  /// in part: `reason` `not_finished`) and at least `min_group` different customers visited the store in it;.
  /// otherwise its counts are null and it is left out of `steps` (`reason` `below_minimum`: too few visitors, none,.
  /// or the week ended a few hours ago and is counted in the night). `suppressed_weeks`: the weeks not shown, for.
  /// either reason. A week is counted in the night after its Sunday and again the next night; after that its.
  /// numbers never change. `orders_without_session`: customer orders of the week from the Mini App or the mobile.
  /// app whose session is unknown (they are in the sales reports, not in the steps). `data_since`: the store's first.
  /// shown week, whatever period is asked. `collecting` false: the statistics are switched off platform-wide and.
  /// everything is empty.
  ///
  /// [from] - Birinchi kun (YYYY-MM-DD); haftaning dushanbasigacha kengaytiriladi.
  ///
  /// [to] - Oxirgi kun (YYYY-MM-DD); haftaning yakshanbasigacha kengaytiriladi. Ko'pi bilan 53 hafta.
  @GET('/v1/owner/reports/funnel')
  Future<GetV1OwnerReportsFunnelResponse> funnelReportFunnel({
    @Query('from') String? from,
    @Query('to') String? to,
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

  /// Menu conversion.
  ///
  /// Per dish, in the weeks shown by the funnel (same widening, same rules: a running week or a week with too few.
  /// visitors adds nothing): sessions that opened the dish (`view_sessions`), sessions that added it to the cart,.
  /// and the quantity sold in delivered Mini App orders placed on those days. A dish with fewer than 2 viewing.
  /// sessions in those weeks is left out. `cart_rate` = cart ÷ views in percent (it can pass 100: a dish is also.
  /// added straight from the menu, without opening it). The days are added up, so a customer coming back on another.
  /// day is counted again. Most viewed first, `limit` 1–100 (default 50). A dish removed from the menu is named.
  /// "O'chirilgan taom".
  ///
  /// [from] - Birinchi kun (YYYY-MM-DD); haftaning dushanbasigacha kengaytiriladi.
  ///
  /// [to] - Oxirgi kun (YYYY-MM-DD); haftaning yakshanbasigacha kengaytiriladi. Ko'pi bilan 53 hafta.
  ///
  /// [limit] - 1–100, standart 50.
  @GET('/v1/owner/reports/menu-conversion')
  Future<GetV1OwnerReportsMenuConversionResponse> funnelReportMenuConversion({
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('limit') int? limit,
  });

  /// Profit of a period (tannarx kartasi).
  ///
  /// What was sold in the business days `from`..`to` (at most 93), what it cost and what is left. The sales are the.
  /// accountant workbook's (the lines on the paid bills of the period's shifts) plus the delivered online orders.
  /// that did not pass the till. The owner's, or a manager's with `costs.view` (or `costs.manage`; `reports.view` is not.
  /// asked): never a floor role, never from a staff PIN session.
  ///
  /// `basis=recorded` (default): what each line cost when it was sold. Only lines with a recorded cost count:.
  /// `profit` = `costed_revenue` - `cost`, `food_cost_percent` = `cost` / `costed_revenue`, and `coverage_percent`.
  /// = `costed_revenue` / `revenue`. The revenue of the other lines is `uncosted_revenue` (in `totals.uncosted`:.
  /// `no_recipe` sold before the dish had a recipe, `price_missing` an ingredient without a price, `pending` not.
  /// costed yet) and is never part of the profit. Always show the coverage beside the profit.
  /// `basis=current`: an estimate (`estimate` true) — the quantities sold x today's recipe and prices; modifiers.
  /// are not counted, combos and daily sets are not covered.
  ///
  /// `group_by`: `dish` (default; a row per dish and variant as sold, with `quantity`), `category`, `day` (business.
  /// day, `date`). A row's profit is before the bills' discount; `totals.discount` is subtracted once in.
  /// `totals.profit_after_discount`. Channel commission is not subtracted (`limits`). Money is a string with two.
  /// decimals, percents have one decimal and are null when their base is zero. `branch_id` narrows to a branch (a.
  /// branch-bound manager always gets theirs).
  ///
  /// [from] - Birinchi biznes kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi biznes kun (YYYY-MM-DD), ko'pi bilan 93 kun.
  ///
  /// [branchId] - Filial.
  ///
  /// [groupBy] - dish | category | day (standart dish).
  ///
  /// [basis] - recorded | current (standart recorded; current — bugungi narxda, taxminiy).
  @GET('/v1/owner/reports/profit')
  Future<GetV1OwnerReportsProfitResponse> reportProfit({
    @Query('from') String? from,
    @Query('to') String? to,
    @Query('branch_id') int? branchId,
    @Query('group_by') String? groupBy,
    @Query('basis') String? basis,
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
