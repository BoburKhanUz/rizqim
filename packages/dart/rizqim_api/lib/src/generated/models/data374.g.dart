// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data374.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data374 _$Data374FromJson(Map<String, dynamic> json) => Data374(
  order: Order11.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills3.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data374ToJson(Data374 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
