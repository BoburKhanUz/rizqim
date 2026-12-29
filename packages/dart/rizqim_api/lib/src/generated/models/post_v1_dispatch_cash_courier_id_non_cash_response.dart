// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data38.dart';

part 'post_v1_dispatch_cash_courier_id_non_cash_response.g.dart';

@JsonSerializable()
class PostV1DispatchCashCourierIdNonCashResponse {
  const PostV1DispatchCashCourierIdNonCashResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchCashCourierIdNonCashResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchCashCourierIdNonCashResponseFromJson(json);

  final bool success;
  final String message;
  final Data38 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchCashCourierIdNonCashResponseToJson(this);
}
