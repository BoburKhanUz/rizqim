// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data317.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data317 _$Data317FromJson(Map<String, dynamic> json) => Data317(
  order: Order10.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills2.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data317ToJson(Data317 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
