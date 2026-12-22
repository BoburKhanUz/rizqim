// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'targets.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Targets _$TargetsFromJson(Map<String, dynamic> json) => Targets(
  target: json['target'] as String,
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  categoryId: (json['category_id'] as num?)?.toInt(),
  categoryName: json['category_name'] as String?,
  groupName: json['group_name'] as String?,
  price: json['price'] as String?,
  unit: json['unit'] as String,
  isActive: json['is_active'] as bool,
  hasRecipe: json['has_recipe'] as bool,
  variants: (json['variants'] as List<dynamic>)
      .map((e) => Variants2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$TargetsToJson(Targets instance) => <String, dynamic>{
  'target': instance.target,
  'id': instance.id,
  'name': instance.name,
  'category_id': instance.categoryId,
  'category_name': instance.categoryName,
  'group_name': instance.groupName,
  'price': instance.price,
  'unit': instance.unit,
  'is_active': instance.isActive,
  'has_recipe': instance.hasRecipe,
  'variants': instance.variants,
};
