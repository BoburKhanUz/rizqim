// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data304.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data304 _$Data304FromJson(Map<String, dynamic> json) => Data304(
  bill: Bill5.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order8.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data304ToJson(Data304 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
