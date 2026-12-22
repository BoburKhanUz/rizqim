// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'variants2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Variants2 _$Variants2FromJson(Map<String, dynamic> json) => Variants2(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String?,
  price: json['price'] as String,
  unit: json['unit'] as String,
  isActive: json['is_active'] as bool,
  hasRecipe: json['has_recipe'] as bool,
);

Map<String, dynamic> _$Variants2ToJson(Variants2 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'price': instance.price,
  'unit': instance.unit,
  'is_active': instance.isActive,
  'has_recipe': instance.hasRecipe,
};
