// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data449.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data449 _$Data449FromJson(Map<String, dynamic> json) => Data449(
  order: Order13.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills2.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data449ToJson(Data449 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
