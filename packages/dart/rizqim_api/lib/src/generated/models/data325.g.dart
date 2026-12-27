// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data325.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data325 _$Data325FromJson(Map<String, dynamic> json) => Data325(
  settlement: Settlement4.fromJson(json['settlement'] as Map<String, dynamic>),
  bill: Bill.fromJson(json['bill'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data325ToJson(Data325 instance) => <String, dynamic>{
  'settlement': instance.settlement,
  'bill': instance.bill,
};
