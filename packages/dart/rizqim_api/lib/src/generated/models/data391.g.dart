// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data391.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data391 _$Data391FromJson(Map<String, dynamic> json) => Data391(
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order9.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data391ToJson(Data391 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
