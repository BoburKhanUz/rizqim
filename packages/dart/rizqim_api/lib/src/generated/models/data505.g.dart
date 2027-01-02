// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data505.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data505 _$Data505FromJson(Map<String, dynamic> json) => Data505(
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills5.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data505ToJson(Data505 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
