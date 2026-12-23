// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data274.dart';
import 'meta5.dart';

part 'get_v1_owner_stock_receipts_response.g.dart';

@JsonSerializable()
class GetV1OwnerStockReceiptsResponse {
  const GetV1OwnerStockReceiptsResponse({
    required this.success,
    required this.message,
    required this.data,
    required this.meta,
  });

  factory GetV1OwnerStockReceiptsResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1OwnerStockReceiptsResponseFromJson(json);

  final bool success;
  final String message;
  final Data274 data;
  final Meta5 meta;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerStockReceiptsResponseToJson(this);
}
