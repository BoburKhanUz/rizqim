// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data275.dart';

part 'post_v1_owner_stock_receipts_response.g.dart';

@JsonSerializable()
class PostV1OwnerStockReceiptsResponse {
  const PostV1OwnerStockReceiptsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerStockReceiptsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerStockReceiptsResponseFromJson(json);

  final bool success;
  final String message;
  final Data275 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerStockReceiptsResponseToJson(this);
}
