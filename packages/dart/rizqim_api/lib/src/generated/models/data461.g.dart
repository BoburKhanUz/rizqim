// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data461.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data461 _$Data461FromJson(Map<String, dynamic> json) => Data461(
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills5.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data461ToJson(Data461 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
