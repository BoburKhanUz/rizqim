// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data266.dart';

part 'post_v1_owner_stock_receipts_uuid_void_response.g.dart';

@JsonSerializable()
class PostV1OwnerStockReceiptsUuidVoidResponse {
  const PostV1OwnerStockReceiptsUuidVoidResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerStockReceiptsUuidVoidResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerStockReceiptsUuidVoidResponseFromJson(json);

  final bool success;
  final String message;
  final Data266 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerStockReceiptsUuidVoidResponseToJson(this);
}
