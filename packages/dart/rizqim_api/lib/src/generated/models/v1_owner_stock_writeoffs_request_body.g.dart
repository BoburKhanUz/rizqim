// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_stock_writeoffs_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerStockWriteoffsRequestBody _$V1OwnerStockWriteoffsRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1OwnerStockWriteoffsRequestBody(
  reason: Reason4.fromJson(json['reason'] as String),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines36.fromJson(e as Map<String, dynamic>))
      .toList(),
  branchId: (json['branch_id'] as num?)?.toInt(),
  idempotencyKey: json['idempotency_key'] as String?,
  note: json['note'] as String?,
  confirm: json['confirm'] as bool?,
);

Map<String, dynamic> _$V1OwnerStockWriteoffsRequestBodyToJson(
  V1OwnerStockWriteoffsRequestBody instance,
) => <String, dynamic>{
  'branch_id': instance.branchId,
  'idempotency_key': instance.idempotencyKey,
  'reason': instance.reason,
  'note': instance.note,
  'confirm': instance.confirm,
  'lines': instance.lines,
};
