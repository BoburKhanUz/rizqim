// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data266.dart';

part 'post_v1_owner_stock_counts_uuid_post_response.g.dart';

@JsonSerializable()
class PostV1OwnerStockCountsUuidPostResponse {
  const PostV1OwnerStockCountsUuidPostResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerStockCountsUuidPostResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerStockCountsUuidPostResponseFromJson(json);

  final bool success;
  final String message;
  final Data266 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerStockCountsUuidPostResponseToJson(this);
}
