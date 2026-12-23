// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_owner_stock_counts_uuid_cancel_request_body.g.dart';

@JsonSerializable()
class V1OwnerStockCountsUuidCancelRequestBody {
  const V1OwnerStockCountsUuidCancelRequestBody({required this.reason});

  factory V1OwnerStockCountsUuidCancelRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerStockCountsUuidCancelRequestBodyFromJson(json);

  final String reason;

  Map<String, Object?> toJson() =>
      _$V1OwnerStockCountsUuidCancelRequestBodyToJson(this);
}
