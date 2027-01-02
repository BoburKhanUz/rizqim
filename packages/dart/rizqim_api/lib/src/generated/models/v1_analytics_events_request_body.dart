// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'events10.dart';

part 'v1_analytics_events_request_body.g.dart';

@JsonSerializable()
class V1AnalyticsEventsRequestBody {
  const V1AnalyticsEventsRequestBody({
    required this.sessionId,
    required this.platform,
    required this.events,
    this.appVersion,
    this.startParam,
  });

  factory V1AnalyticsEventsRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1AnalyticsEventsRequestBodyFromJson(json);

  /// The Mini App session (UUID, not the nil UUID).
  @JsonKey(name: 'session_id')
  final String sessionId;

  /// Telegram.WebApp.platform (ios, android, tdesktop, macos, web, weba...; anything else, of any type, is stored as unknown).
  final String platform;

  /// The Mini App build: a release number (1.4.2, 1.4.2+57) or a 7-12 digit lowercase git hash (VITE_SENTRY_RELEASE); anything else is not kept (never refused).
  @JsonKey(name: 'app_version')
  final String? appVersion;

  /// Accepted and ignored (T3): the launch is read from Telegram's signed initData at sign-in. An app_open's `props.start_kind` of campaign or store is kept only when that sign-in was such a launch; otherwise it is stored as unknown.
  @JsonKey(name: 'start_param')
  final String? startParam;

  /// 1-50 events: {uid, name, at, store_id?, product_id?, category_id?, props?}.
  final List<Events10> events;

  Map<String, Object?> toJson() => _$V1AnalyticsEventsRequestBodyToJson(this);
}
