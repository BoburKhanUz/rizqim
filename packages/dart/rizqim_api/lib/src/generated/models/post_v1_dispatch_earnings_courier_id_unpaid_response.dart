// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data55.dart';

part 'post_v1_dispatch_earnings_courier_id_unpaid_response.g.dart';

@JsonSerializable()
class PostV1DispatchEarningsCourierIdUnpaidResponse {
  const PostV1DispatchEarningsCourierIdUnpaidResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchEarningsCourierIdUnpaidResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchEarningsCourierIdUnpaidResponseFromJson(json);

  final bool success;
  final String message;
  final Data55 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchEarningsCourierIdUnpaidResponseToJson(this);
}
