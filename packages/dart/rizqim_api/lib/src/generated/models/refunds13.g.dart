// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunds13 _$Refunds13FromJson(Map<String, dynamic> json) => Refunds13(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  byMethod: (json['by_method'] as List<dynamic>)
      .map((e) => ByMethod8.fromJson(e as Map<String, dynamic>))
      .toList(),
  lateValue: json['late'] == null
      ? null
      : LateValue4.fromJson(json['late'] as Map<String, dynamic>),
  pendingQr: json['pending_qr'] == null
      ? null
      : PendingQr3.fromJson(json['pending_qr'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Refunds13ToJson(Refunds13 instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
  'by_method': instance.byMethod,
  'late': instance.lateValue,
  'pending_qr': instance.pendingQr,
};
