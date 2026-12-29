// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'taken7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Taken7 _$Taken7FromJson(Map<String, dynamic> json) => Taken7(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  cash: json['cash'] as String,
  card: json['card'] as String,
  qr: json['qr'] as String,
);

Map<String, dynamic> _$Taken7ToJson(Taken7 instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
  'cash': instance.cash,
  'card': instance.card,
  'qr': instance.qr,
};
