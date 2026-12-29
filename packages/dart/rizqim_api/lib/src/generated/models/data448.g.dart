// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data448.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data448 _$Data448FromJson(Map<String, dynamic> json) => Data448(
  order: Order14.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills3.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data448ToJson(Data448 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
