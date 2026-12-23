// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_owner_stock_receipts_uuid_void_request_body.g.dart';

@JsonSerializable()
class V1OwnerStockReceiptsUuidVoidRequestBody {
  const V1OwnerStockReceiptsUuidVoidRequestBody({required this.reason});

  factory V1OwnerStockReceiptsUuidVoidRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerStockReceiptsUuidVoidRequestBodyFromJson(json);

  final String reason;

  Map<String, Object?> toJson() =>
      _$V1OwnerStockReceiptsUuidVoidRequestBodyToJson(this);
}
