// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data442.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data442 _$Data442FromJson(Map<String, dynamic> json) => Data442(
  order: Order12.fromJson(json['order'] as Map<String, dynamic>),
  bills: (json['bills'] as List<dynamic>)
      .map((e) => Bills5.fromJson(e as Map<String, dynamic>))
      .toList(),
  refunds: (json['refunds'] as List<dynamic>)
      .map((e) => Refunds6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data442ToJson(Data442 instance) => <String, dynamic>{
  'order': instance.order,
  'bills': instance.bills,
  'refunds': instance.refunds,
};
