// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data54.dart';

part 'post_v1_dispatch_earnings_courier_id_paid_response.g.dart';

@JsonSerializable()
class PostV1DispatchEarningsCourierIdPaidResponse {
  const PostV1DispatchEarningsCourierIdPaidResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchEarningsCourierIdPaidResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchEarningsCourierIdPaidResponseFromJson(json);

  final bool success;
  final String message;
  final Data54 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchEarningsCourierIdPaidResponseToJson(this);
}
