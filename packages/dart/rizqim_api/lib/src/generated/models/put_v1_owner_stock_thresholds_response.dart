// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data278.dart';

part 'put_v1_owner_stock_thresholds_response.g.dart';

@JsonSerializable()
class PutV1OwnerStockThresholdsResponse {
  const PutV1OwnerStockThresholdsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PutV1OwnerStockThresholdsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PutV1OwnerStockThresholdsResponseFromJson(json);

  final bool success;
  final String message;
  final Data278 data;

  Map<String, Object?> toJson() =>
      _$PutV1OwnerStockThresholdsResponseToJson(this);
}
