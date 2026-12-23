// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data261.dart';
import 'meta3.dart';

part 'get_v1_owner_stock_counts_response.g.dart';

@JsonSerializable()
class GetV1OwnerStockCountsResponse {
  const GetV1OwnerStockCountsResponse({
    required this.success,
    required this.message,
    required this.data,
    required this.meta,
  });

  factory GetV1OwnerStockCountsResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1OwnerStockCountsResponseFromJson(json);

  final bool success;
  final String message;
  final Data261 data;
  final Meta3 meta;

  Map<String, Object?> toJson() => _$GetV1OwnerStockCountsResponseToJson(this);
}
