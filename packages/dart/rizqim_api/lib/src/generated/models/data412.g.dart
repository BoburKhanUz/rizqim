// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data412.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data412 _$Data412FromJson(Map<String, dynamic> json) => Data412(
  order: Order11.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills3.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data412ToJson(Data412 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
