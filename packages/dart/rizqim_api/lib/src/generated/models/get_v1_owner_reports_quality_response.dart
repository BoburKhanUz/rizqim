// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data197.dart';

part 'get_v1_owner_reports_quality_response.g.dart';

@JsonSerializable()
class GetV1OwnerReportsQualityResponse {
  const GetV1OwnerReportsQualityResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerReportsQualityResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerReportsQualityResponseFromJson(json);

  final bool success;
  final String message;
  final Data197 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerReportsQualityResponseToJson(this);
}
