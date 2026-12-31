// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'receipts2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Receipts2 _$Receipts2FromJson(Map<String, dynamic> json) => Receipts2(
  uuid: json['uuid'] as String,
  branchId: (json['branch_id'] as num).toInt(),
  receivedAt: json['received_at'] as String,
  note: json['note'] as String?,
  createdByName: json['created_by_name'] as String?,
  cashMovementUuid: json['cash_movement_uuid'] as String?,
  cashMovementCategory: json['cash_movement_category'] as String?,
  voidedAt: json['voided_at'] as String?,
  voidedByName: json['voided_by_name'] as String?,
  voidReason: json['void_reason'] as String?,
  documentNumber: json['document_number'] as String?,
  documentDate: json['document_date'] as String?,
  supplier: json['supplier'] as String?,
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines38.fromJson(e as Map<String, dynamic>))
      .toList(),
  totalAmount: json['total_amount'] as String?,
);

Map<String, dynamic> _$Receipts2ToJson(Receipts2 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'branch_id': instance.branchId,
  'received_at': instance.receivedAt,
  'note': instance.note,
  'created_by_name': instance.createdByName,
  'cash_movement_uuid': instance.cashMovementUuid,
  'cash_movement_category': instance.cashMovementCategory,
  'voided_at': instance.voidedAt,
  'voided_by_name': instance.voidedByName,
  'void_reason': instance.voidReason,
  'document_number': instance.documentNumber,
  'document_date': instance.documentDate,
  'supplier': instance.supplier,
  'lines': instance.lines,
  'total_amount': instance.totalAmount,
};
