// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data267.dart';

part 'post_v1_owner_stock_counts_uuid_reopen_response.g.dart';

@JsonSerializable()
class PostV1OwnerStockCountsUuidReopenResponse {
  const PostV1OwnerStockCountsUuidReopenResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerStockCountsUuidReopenResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerStockCountsUuidReopenResponseFromJson(json);

  final bool success;
  final String message;
  final Data267 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerStockCountsUuidReopenResponseToJson(this);
}
