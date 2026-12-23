// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'reason4.dart';
import 'lines36.dart';

part 'v1_owner_stock_writeoffs_request_body.g.dart';

@JsonSerializable()
class V1OwnerStockWriteoffsRequestBody {
  const V1OwnerStockWriteoffsRequestBody({
    required this.reason,
    required this.lines,
    this.branchId,
    this.idempotencyKey,
    this.note,
    this.confirm,
  });

  factory V1OwnerStockWriteoffsRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerStockWriteoffsRequestBodyFromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  @JsonKey(name: 'idempotency_key')
  final String? idempotencyKey;
  final Reason4 reason;
  final String? note;
  final bool? confirm;
  final List<Lines36> lines;

  Map<String, Object?> toJson() =>
      _$V1OwnerStockWriteoffsRequestBodyToJson(this);
}
