// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunds3 _$Refunds3FromJson(Map<String, dynamic> json) => Refunds3(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  takenAgain: json['taken_again'] as String,
  earlier: Earlier.fromJson(json['earlier'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Refunds3ToJson(Refunds3 instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
  'taken_again': instance.takenAgain,
  'earlier': instance.earlier,
};
