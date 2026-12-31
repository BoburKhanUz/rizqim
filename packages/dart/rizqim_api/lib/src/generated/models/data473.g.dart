// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data473.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data473 _$Data473FromJson(Map<String, dynamic> json) => Data473(
  order: Order14.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills2.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data473ToJson(Data473 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
