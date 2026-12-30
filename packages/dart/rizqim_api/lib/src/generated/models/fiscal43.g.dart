// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'fiscal43.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Fiscal43 _$Fiscal43FromJson(Map<String, dynamic> json) => Fiscal43(
  status: json['status'] as String?,
  receiptUuid: json['receipt_uuid'] as String?,
  error: json['error'] as String?,
  receipt: json['receipt'] == null
      ? null
      : Receipt23.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Fiscal43ToJson(Fiscal43 instance) => <String, dynamic>{
  'status': instance.status,
  'receipt_uuid': instance.receiptUuid,
  'error': instance.error,
  'receipt': instance.receipt,
};
