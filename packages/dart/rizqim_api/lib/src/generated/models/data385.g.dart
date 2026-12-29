// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data385.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data385 _$Data385FromJson(Map<String, dynamic> json) => Data385(
  bill: Bill5.fromJson(json['bill'] as Map<String, dynamic>),
  copy: json['copy'] as bool,
  order: Order8.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data385ToJson(Data385 instance) => <String, dynamic>{
  'bill': instance.bill,
  'copy': instance.copy,
  'order': instance.order,
};
