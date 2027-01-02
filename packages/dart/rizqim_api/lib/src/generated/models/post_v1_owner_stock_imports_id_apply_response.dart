// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data358.dart';

part 'post_v1_owner_stock_imports_id_apply_response.g.dart';

@JsonSerializable()
class PostV1OwnerStockImportsIdApplyResponse {
  const PostV1OwnerStockImportsIdApplyResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerStockImportsIdApplyResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerStockImportsIdApplyResponseFromJson(json);

  final bool success;
  final String message;
  final Data358 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerStockImportsIdApplyResponseToJson(this);
}
