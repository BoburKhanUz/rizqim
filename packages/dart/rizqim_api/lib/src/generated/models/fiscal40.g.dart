// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'fiscal40.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Fiscal40 _$Fiscal40FromJson(Map<String, dynamic> json) => Fiscal40(
  status: json['status'] as String?,
  receiptUuid: json['receipt_uuid'] as String?,
  error: json['error'] as String?,
  receipt: json['receipt'] == null
      ? null
      : Receipt19.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Fiscal40ToJson(Fiscal40 instance) => <String, dynamic>{
  'status': instance.status,
  'receipt_uuid': instance.receiptUuid,
  'error': instance.error,
  'receipt': instance.receipt,
};
