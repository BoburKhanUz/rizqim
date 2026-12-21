// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/post_v1_client_errors_response.dart';
import '../models/post_v1_pos_client_errors_response.dart';
import '../models/v1_client_errors_request_body.dart';
import '../models/v1_pos_client_errors_request_body.dart';

part 'client_errors_api.g.dart';

@RestApi()
abstract class ClientErrorsApi {
  factory ClientErrorsApi(Dio dio, {String? baseUrl}) = _ClientErrorsApi;

  /// Report errors of a web app.
  ///
  /// The partner web panel, the control centre and the Mini App send 1-10 reports. No sign-in is needed (an error on.
  /// the sign-in page is reported too, under a stricter limit); with a `Bearer` token the report is tied to that.
  /// user and their store. Each report: `app` (`partner_web`, `platform_admin` or `miniapp`), `type` (the error's.
  /// class) and/or `message`, and optionally `stack`, `release`, `platform`, `path` and a flat `context` map.
  ///
  /// The server scrubs every text before anything is stored (phone numbers, tokens, `Bearer` values, Telegram.
  /// initData, e-mail addresses, card numbers, query strings, long numbers), turns `path` into a route (`/orders/:id`),.
  /// groups reports by app, type and the first stack frames, and keeps at most 20 samples per group and hour.
  /// It never stores an IP address or a User-Agent. Do not put a person's name, phone or address in an error.
  ///
  /// Answers 202 with how many reports were accepted and dropped (never which): a report that is not an object, with.
  /// an unknown `app` (or a POS app) or without `type` and `message` is dropped. 422 only for a malformed envelope.
  /// (no `reports`, more than 10, an unknown top-level field), 413 for a body over 128 KB, 429 over a limit.
  @POST('/v1/client-errors')
  Future<PostV1ClientErrorsResponse> clientErrorStore({
    @Body() required V1ClientErrorsRequestBody body,
  });

  /// Report errors of a POS app.
  ///
  /// The same as `POST /client-errors`, for the POS apps, with the terminal's own token (`auth:device`): `app` is.
  /// `pos_cashier`, `pos_waiter`, `pos_kds` or `pos_display`. The report is tied to the terminal and its store. The.
  /// apps keep up to 50 reports in a file while offline and send them later; with an `Idempotency-Key` (optional) a.
  /// batch sent again after a lost answer is counted once.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/pos/client-errors')
  Future<PostV1PosClientErrorsResponse> clientErrorStorePos({
    @Body() required V1PosClientErrorsRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });
}
