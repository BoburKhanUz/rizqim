// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data395.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data395 _$Data395FromJson(Map<String, dynamic> json) => Data395(
  order: Order12.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills5.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data395ToJson(Data395 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
