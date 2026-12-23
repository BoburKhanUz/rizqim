// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_owner_stock_writeoffs_uuid_void_request_body.g.dart';

@JsonSerializable()
class V1OwnerStockWriteoffsUuidVoidRequestBody {
  const V1OwnerStockWriteoffsUuidVoidRequestBody({required this.reason});

  factory V1OwnerStockWriteoffsUuidVoidRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerStockWriteoffsUuidVoidRequestBodyFromJson(json);

  final String reason;

  Map<String, Object?> toJson() =>
      _$V1OwnerStockWriteoffsUuidVoidRequestBodyToJson(this);
}
