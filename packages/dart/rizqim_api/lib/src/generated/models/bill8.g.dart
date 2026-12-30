// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'bill8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Bill8 _$Bill8FromJson(Map<String, dynamic> json) => Bill8(
  uuid: json['uuid'] as String,
  number: (json['number'] as num).toInt(),
  status: json['status'] as String,
  total: json['total'] as String,
  paid: json['paid'] as String,
  due: json['due'] as String,
  fiscalStatus: json['fiscal_status'] as String?,
  fiscalReceiptUuid: json['fiscal_receipt_uuid'] as String?,
);

Map<String, dynamic> _$Bill8ToJson(Bill8 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'number': instance.number,
  'status': instance.status,
  'total': instance.total,
  'paid': instance.paid,
  'due': instance.due,
  'fiscal_status': instance.fiscalStatus,
  'fiscal_receipt_uuid': instance.fiscalReceiptUuid,
};
