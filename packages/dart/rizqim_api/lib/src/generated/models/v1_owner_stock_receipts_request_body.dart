// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'lines25.dart';

part 'v1_owner_stock_receipts_request_body.g.dart';

@JsonSerializable()
class V1OwnerStockReceiptsRequestBody {
  const V1OwnerStockReceiptsRequestBody({
    required this.lines,
    this.branchId,
    this.idempotencyKey,
    this.note,
    this.cashMovementUuid,
    this.confirm,
  });

  factory V1OwnerStockReceiptsRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1OwnerStockReceiptsRequestBodyFromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  @JsonKey(name: 'idempotency_key')
  final String? idempotencyKey;
  final String? note;
  @JsonKey(name: 'cash_movement_uuid')
  final String? cashMovementUuid;
  final bool? confirm;
  final List<Lines25> lines;

  Map<String, Object?> toJson() =>
      _$V1OwnerStockReceiptsRequestBodyToJson(this);
}
