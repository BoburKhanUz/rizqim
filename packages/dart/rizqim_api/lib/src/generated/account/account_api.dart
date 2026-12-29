// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_me_deletion_response.dart';
import '../models/post_v1_me_deletion_cancel_response.dart';
import '../models/post_v1_me_deletion_code_response.dart';
import '../models/post_v1_me_deletion_response.dart';
import '../models/v1_me_deletion_request_body.dart';

part 'account_api.g.dart';

@RestApi()
abstract class AccountApi {
  factory AccountApi(Dio dio, {String? baseUrl}) = _AccountApi;

  /// Deletion state.
  ///
  /// `state`: `none`, `pending` or `held`. While pending: `execute_after` (ISO 8601, UTC: the account is erased by.
  /// the daily job after this time). `held`: the day has passed and the erasure is held back; there is no.
  /// `execute_after`, and `held_reason` says why in general: `refund_due` (money is still to be returned to the.
  /// customer), `open_order`, `open_complaint`, or `new_date_pending` (nothing holds it any more: the new day,.
  /// two days ahead, is fixed the coming night and announced in Telegram). A former courier (from wave K2 on):.
  /// `courier_credit` (a store owes them: held until it is paid), `courier_debt` (they owe a store: held for 30 days.
  /// at most; the one held reason that may carry `execute_after`, the day the hold ends). Pending and held both carry.
  /// `keshbek_at_stake` (the keshbek that will be lost with the account, a decimal string), and both can be taken.
  /// back with POST /me/deletion/cancel.
  @GET('/v1/me/deletion')
  Future<GetV1MeDeletionResponse> accountDeletionShow();

  /// Ask for the account to be deleted.
  ///
  /// `code`: the SMS code (an account with a proved phone). `forfeit_keshbek: true` is required while the account.
  /// holds keshbek: it is lost when the account is erased, 14 days from now. Every session of the account ends at.
  /// once; signing in again during the wait works and shows the pending state. A repeated request answers the same.
  /// pending state.
  ///
  /// 422 `code_invalid`, `keshbek_confirmation_required` (+ `balance`); 403 `reauth_required` (a Telegram account.
  /// whose sign-in is older than 5 minutes); 409 `active_orders`, `staff_account`.
  @POST('/v1/me/deletion')
  Future<PostV1MeDeletionResponse> accountDeletionStore({
    @Body() V1MeDeletionRequestBody? body,
  });

  /// Take the request back.
  ///
  /// 409 `not_requested`.
  @POST('/v1/me/deletion/cancel')
  Future<PostV1MeDeletionCancelResponse> accountDeletionCancel();

  /// Send the confirmation code.
  ///
  /// An SMS code to the phone the account proved. 409 `active_orders` (an unfinished order, or money still to be.
  /// given back to the customer: the message says which), `staff_account`; 422 `phone_not_verified` (a Telegram account without a proved phone needs no code: it confirms.
  /// POST /me/deletion with a sign-in of the last 5 minutes); 429.
  @POST('/v1/me/deletion/code')
  Future<PostV1MeDeletionCodeResponse> accountDeletionCode();
}
