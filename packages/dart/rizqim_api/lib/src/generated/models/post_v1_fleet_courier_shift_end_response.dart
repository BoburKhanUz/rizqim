// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data84.dart';

part 'post_v1_fleet_courier_shift_end_response.g.dart';

@JsonSerializable()
class PostV1FleetCourierShiftEndResponse {
  const PostV1FleetCourierShiftEndResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1FleetCourierShiftEndResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1FleetCourierShiftEndResponseFromJson(json);

  final bool success;
  final String message;
  final Data84 data;

  Map<String, Object?> toJson() =>
      _$PostV1FleetCourierShiftEndResponseToJson(this);
}
