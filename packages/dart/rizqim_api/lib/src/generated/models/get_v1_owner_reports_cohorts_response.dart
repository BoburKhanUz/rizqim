// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data216.dart';

part 'get_v1_owner_reports_cohorts_response.g.dart';

@JsonSerializable()
class GetV1OwnerReportsCohortsResponse {
  const GetV1OwnerReportsCohortsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerReportsCohortsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerReportsCohortsResponseFromJson(json);

  final bool success;
  final String message;
  final Data216 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerReportsCohortsResponseToJson(this);
}
