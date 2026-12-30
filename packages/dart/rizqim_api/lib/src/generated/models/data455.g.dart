// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data455.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data455 _$Data455FromJson(Map<String, dynamic> json) => Data455(
  order: Order14.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills2.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data455ToJson(Data455 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
