// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data279.dart';

part 'get_v1_owner_stock_waste_response.g.dart';

@JsonSerializable()
class GetV1OwnerStockWasteResponse {
  const GetV1OwnerStockWasteResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerStockWasteResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1OwnerStockWasteResponseFromJson(json);

  final bool success;
  final String message;
  final Data279 data;

  Map<String, Object?> toJson() => _$GetV1OwnerStockWasteResponseToJson(this);
}
