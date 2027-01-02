// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data23.dart';

part 'delete_v1_area_demand_response.g.dart';

@JsonSerializable()
class DeleteV1AreaDemandResponse {
  const DeleteV1AreaDemandResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory DeleteV1AreaDemandResponse.fromJson(Map<String, Object?> json) =>
      _$DeleteV1AreaDemandResponseFromJson(json);

  final bool success;
  final String message;
  final Data23 data;

  Map<String, Object?> toJson() => _$DeleteV1AreaDemandResponseToJson(this);
}
