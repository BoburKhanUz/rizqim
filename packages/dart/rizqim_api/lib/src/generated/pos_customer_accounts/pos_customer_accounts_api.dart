// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/customer_account_kind.dart';
import '../models/get_v1_pos_customer_accounts_debtors_response.dart';
import '../models/get_v1_pos_customer_accounts_response.dart';
import '../models/get_v1_pos_customer_accounts_uuid_reminder_response.dart';
import '../models/get_v1_pos_customer_accounts_uuid_response.dart';
import '../models/get_v1_pos_customer_accounts_uuid_statement_response.dart';
import '../models/patch_v1_pos_customer_accounts_uuid_response.dart';
import '../models/post_v1_pos_customer_accounts_response.dart';
import '../models/post_v1_pos_customer_accounts_uuid_adjustments_response.dart';
import '../models/post_v1_pos_customer_accounts_uuid_reminder_response.dart';
import '../models/post_v1_pos_customer_accounts_uuid_repayments_response.dart';
import '../models/v1_pos_customer_accounts_request_body.dart';
import '../models/v1_pos_customer_accounts_uuid_adjustments_request_body.dart';
import '../models/v1_pos_customer_accounts_uuid_reminder_request_body.dart';
import '../models/v1_pos_customer_accounts_uuid_repayments_request_body.dart';
import '../models/v1_pos_customer_accounts_uuid_request_body.dart';

part 'pos_customer_accounts_api.g.dart';

@RestApi()
abstract class PosCustomerAccountsApi {
  factory PosCustomerAccountsApi(Dio dio, {String? baseUrl}) =
      _PosCustomerAccountsApi;

  /// Customer accounts.
  ///
  /// Search by `q` (name, group or phone digits); `debtors=1`: only those who owe, biggest debt first. Paginated.
  /// (`per_page` up to 100).
  ///
  /// [q] - Name, group name or phone digits.
  ///
  /// [debtors] - Only accounts with a debt.
  ///
  /// [kind] - P6-44: only nasiya (customer) or corporate accounts.
  ///
  /// [perPage] - Up to 100 (default 30).
  @GET('/v1/pos/customer-accounts')
  Future<GetV1PosCustomerAccountsResponse> customerAccountIndex({
    @Query('q') String? q,
    @Query('debtors') bool? debtors,
    @Query('kind') CustomerAccountKind? kind,
    @Query('per_page') int? perPage,
  });

  /// Open a customer account.
  ///
  /// `name` required; `phone` (+998…, unique in the store), `group_name`, `credit_limit` (null: no limit; 0: no credit),.
  /// `note`, `branch_id` (only that branch; default: store-wide, a branch-bound manager's own branch). P6-44: `kind`.
  /// corporate (needs the corporate_accounts module) with `company_name`, `inn` (9 or 14 digits), `contact_name`,.
  /// `contact_phone`, `invoice_email`, `monthly_limit` (null: none), `charge_approval` (default false for a.
  /// corporate account: a lunch at the till needs no manager), `talon_mode` none|daily_limit|subscription. Needs.
  /// customer_accounts.manage; P3-26: a cashier at the till (pos.take_payment) sends a manager's one-time.
  /// `approval_token` for customer_accounts.manage (POST /pos/approvals; 403 `approval_required` without).
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/pos/customer-accounts')
  Future<PostV1PosCustomerAccountsResponse> customerAccountStore({
    @Body() required V1PosCustomerAccountsRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Debtors.
  ///
  /// Everyone who owes, biggest debt first (up to 500), and the total debt.
  @GET('/v1/pos/customer-accounts/debtors')
  Future<GetV1PosCustomerAccountsDebtorsResponse> customerAccountDebtors();

  /// A customer account, with its last 20 entries
  @GET('/v1/pos/customer-accounts/{uuid}')
  Future<GetV1PosCustomerAccountsUuidResponse> customerAccountShow({
    @Path('uuid') required String uuid,
  });

  /// Change a customer account.
  ///
  /// Only the fields sent change; `is_blocked: true` stops new credit (repayments still work). P6-44: the corporate.
  /// fields as on create; back to `kind` customer only without members (422 `account_has_members`). Needs.
  /// customer_accounts.manage; P3-26: a cashier (pos.take_payment) sends a manager's one-time `approval_token` for it.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @PATCH('/v1/pos/customer-accounts/{uuid}')
  Future<PatchV1PosCustomerAccountsUuidResponse> customerAccountUpdate({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') String? idempotencyKey,
    @Body() V1PosCustomerAccountsUuidRequestBody? body,
  });

  /// Correct the debt.
  ///
  /// `amount` > 0 adds to the debt, < 0 takes from it (a write-off); `note` required. The debt never goes below 0.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/pos/customer-accounts/{uuid}/adjustments')
  Future<PostV1PosCustomerAccountsUuidAdjustmentsResponse>
  customerAccountAdjust({
    @Path('uuid') required String uuid,
    @Body() required V1PosCustomerAccountsUuidAdjustmentsRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Debt reminder: preview.
  ///
  /// Wave U-1. The reminder of the nasiya debt as the customer would get it on Telegram, for the apps to show and.
  /// copy ("Nusxa olish"), and whether it can be sent now. `text`: plain text with the store, the debt in whole so'm.
  /// and the branch's phone — never the customer's name, phone or purchases; null only for a corporate account or one.
  /// without a debt. `channels.telegram`: the account's phone belongs to a customer of the bot who takes reminders.
  /// `enabled` and `cooldown_days`: the branch's `pos_settings.debt_reminders`. `can_send` with `reason` (and.
  /// `reason_text` for the screen): `debt_reminders_disabled`, `corporate_account`, `no_debt`, `no_phone`,.
  /// `no_telegram`, `reminder_cooldown` (see `next_allowed_at`), `quiet_hours` (only 09:00-21:00 on the store's.
  /// clock), `reminder_daily_limit`. `branch_id`: whose switch and phone apply when the account is store-wide and the.
  /// caller is not bound to a branch (default: the first branch with reminders on). Needs customer_accounts.manage.
  ///
  /// [branchId] - The branch whose reminder setting and phone apply (a store-wide account, a store-wide caller).
  @GET('/v1/pos/customer-accounts/{uuid}/reminder')
  Future<GetV1PosCustomerAccountsUuidReminderResponse> customerAccountReminder({
    @Path('uuid') required String uuid,
    @Query('branch_id') int? branchId,
  });

  /// Debt reminder: send.
  ///
  /// Wave U-1. Sends the customer the reminder on Telegram (only there: no SMS), with a button that lets them switch.
  /// reminders off. By hand only, one account at a time. Refused, with `data.reason`: 403 `debt_reminders_disabled`.
  /// (the branch's `pos_settings.debt_reminders.enabled` is off); 422 `corporate_account`, `no_debt`, `no_phone`,.
  /// `no_telegram`, `quiet_hours` (outside 09:00-21:00 on the store's clock; nothing is kept for later),.
  /// `reminder_cooldown` (one per account in `cooldown_days`; `data.next_allowed_at`), `reminder_daily_limit` (50 per.
  /// store per day). Audited as `customer_account.reminder_sent`. Never touches the debt or a payment. Needs.
  /// customer_accounts.manage. The `Idempotency-Key` header is required.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/customer-accounts/{uuid}/reminder')
  Future<PostV1PosCustomerAccountsUuidReminderResponse>
  customerAccountSendReminder({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() V1PosCustomerAccountsUuidReminderRequestBody? body,
  });

  /// Take a repayment.
  ///
  /// `amount` (at most the debt), `tender` cash|card|qr (`card_type`, `transaction_id`), `note`. Issues a CREDIT.
  /// receipt (`fiscal_receipt_uuid`); the owner is told on Telegram. The `Idempotency-Key` header is required.
  ///
  /// A `cash` repayment goes into a drawer: it is taken on a terminal whose shift is open and belongs to that shift.
  /// (its X/Z counts it); otherwise 409 `repayment_needs_shift`. Card and QR repayments need no shift.
  ///
  /// [idempotencyKey] - Required: a new UUID per action, the same one when retrying it (428 or 400 without).
  @POST('/v1/pos/customer-accounts/{uuid}/repayments')
  Future<PostV1PosCustomerAccountsUuidRepaymentsResponse> customerAccountRepay({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') required String idempotencyKey,
    @Body() required V1PosCustomerAccountsUuidRepaymentsRequestBody body,
  });

  /// Account statement.
  ///
  /// The entries between `from` and `to` (dates in the store's time zone, inclusive; default: the last 30 days), with.
  /// the debt before and after and the totals by type.
  ///
  /// [from] - First day, Y-m-d.
  ///
  /// [to] - Last day, Y-m-d, inclusive.
  @GET('/v1/pos/customer-accounts/{uuid}/statement')
  Future<GetV1PosCustomerAccountsUuidStatementResponse>
  customerAccountStatement({
    @Path('uuid') required String uuid,
    @Query('from') String? from,
    @Query('to') String? to,
  });
}
