// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data319.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data319 _$Data319FromJson(Map<String, dynamic> json) => Data319(
  order: Order11.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills3.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data319ToJson(Data319 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
