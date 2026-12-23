// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data357.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data357 _$Data357FromJson(Map<String, dynamic> json) => Data357(
  order: Order10.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills2.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data357ToJson(Data357 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
