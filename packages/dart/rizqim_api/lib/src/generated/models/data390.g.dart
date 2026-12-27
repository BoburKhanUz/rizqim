// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data390.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data390 _$Data390FromJson(Map<String, dynamic> json) => Data390(
  order: Order10.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills2.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data390ToJson(Data390 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
