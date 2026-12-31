// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data474.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data474 _$Data474FromJson(Map<String, dynamic> json) => Data474(
  order: Order15.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills3.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data474ToJson(Data474 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
