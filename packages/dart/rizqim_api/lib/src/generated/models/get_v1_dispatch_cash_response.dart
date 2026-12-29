// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data34.dart';

part 'get_v1_dispatch_cash_response.g.dart';

@JsonSerializable()
class GetV1DispatchCashResponse {
  const GetV1DispatchCashResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1DispatchCashResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1DispatchCashResponseFromJson(json);

  final bool success;
  final String message;
  final List<Data34> data;

  Map<String, Object?> toJson() => _$GetV1DispatchCashResponseToJson(this);
}
