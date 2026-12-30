// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data401.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data401 _$Data401FromJson(Map<String, dynamic> json) => Data401(
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order9.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data401ToJson(Data401 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
