// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data63.dart';

part 'post_v1_dispatch_couriers_id_shift_end_response.g.dart';

@JsonSerializable()
class PostV1DispatchCouriersIdShiftEndResponse {
  const PostV1DispatchCouriersIdShiftEndResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchCouriersIdShiftEndResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchCouriersIdShiftEndResponseFromJson(json);

  final bool success;
  final String message;
  final Data63 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchCouriersIdShiftEndResponseToJson(this);
}
