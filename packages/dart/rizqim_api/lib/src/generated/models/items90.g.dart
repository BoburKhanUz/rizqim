// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items90.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items90 _$Items90FromJson(Map<String, dynamic> json) => Items90(
  number: json['number'] as String?,
  saleDate: json['sale_date'] as String?,
  amount: json['amount'] as String,
  method: json['method'] as String,
);

Map<String, dynamic> _$Items90ToJson(Items90 instance) => <String, dynamic>{
  'number': instance.number,
  'sale_date': instance.saleDate,
  'amount': instance.amount,
  'method': instance.method,
};
