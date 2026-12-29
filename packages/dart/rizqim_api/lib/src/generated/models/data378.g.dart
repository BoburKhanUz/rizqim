// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data378.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data378 _$Data378FromJson(Map<String, dynamic> json) => Data378(
  bill: Bill5.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order8.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data378ToJson(Data378 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
