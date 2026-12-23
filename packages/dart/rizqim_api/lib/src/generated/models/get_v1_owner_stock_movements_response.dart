// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data271.dart';
import 'meta4.dart';

part 'get_v1_owner_stock_movements_response.g.dart';

@JsonSerializable()
class GetV1OwnerStockMovementsResponse {
  const GetV1OwnerStockMovementsResponse({
    required this.success,
    required this.message,
    required this.data,
    required this.meta,
  });

  factory GetV1OwnerStockMovementsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerStockMovementsResponseFromJson(json);

  final bool success;
  final String message;
  final Data271 data;
  final Meta4 meta;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerStockMovementsResponseToJson(this);
}
