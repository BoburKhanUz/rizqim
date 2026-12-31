// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'variants7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Variants7 _$Variants7FromJson(Map<String, dynamic> json) => Variants7(
  unit: Unit.fromJson(json['unit'] as String),
  price: json['price'] as num,
  name: json['name'] as String?,
);

Map<String, dynamic> _$Variants7ToJson(Variants7 instance) => <String, dynamic>{
  'name': instance.name,
  'unit': instance.unit,
  'price': instance.price,
};
