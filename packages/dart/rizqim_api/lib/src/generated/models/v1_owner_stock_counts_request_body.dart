// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_owner_stock_counts_request_body.g.dart';

@JsonSerializable()
class V1OwnerStockCountsRequestBody {
  const V1OwnerStockCountsRequestBody({
    this.branchId,
    this.idempotencyKey,
    this.note,
  });

  factory V1OwnerStockCountsRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1OwnerStockCountsRequestBodyFromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  @JsonKey(name: 'idempotency_key')
  final String? idempotencyKey;
  final String? note;

  Map<String, Object?> toJson() => _$V1OwnerStockCountsRequestBodyToJson(this);
}
