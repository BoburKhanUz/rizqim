// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data265.dart';

part 'get_v1_owner_stock_receipts_uuid_response.g.dart';

@JsonSerializable()
class GetV1OwnerStockReceiptsUuidResponse {
  const GetV1OwnerStockReceiptsUuidResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerStockReceiptsUuidResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerStockReceiptsUuidResponseFromJson(json);

  final bool success;
  final String message;
  final Data265 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerStockReceiptsUuidResponseToJson(this);
}
