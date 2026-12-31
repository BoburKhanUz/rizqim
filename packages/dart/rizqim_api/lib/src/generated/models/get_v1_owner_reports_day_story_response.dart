// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data297.dart';

part 'get_v1_owner_reports_day_story_response.g.dart';

@JsonSerializable()
class GetV1OwnerReportsDayStoryResponse {
  const GetV1OwnerReportsDayStoryResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerReportsDayStoryResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerReportsDayStoryResponseFromJson(json);

  final bool success;
  final String message;
  final Data297 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerReportsDayStoryResponseToJson(this);
}
