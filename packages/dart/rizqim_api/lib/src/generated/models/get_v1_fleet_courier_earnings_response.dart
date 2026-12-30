// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data63.dart';

part 'get_v1_fleet_courier_earnings_response.g.dart';

@JsonSerializable()
class GetV1FleetCourierEarningsResponse {
  const GetV1FleetCourierEarningsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1FleetCourierEarningsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1FleetCourierEarningsResponseFromJson(json);

  final bool success;
  final String message;
  final Data63 data;

  Map<String, Object?> toJson() =>
      _$GetV1FleetCourierEarningsResponseToJson(this);
}
