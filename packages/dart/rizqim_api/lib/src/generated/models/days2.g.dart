// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'days2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Days2 _$Days2FromJson(Map<String, dynamic> json) => Days2(
  date: json['date'] as String,
  deliveries: (json['deliveries'] as num).toInt(),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$Days2ToJson(Days2 instance) => <String, dynamic>{
  'date': instance.date,
  'deliveries': instance.deliveries,
  'amount': instance.amount,
};
