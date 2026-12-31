// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_me_permissions_response.dart';
import '../models/post_v1_auth_logout_all_response.dart';
import '../models/post_v1_auth_logout_response.dart';
import '../models/post_v1_auth_phone_select_account_response.dart';
import '../models/post_v1_auth_phone_send_code_response.dart';
import '../models/post_v1_auth_phone_verify_response.dart';
import '../models/post_v1_auth_refresh_response.dart';
import '../models/post_v1_auth_telegram_response.dart';
import '../models/post_v1_phone_send_code_response.dart';
import '../models/v1_auth_phone_select_account_request_body.dart';
import '../models/v1_auth_phone_send_code_request_body.dart';
import '../models/v1_auth_phone_verify_request_body.dart';
import '../models/v1_auth_refresh_request_body.dart';
import '../models/v1_auth_telegram_request_body.dart';
import '../models/v1_phone_send_code_request_body.dart';
import '../models/v1_phone_verify_code_request_body.dart';

part 'auth_api.g.dart';

@RestApi()
abstract class AuthApi {
  factory AuthApi(Dio dio, {String? baseUrl}) = _AuthApi;

  /// POST /auth/logout: ends the session this token belongs to. A device-bound token also ends the device's refresh.
  /// tokens; a Mini App token just stops working.
  ///
  /// Without a valid access token (it ran out), the body's `refresh_token` names the session to end; the answer is.
  /// the same whatever that token is.
  @POST('/v1/auth/logout')
  Future<PostV1AuthLogoutResponse> tokenLogout();

  /// POST /auth/logout-all: ends every session of the user on every device (staff PIN sessions included)
  @POST('/v1/auth/logout-all')
  Future<PostV1AuthLogoutAllResponse> tokenLogoutAll();

  /// Finish a staff sign-in when the phone holds several staff accounts: the `selection_token` the verify call.
  /// answered with (single use, 5 minutes) and the chosen `user_id` from its `accounts`. A wrong, used or expired.
  /// token, or an account that was not offered, is 422 `selection_invalid` (sign in again with a new code).
  ///
  /// Phase 9 (C0-S1): the customer app sends `selection_token` and the chosen account's `ref` (no `user_id`, no.
  /// `device`: the install is the one of the verify call) and is answered like POST /auth/phone/verify (200 or 202).
  @POST('/v1/auth/phone/select-account')
  Future<PostV1AuthPhoneSelectAccountResponse> phoneLoginSelectAccount({
    @Body() required V1AuthPhoneSelectAccountRequestBody body,
  });

  /// `client: customer_mobile` (the customer app, while `customer_app.enabled` is on): a phone that holds no account.
  /// yet is texted too, out of a budget of its own, and past that budget it is answered the same 200 without an SMS:.
  /// the answer never says whether the phone holds an account. Without `client` nothing changes.
  ///
  /// `channel` (with `client` only) says how the code should come, and the answer then says how it came, in `channel`.
  /// `auto`: through the Telegram bot when the phone has exactly one customer account, with a Telegram that takes the.
  /// message (`telegram`, with `bot_url`, the bot's link or null: POST /auth/phone/verify then takes the code with.
  /// `channel: telegram`); otherwise by SMS (`sms`). `sms`: by SMS. Without `channel` the code goes by SMS and the answer.
  /// has only `code`. A phone gets one SMS a minute and one code of the bot a minute: after `telegram` the SMS can be asked.
  /// for at once.
  @POST('/v1/auth/phone/send-code')
  Future<PostV1AuthPhoneSendCodeResponse> phoneLoginSendCode({
    @Body() required V1AuthPhoneSendCodeRequestBody body,
  });

  /// Check the SMS code and sign in.
  ///
  /// Without `account` (or with `account: customer`) the customer holding the phone signs in (created when there is.
  /// none). With `account: staff` the store staff account holding it as its login phone does, and a `device` of type.
  /// `web`, `partner_mobile` or `courier` is required: 403 `staff_account_not_found` when there is none; 409.
  /// `account_selection_required` with `selection_token` and `accounts` when the phone holds several (the same person.
  /// in two stores), and the client then calls POST /auth/phone/select-account.
  ///
  /// P4-25: a phone that only a superadmin / RIZQIM team account holds never signs in here, in either mode: 403.
  /// `platform_account` ("Boshqaruv markazidan kiring"). A customer or staff account with the same phone signs in as usual.
  /// A blocked account is told so after the right code only: 403 `account_blocked`.
  ///
  /// Phase 9 (C0-S1): a customer signs in by phone only from the customer app: a `device` of type `customer_mobile`.
  /// with its `uuid` (else 422 `device_required`), and only while the app is switched on (else 403.
  /// `customer_app_off`; the code is not spent by either). The answer is the session (200), or 202.
  /// `approval_required` / `existing_account` when an account already holds the phone and this install is new to it.
  /// (the app goes on with POST /auth/phone/approval or /auth/phone/claim), or 409 `account_selection_required`.
  /// with `accounts` of `ref` and `opened_month` (POST /auth/phone/select-account with `ref`). A refused code is 422.
  /// with `reason`: `code_invalid`, or `code_expired` when it can fit no more (ask for a new one); the message is the.
  /// same. With `account: staff` that 422 carries no reason.
  ///
  /// `channel: telegram` (customer app only): `code` is the one the Telegram bot sent (POST /auth/phone/send-code.
  /// answered `channel: telegram`). A right one is answered with the session (200) at once: no 202, no 409. A code from an.
  /// SMS is refused here, and the bot's code without `channel`.
  @POST('/v1/auth/phone/verify')
  Future<PostV1AuthPhoneVerifyResponse> phoneLoginVerify({
    @Body() required V1AuthPhoneVerifyRequestBody body,
  });

  /// POST /auth/refresh {refresh_token, device_uuid}: spends the refresh token, returns a new access + refresh pair
  @POST('/v1/auth/refresh')
  Future<PostV1AuthRefreshResponse> tokenRefresh({
    @Body() required V1AuthRefreshRequestBody body,
  });

  /// Telegram sign-in (Mini App).
  ///
  /// `start_param` in the body is the legacy carrier of a staff invite, a friend's referral link and the.
  /// `store_<uuid>` store context, used only when the signed initData has none. Campaign and store-link attribution.
  /// (`c_<code>`, `s_<uuid>`) never reads it: only the `start_param` Telegram signed inside `initData` counts.
  ///
  /// A staff invite is never applied to somebody who is the owner or staff of another store, or the owner of the.
  /// inviting store, nor to a courier of it whose food is not delivered or brought back yet, when it gives another role: 409.
  /// with `data.reason` `invite_account_in_another_store` / `invite_owner_account` / `invite_courier_has_deliveries`, nothing is.
  /// changed. The client then repeats the call with `skip_invite: true` to sign in as the account the person has.
  @POST('/v1/auth/telegram')
  Future<PostV1AuthTelegramResponse> telegramAuthAuthenticate({
    @Body() required V1AuthTelegramRequestBody body,
  });

  @GET('/v1/me/permissions')
  Future<GetV1MePermissionsResponse> permissionShow();

  @POST('/v1/phone/send-code')
  Future<PostV1PhoneSendCodeResponse> phoneVerificationSendCode({
    @Body() required V1PhoneSendCodeRequestBody body,
  });

  @POST('/v1/phone/verify-code')
  Future<dynamic> phoneVerificationVerifyCode({
    @Body() required V1PhoneVerifyCodeRequestBody body,
  });
}
