// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data409.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data409 _$Data409FromJson(Map<String, dynamic> json) => Data409(
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order9.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data409ToJson(Data409 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
