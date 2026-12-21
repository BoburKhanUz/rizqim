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
  /// the sign-in page is reported too, under stricter limits); with a `Bearer` token the report is tied to that.
  /// user and their store. Each report: `app` (`partner_web`, `platform_admin` or `miniapp`), `type` (the error's.
  /// class) and/or `message`, and optionally `stack`, `release`, `platform`, `path` and a flat `context` map.
  /// `platform_admin` is taken only with a live control centre session token.
  ///
  /// A report without a token only adds to its error's count: it raises no alert, cannot reopen a resolved error or.
  /// set its release, at most 3 of its samples are stored per error and hour, and one address opens at most 10 new.
  /// errors an hour.
  ///
  /// The server scrubs every text before anything is stored (phone numbers in any spelling, tokens, `Bearer`.
  /// values, Telegram initData, handles and names in `"name":"..."` pairs, e-mail addresses, card numbers, query.
  /// strings, any seven digits), turns `path` into a route (`/orders/:id`), groups reports by app, type and the.
  /// first stack frames, and keeps at most 20 samples per group and hour. `release` is kept only as a version.
  /// (`1.4.2`, `1.4.2+57`, `web-1.4.2`) or a git commit (7-12 or 40 hex characters); `platform` only from a list.
  /// (`web`, `android`, `ios`, `windows`, `linux`, `macos`, `sunmi`, `unknown`, optionally with a version:.
  /// `android 14`). `context` keeps only these keys, with a boolean, a number below seven digits or a text of at most.
  /// 120 bytes each: `screen`, `route`, `component`, `action`, `online`, `locale`, `app_version`, `build`, `status`,.
  /// `status_code`, `method`, `endpoint`, `connection`, `retry`, `count`, `device_model`, `os`, `os_version`,.
  /// `orientation`, `memory_mb`, `offline_queue`, `paired`, and the numeric ids `branch_id`, `order_id`; any other.
  /// key and any nested value is dropped. It never stores an IP address or a User-Agent. Do not put a person's name,.
  /// phone or address in an error.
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
  /// batch sent again after a lost answer is counted once. A terminal is counted for at most 2000 reports a day and.
  /// opens at most 30 new errors an hour; what is over is dropped (still 202).
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/pos/client-errors')
  Future<PostV1PosClientErrorsResponse> clientErrorStorePos({
    @Body() required V1PosClientErrorsRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });
}
