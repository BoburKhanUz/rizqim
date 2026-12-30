// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data388.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data388 _$Data388FromJson(Map<String, dynamic> json) => Data388(
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order9.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data388ToJson(Data388 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
