// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'prices3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Prices3 _$Prices3FromJson(Map<String, dynamic> json) => Prices3(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  name: json['name'] as String,
  baseUnit: json['base_unit'] as String,
  priceNow: json['price_now'] as String?,
  priceIf: json['price_if'] as String,
);

Map<String, dynamic> _$Prices3ToJson(Prices3 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'price_now': instance.priceNow,
  'price_if': instance.priceIf,
};
