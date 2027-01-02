// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data85.dart';

part 'post_v1_fleet_courier_shift_start_response.g.dart';

@JsonSerializable()
class PostV1FleetCourierShiftStartResponse {
  const PostV1FleetCourierShiftStartResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1FleetCourierShiftStartResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1FleetCourierShiftStartResponseFromJson(json);

  final bool success;
  final String message;
  final Data85 data;

  Map<String, Object?> toJson() =>
      _$PostV1FleetCourierShiftStartResponseToJson(this);
}
