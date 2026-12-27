// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data325.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data325 _$Data325FromJson(Map<String, dynamic> json) => Data325(
  bill: Bill5.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order8.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data325ToJson(Data325 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
