// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/approval_request.dart';
import '../models/claim_request.dart';
import '../models/get_v1_app_config_response.dart';
import '../models/get_v1_checkout_attempts_key_response.dart';
import '../models/get_v1_me_sign_in_notice_response.dart';
import '../models/phone_change_finish_request.dart';
import '../models/phone_change_prove_request.dart';
import '../models/phone_change_request.dart';
import '../models/post_v1_auth_phone_approval_decline_response.dart';
import '../models/post_v1_auth_phone_approval_response.dart';
import '../models/post_v1_auth_phone_claim_response.dart';
import '../models/post_v1_me_phone_change_finish_response.dart';
import '../models/post_v1_me_phone_change_prove_response.dart';
import '../models/post_v1_me_phone_change_response.dart';
import '../models/post_v1_me_sign_in_notice_id_answer_response.dart';
import '../models/sign_in_notice_answer_request.dart';

part 'customer_app_api.g.dart';

@RestApi()
abstract class CustomerAppApi {
  factory CustomerAppApi(Dio dio, {String? baseUrl}) = _CustomerAppApi;

  /// App configuration.
  ///
  /// The customer app's first request: no token, answered whether the app is switched on or not. `enabled`: sign-in.
  /// through the app is open. `release.state` is `outdated` when the `X-Rizqim-App-Version` header is a version.
  /// (`1.4.0`) below `release.min_version` (the app then takes no new order and offers `release.url`), else `ok`:.
  /// also without the header or with one that is no version. `links`: the pages the app opens.
  ///
  /// [xRizqimAppVersion] - The app's version, MAJOR.MINOR.PATCH.
  @GET('/v1/app/config')
  Future<GetV1AppConfigResponse> appConfigShow({
    @Header('X-Rizqim-App-Version') String? xRizqimAppVersion,
  });

  /// Sign-in approval: state.
  ///
  /// Asked by the app while the holder confirms the sign-in in Telegram. `state`: `pending`, or once `approved` with.
  /// `claim_token`, `opened_month` and `expires_in` (the next call is a 410). 410 `approval_denied`,.
  /// `approval_expired` (expired, unknown or used).
  @POST('/v1/auth/phone/approval')
  Future<PostV1AuthPhoneApprovalResponse> signInStepsApproval({
    @Body() required ApprovalRequest body,
  });

  /// Sign-in approval: "I cannot reach Telegram".
  ///
  /// Ends the approval at once and signs in to a new, empty account of this phone (the sign-in answer,.
  /// `is_new_user: true`). 410 as POST /auth/phone/approval. 429 `new_account_limit`: too many new accounts were.
  /// opened on this phone lately; `retry_after_days` (and the message) says in how many days it works again.
  @POST('/v1/auth/phone/approval/decline')
  Future<PostV1AuthPhoneApprovalDeclineResponse> signInStepsDecline({
    @Body() required ApprovalRequest body,
  });

  /// Claim the existing account or start a new one.
  ///
  /// The sign-in answer: `mine` signs in to the account that holds the phone (`is_new_user: false`), `not_mine` to a.
  /// new, empty one (`is_new_user: true`). 410 `claim_expired` (expired, unknown or used). 429 `new_account_limit`:.
  /// `not_mine` was answered too often on this phone lately; `mine` still works with a new sign-in.
  @POST('/v1/auth/phone/claim')
  Future<PostV1AuthPhoneClaimResponse> signInStepsClaim({
    @Body() required ClaimRequest body,
  });

  /// Checkout attempt.
  ///
  /// What became of the caller's POST /orders with this Idempotency-Key (asked after a lost answer or a return from.
  /// the payment page): `state` `placed` with `order_uuid`, `order_number`, `status` (of now) and, for an online.
  /// order that can still be paid, `payment_url` and `payment_expires_at` (`placed` alone: the order was placed and is.
  /// with another account now); or `in_progress`: nothing is known yet, ask again shortly.
  /// 404 `not_found`: nothing was placed with this key by this caller, and nothing will be: from this answer on.
  /// POST /orders with the key is a 409 `attempt_abandoned`, also one that was sent before and comes late. The order.
  /// is sent again with a new key. Keys are known for 24 hours. Works for the Mini App too, whether or not the customer app is switched on.
  @GET('/v1/checkout/attempts/{key}')
  Future<GetV1CheckoutAttemptsKeyResponse> checkoutAttemptShow({
    @Path('key') required String key,
  });

  /// Phone change: start.
  ///
  /// `change_token`, `method` (`old_phone`: an SMS code goes to the old phone; `telegram`: the bot asks to pick.
  /// `match_code`) and `expires_in`. 403 `not_app_session`, 422 `same_phone`, 409 `deletion_pending` or.
  /// `review_account` (the store reviewers' account keeps its phone).
  @POST('/v1/me/phone-change')
  Future<PostV1MePhoneChangeResponse> phoneChangeStart({
    @Body() required PhoneChangeRequest body,
  });

  /// Phone change: finish.
  ///
  /// `user` with the new phone, proved by SMS now; the account's other app sessions end. 409 `not_proved`,.
  /// `phone_taken`; 422 `code_invalid`; 410 `change_expired`.
  @POST('/v1/me/phone-change/finish')
  Future<PostV1MePhoneChangeFinishResponse> phoneChangeFinish({
    @Body() required PhoneChangeFinishRequest body,
  });

  /// Phone change: prove the account is yours.
  ///
  /// `state`: `pending` (the bot's answer is awaited) or `proved` (an SMS code then goes to the new phone).
  /// 422 `code_invalid`, 410 `change_denied`, `change_expired`.
  @POST('/v1/me/phone-change/prove')
  Future<PostV1MePhoneChangeProveResponse> phoneChangeProve({
    @Body() required PhoneChangeProveRequest body,
  });

  /// Sign-in notice.
  ///
  /// `notice`: the latest unanswered "signed in on a new device" notice of the account about a sign-in later than.
  /// the caller's own (`id`, `device_name`, `platform`, `signed_in_at`), or null.
  @GET('/v1/me/sign-in-notice')
  Future<GetV1MeSignInNoticeResponse> signInNoticeShow();

  /// Answer a sign-in notice.
  ///
  /// `not_me` ends every app session of the account (the caller's too) and forgets every device. 404 `not_found`.
  /// (another account's, a sign-in that is not later than the caller's own, or none), 409 `already_answered`.
  @POST('/v1/me/sign-in-notice/{id}/answer')
  Future<PostV1MeSignInNoticeIdAnswerResponse> signInNoticeAnswer({
    @Path('id') required String id,
    @Body() required SignInNoticeAnswerRequest body,
  });
}
