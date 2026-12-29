// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'fiscal41.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Fiscal41 _$Fiscal41FromJson(Map<String, dynamic> json) => Fiscal41(
  status: json['status'] as String?,
  receiptUuid: json['receipt_uuid'] as String?,
  error: json['error'] as String?,
  receipt: json['receipt'] == null
      ? null
      : Receipt20.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Fiscal41ToJson(Fiscal41 instance) => <String, dynamic>{
  'status': instance.status,
  'receipt_uuid': instance.receiptUuid,
  'error': instance.error,
  'receipt': instance.receipt,
};
