// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data205.dart';

part 'get_v1_owner_reports_funnel_response.g.dart';

@JsonSerializable()
class GetV1OwnerReportsFunnelResponse {
  const GetV1OwnerReportsFunnelResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerReportsFunnelResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1OwnerReportsFunnelResponseFromJson(json);

  final bool success;
  final String message;
  final Data205 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerReportsFunnelResponseToJson(this);
}
