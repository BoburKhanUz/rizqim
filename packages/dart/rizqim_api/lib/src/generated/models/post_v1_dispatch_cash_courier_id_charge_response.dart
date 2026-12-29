// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data36.dart';

part 'post_v1_dispatch_cash_courier_id_charge_response.g.dart';

@JsonSerializable()
class PostV1DispatchCashCourierIdChargeResponse {
  const PostV1DispatchCashCourierIdChargeResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchCashCourierIdChargeResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchCashCourierIdChargeResponseFromJson(json);

  final bool success;
  final String message;
  final Data36 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchCashCourierIdChargeResponseToJson(this);
}
