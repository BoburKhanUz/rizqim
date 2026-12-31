// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data359.dart';

part 'post_v1_owner_stock_imports_id_photos_n_response.g.dart';

@JsonSerializable()
class PostV1OwnerStockImportsIdPhotosNResponse {
  const PostV1OwnerStockImportsIdPhotosNResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1OwnerStockImportsIdPhotosNResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1OwnerStockImportsIdPhotosNResponseFromJson(json);

  final bool success;
  final String message;
  final Data359 data;

  Map<String, Object?> toJson() =>
      _$PostV1OwnerStockImportsIdPhotosNResponseToJson(this);
}
