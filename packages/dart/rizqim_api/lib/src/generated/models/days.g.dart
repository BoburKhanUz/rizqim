// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'days.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Days _$DaysFromJson(Map<String, dynamic> json) => Days(
  date: json['date'] as String,
  deliveries: (json['deliveries'] as num).toInt(),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$DaysToJson(Days instance) => <String, dynamic>{
  'date': instance.date,
  'deliveries': instance.deliveries,
  'amount': instance.amount,
};
