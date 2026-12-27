// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data396.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data396 _$Data396FromJson(Map<String, dynamic> json) => Data396(
  order: Order12.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills5.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data396ToJson(Data396 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
