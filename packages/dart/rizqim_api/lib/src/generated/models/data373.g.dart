// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data373.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data373 _$Data373FromJson(Map<String, dynamic> json) => Data373(
  settlement: Settlement4.fromJson(json['settlement'] as Map<String, dynamic>),
  bill: Bill.fromJson(json['bill'] as Map<String, dynamic>),
  excessShort: json['excess_short'] == null
      ? null
      : ExcessShort.fromJson(json['excess_short'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data373ToJson(Data373 instance) => <String, dynamic>{
  'settlement': instance.settlement,
  'bill': instance.bill,
  'excess_short': instance.excessShort,
};
