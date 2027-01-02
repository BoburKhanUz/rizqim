// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data21.dart';

part 'get_v1_area_demand_response.g.dart';

@JsonSerializable()
class GetV1AreaDemandResponse {
  const GetV1AreaDemandResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1AreaDemandResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1AreaDemandResponseFromJson(json);

  final bool success;
  final String message;
  final Data21 data;

  Map<String, Object?> toJson() => _$GetV1AreaDemandResponseToJson(this);
}
