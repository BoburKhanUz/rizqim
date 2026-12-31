// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data486.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data486 _$Data486FromJson(Map<String, dynamic> json) => Data486(
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills5.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data486ToJson(Data486 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
