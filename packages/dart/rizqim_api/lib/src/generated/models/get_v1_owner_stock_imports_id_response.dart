// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data356.dart';

part 'get_v1_owner_stock_imports_id_response.g.dart';

@JsonSerializable()
class GetV1OwnerStockImportsIdResponse {
  const GetV1OwnerStockImportsIdResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerStockImportsIdResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerStockImportsIdResponseFromJson(json);

  final bool success;
  final String message;
  final Data356 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerStockImportsIdResponseToJson(this);
}
