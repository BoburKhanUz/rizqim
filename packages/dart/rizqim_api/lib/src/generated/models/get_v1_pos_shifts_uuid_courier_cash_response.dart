// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data503.dart';

part 'get_v1_pos_shifts_uuid_courier_cash_response.g.dart';

@JsonSerializable()
class GetV1PosShiftsUuidCourierCashResponse {
  const GetV1PosShiftsUuidCourierCashResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1PosShiftsUuidCourierCashResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1PosShiftsUuidCourierCashResponseFromJson(json);

  final bool success;
  final String message;
  final Data503 data;

  Map<String, Object?> toJson() =>
      _$GetV1PosShiftsUuidCourierCashResponseToJson(this);
}
