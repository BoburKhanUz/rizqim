// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data405.dart';

part 'get_v1_pos_courier_cash_response.g.dart';

@JsonSerializable()
class GetV1PosCourierCashResponse {
  const GetV1PosCourierCashResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1PosCourierCashResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1PosCourierCashResponseFromJson(json);

  final bool success;
  final String message;
  final List<Data405> data;

  Map<String, Object?> toJson() => _$GetV1PosCourierCashResponseToJson(this);
}
