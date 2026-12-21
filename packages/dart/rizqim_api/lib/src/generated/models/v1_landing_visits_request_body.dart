// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_landing_visits_request_body.g.dart';

@JsonSerializable()
class V1LandingVisitsRequestBody {
  const V1LandingVisitsRequestBody({
    this.path,
    this.utmSource,
    this.utmMedium,
    this.utmCampaign,
    this.ref,
    this.lang,
  });

  factory V1LandingVisitsRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1LandingVisitsRequestBodyFromJson(json);

  /// The page: `/`, `/hamkor`, `/maxfiylik` or `/shartlar`.
  final String? path;

  /// utm_source of the visit (at most 32 characters of a-z, 0-9, _, ., -).
  @JsonKey(name: 'utm_source')
  final String? utmSource;

  /// utm_medium of the visit (at most 32 characters of a-z, 0-9, _, ., -).
  @JsonKey(name: 'utm_medium')
  final String? utmMedium;

  /// utm_campaign of the visit: the campaign code (at most 32 characters of a-z, 0-9, _, ., -).
  @JsonKey(name: 'utm_campaign')
  final String? utmCampaign;

  /// The referring page (a URL or a host; only the host is kept).
  final String? ref;

  /// The page language: `uz` or `ru`.
  final String? lang;

  Map<String, Object?> toJson() => _$V1LandingVisitsRequestBodyToJson(this);
}
