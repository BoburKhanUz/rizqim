// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunds8 _$Refunds8FromJson(Map<String, dynamic> json) => Refunds8(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  byMethod: (json['by_method'] as List<dynamic>)
      .map((e) => ByMethod6.fromJson(e as Map<String, dynamic>))
      .toList(),
  lateValue: json['late'] == null
      ? null
      : LateValue2.fromJson(json['late'] as Map<String, dynamic>),
  pendingQr: json['pending_qr'] == null
      ? null
      : PendingQr2.fromJson(json['pending_qr'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Refunds8ToJson(Refunds8 instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
  'by_method': instance.byMethod,
  'late': instance.lateValue,
  'pending_qr': instance.pendingQr,
};
