// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data471.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data471 _$Data471FromJson(Map<String, dynamic> json) => Data471(
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills5.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data471ToJson(Data471 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
