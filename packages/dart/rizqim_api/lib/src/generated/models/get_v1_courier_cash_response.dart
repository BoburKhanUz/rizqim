// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data35.dart';

part 'get_v1_courier_cash_response.g.dart';

@JsonSerializable()
class GetV1CourierCashResponse {
  const GetV1CourierCashResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1CourierCashResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1CourierCashResponseFromJson(json);

  final bool success;
  final String message;
  final Data35 data;

  Map<String, Object?> toJson() => _$GetV1CourierCashResponseToJson(this);
}
