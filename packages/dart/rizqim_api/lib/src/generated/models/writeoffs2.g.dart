// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'writeoffs2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Writeoffs2 _$Writeoffs2FromJson(Map<String, dynamic> json) => Writeoffs2(
  uuid: json['uuid'] as String,
  branchId: (json['branch_id'] as num).toInt(),
  reason: json['reason'] as String,
  reasonLabel: json['reason_label'] as String,
  note: json['note'] as String?,
  writtenAt: json['written_at'] as String,
  createdByName: json['created_by_name'] as String?,
  voidedAt: json['voided_at'] as String?,
  voidedByName: json['voided_by_name'] as String?,
  voidReason: json['void_reason'] as String?,
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines34.fromJson(e as Map<String, dynamic>))
      .toList(),
  totalAmount: json['total_amount'] as String?,
  totalAmountPartial: json['total_amount_partial'] as bool?,
);

Map<String, dynamic> _$Writeoffs2ToJson(Writeoffs2 instance) =>
    <String, dynamic>{
      'uuid': instance.uuid,
      'branch_id': instance.branchId,
      'reason': instance.reason,
      'reason_label': instance.reasonLabel,
      'note': instance.note,
      'written_at': instance.writtenAt,
      'created_by_name': instance.createdByName,
      'voided_at': instance.voidedAt,
      'voided_by_name': instance.voidedByName,
      'void_reason': instance.voidReason,
      'lines': instance.lines,
      'total_amount': instance.totalAmount,
      'total_amount_partial': instance.totalAmountPartial,
    };
