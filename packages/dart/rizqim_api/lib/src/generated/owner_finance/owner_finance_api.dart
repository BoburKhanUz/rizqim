// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_owner_finance_response.dart';
import '../models/post_v1_owner_finance_top_up_response.dart';
import '../models/post_v1_owner_payouts_response.dart';
import '../models/v1_owner_finance_top_up_request_body.dart';
import '../models/v1_owner_payouts_request_body.dart';

part 'owner_finance_api.g.dart';

@RestApi()
abstract class OwnerFinanceApi {
  factory OwnerFinanceApi(Dio dio, {String? baseUrl}) = _OwnerFinanceApi;

  /// Get store balance details and recent financial transactions.
  ///
  /// finance.view (the owner; an owner may grant it to managers), never from a terminal PIN session. The balances are.
  /// numbers (as since v1); every other amount is a two-decimal string. Card numbers are masked, in notes too.
  @GET('/v1/owner/finance')
  Future<GetV1OwnerFinanceResponse> ownerFinanceIndex();

  /// Initiate a store balance top-up payment.
  ///
  /// P4-32: 422 with `code` payment_provider_inactive when the RIZQIM team switched the provider off (Tizim → To'lov.
  /// tizimlari), `payment_provider_unconfigured` when the platform's merchant ids for it are not set (nothing is.
  /// created). In test mode Payme opens its sandbox checkout. The payment returns to the partner panel's Moliya page.
  /// (PARTNER_WEB_URL).
  @POST('/v1/owner/finance/top-up')
  Future<PostV1OwnerFinanceTopUpResponse> ownerFinanceInitiateTopup({
    @Body() required V1OwnerFinanceTopUpRequestBody body,
  });

  /// Create a new payout request.
  ///
  /// Answers the request in the shape of GET /owner/payouts (card masked), never the stored card number. An.
  /// `Idempotency-Key` header (one per form attempt) makes a retry safe: the same key with the same body within 24.
  /// hours returns the first answer (header `Idempotent-Replayed: true`) and creates nothing; with another body 409.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/owner/payouts')
  Future<PostV1OwnerPayoutsResponse> ownerFinanceRequestPayout({
    @Body() required V1OwnerPayoutsRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });
}
