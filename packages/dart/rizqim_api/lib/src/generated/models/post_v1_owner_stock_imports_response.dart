// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data372.dart';

part 'post_v1_owner_stock_imports_response.g.dart';

@JsonSerializable()
class PostV1OwnerStockImportsResponse {
  const PostV1OwnerStockImportsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerStockImportsResponse.fromJson(Map<String, Object?> json) =>
      _$PostV1OwnerStockImportsResponseFromJson(json);

  final bool success;
  final String message;
  final Data372 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerStockImportsResponseToJson(this);
}
