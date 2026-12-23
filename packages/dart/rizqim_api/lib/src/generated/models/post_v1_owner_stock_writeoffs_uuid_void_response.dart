// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data282.dart';

part 'post_v1_owner_stock_writeoffs_uuid_void_response.g.dart';

@JsonSerializable()
class PostV1OwnerStockWriteoffsUuidVoidResponse {
  const PostV1OwnerStockWriteoffsUuidVoidResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerStockWriteoffsUuidVoidResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerStockWriteoffsUuidVoidResponseFromJson(json);

  final bool success;
  final String message;
  final Data282 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerStockWriteoffsUuidVoidResponseToJson(this);
}
