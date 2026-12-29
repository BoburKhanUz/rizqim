// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'taken11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Taken11 _$Taken11FromJson(Map<String, dynamic> json) => Taken11(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  cash: json['cash'] as String,
  card: json['card'] as String,
  qr: json['qr'] as String,
);

Map<String, dynamic> _$Taken11ToJson(Taken11 instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
  'cash': instance.cash,
  'card': instance.card,
  'qr': instance.qr,
};
