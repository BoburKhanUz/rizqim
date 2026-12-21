// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/v1_landing_visits_request_body.dart';

part 'landing_api.g.dart';

@RestApi()
abstract class LandingApi {
  factory LandingApi(Dio dio, {String? baseUrl}) = _LandingApi;

  /// Count a page visit of rizqim.uz.
  ///
  /// The site sends one beacon per page load: `path` (`/`, `/hamkor`, `/maxfiylik` or `/shartlar`), `utm_source`,.
  /// `utm_medium`, `utm_campaign`, `ref` (the referring page; only its host is kept) and `lang` (`uz` or `ru`). The.
  /// server only raises a daily counter per distinct combination; no cookie, identifier, IP address or User-Agent is.
  /// stored. Values are lower-cased, cut to 32 characters and reduced to `a-z`, `0-9`, `_`, `.`, `-`. A bot-like.
  /// User-Agent, a path outside the list and a malformed body are not counted.
  ///
  /// Always answers 204 with no body (also when the counter is switched off, the visit is not counted, or the body.
  /// is garbage): the page never learns whether it was counted. 429 over 30 requests a minute from one address.
  @POST('/v1/landing/visits')
  Future<String> landingVisitStore({@Body() V1LandingVisitsRequestBody? body});
}
