// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data402.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data402 _$Data402FromJson(Map<String, dynamic> json) => Data402(
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order9.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data402ToJson(Data402 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
