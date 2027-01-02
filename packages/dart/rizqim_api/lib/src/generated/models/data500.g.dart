// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data500.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data500 _$Data500FromJson(Map<String, dynamic> json) => Data500(
  order: Order15.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills3.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data500ToJson(Data500 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
