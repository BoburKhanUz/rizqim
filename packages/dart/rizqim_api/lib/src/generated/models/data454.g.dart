// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data454.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data454 _$Data454FromJson(Map<String, dynamic> json) => Data454(
  order: Order15.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills5.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data454ToJson(Data454 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
