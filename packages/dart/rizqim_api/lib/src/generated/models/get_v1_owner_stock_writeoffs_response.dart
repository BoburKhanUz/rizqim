// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data280.dart';
import 'meta6.dart';

part 'get_v1_owner_stock_writeoffs_response.g.dart';

@JsonSerializable()
class GetV1OwnerStockWriteoffsResponse {
  const GetV1OwnerStockWriteoffsResponse({
    required this.success,
    required this.message,
    required this.data,
    required this.meta,
  });

  factory GetV1OwnerStockWriteoffsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerStockWriteoffsResponseFromJson(json);

  final bool success;
  final String message;
  final Data280 data;
  final Meta6 meta;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerStockWriteoffsResponseToJson(this);
}
