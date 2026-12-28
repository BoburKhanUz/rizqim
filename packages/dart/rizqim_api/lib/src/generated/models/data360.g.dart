// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data360.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data360 _$Data360FromJson(Map<String, dynamic> json) => Data360(
  bill: Bill4.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order7.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data360ToJson(Data360 instance) => <String, dynamic>{
  'bill': instance.bill,
  'order': instance.order,
};
