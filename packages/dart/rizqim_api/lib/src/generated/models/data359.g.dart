// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data359.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data359 _$Data359FromJson(Map<String, dynamic> json) => Data359(
  settlement: Settlement4.fromJson(json['settlement'] as Map<String, dynamic>),
  bill: Bill.fromJson(json['bill'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data359ToJson(Data359 instance) => <String, dynamic>{
  'settlement': instance.settlement,
  'bill': instance.bill,
};
