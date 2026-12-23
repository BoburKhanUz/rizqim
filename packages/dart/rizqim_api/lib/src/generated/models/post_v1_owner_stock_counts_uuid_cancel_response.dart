// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data264.dart';

part 'post_v1_owner_stock_counts_uuid_cancel_response.g.dart';

@JsonSerializable()
class PostV1OwnerStockCountsUuidCancelResponse {
  const PostV1OwnerStockCountsUuidCancelResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerStockCountsUuidCancelResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerStockCountsUuidCancelResponseFromJson(json);

  final bool success;
  final String message;
  final Data264 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerStockCountsUuidCancelResponseToJson(this);
}
