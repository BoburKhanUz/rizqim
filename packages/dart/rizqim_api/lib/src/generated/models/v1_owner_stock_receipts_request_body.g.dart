// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_owner_stock_receipts_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1OwnerStockReceiptsRequestBody _$V1OwnerStockReceiptsRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1OwnerStockReceiptsRequestBody(
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines25.fromJson(e as Map<String, dynamic>))
      .toList(),
  branchId: (json['branch_id'] as num?)?.toInt(),
  idempotencyKey: json['idempotency_key'] as String?,
  note: json['note'] as String?,
  cashMovementUuid: json['cash_movement_uuid'] as String?,
  confirm: json['confirm'] as bool?,
);

Map<String, dynamic> _$V1OwnerStockReceiptsRequestBodyToJson(
  V1OwnerStockReceiptsRequestBody instance,
) => <String, dynamic>{
  'branch_id': instance.branchId,
  'idempotency_key': instance.idempotencyKey,
  'note': instance.note,
  'cash_movement_uuid': instance.cashMovementUuid,
  'confirm': instance.confirm,
  'lines': instance.lines,
};
