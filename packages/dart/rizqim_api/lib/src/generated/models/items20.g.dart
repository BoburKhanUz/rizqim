// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items20.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items20 _$Items20FromJson(Map<String, dynamic> json) => Items20(
  number: json['number'] as String?,
  saleDate: json['sale_date'] as String?,
  amount: json['amount'] as String,
  method: json['method'] as String,
);

Map<String, dynamic> _$Items20ToJson(Items20 instance) => <String, dynamic>{
  'number': instance.number,
  'sale_date': instance.saleDate,
  'amount': instance.amount,
  'method': instance.method,
};
