// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data357.dart';

part 'delete_v1_owner_stock_imports_id_response.g.dart';

@JsonSerializable()
class DeleteV1OwnerStockImportsIdResponse {
  const DeleteV1OwnerStockImportsIdResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory DeleteV1OwnerStockImportsIdResponse.fromJson(
    Map<String, Object?> json,
  ) => _$DeleteV1OwnerStockImportsIdResponseFromJson(json);

  final bool success;
  final String message;
  final Data357 data;

  Map<String, Object?> toJson() =>
      _$DeleteV1OwnerStockImportsIdResponseToJson(this);
}
