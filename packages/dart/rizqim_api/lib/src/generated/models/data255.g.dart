// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data255.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data255 _$Data255FromJson(Map<String, dynamic> json) => Data255(
  settlement: Settlement4.fromJson(json['settlement'] as Map<String, dynamic>),
  bill: Bill.fromJson(json['bill'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data255ToJson(Data255 instance) => <String, dynamic>{
  'settlement': instance.settlement,
  'bill': instance.bill,
};
