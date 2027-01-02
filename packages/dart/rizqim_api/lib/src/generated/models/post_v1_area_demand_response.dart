// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data22.dart';

part 'post_v1_area_demand_response.g.dart';

@JsonSerializable()
class PostV1AreaDemandResponse {
  const PostV1AreaDemandResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1AreaDemandResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1AreaDemandResponseFromJson(json);

  final bool success;
  final String message;
  final Data22 data;

  Map<String, Object?> toJson() => _$PostV1AreaDemandResponseToJson(this);
}
