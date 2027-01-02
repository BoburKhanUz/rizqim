// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data481.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data481 _$Data481FromJson(Map<String, dynamic> json) => Data481(
  order: Order14.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills2.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data481ToJson(Data481 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
