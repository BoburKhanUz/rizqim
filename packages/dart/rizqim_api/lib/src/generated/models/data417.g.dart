// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data417.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data417 _$Data417FromJson(Map<String, dynamic> json) => Data417(
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order9.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data417ToJson(Data417 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
