// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data411.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data411 _$Data411FromJson(Map<String, dynamic> json) => Data411(
  order: Order10.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills2.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data411ToJson(Data411 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
