// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data303.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data303 _$Data303FromJson(Map<String, dynamic> json) => Data303(
  bill: Bill4.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order7.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data303ToJson(Data303 instance) => <String, dynamic>{
  'bill': instance.bill,
  'order': instance.order,
};
