// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'changed.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Changed _$ChangedFromJson(Map<String, dynamic> json) => Changed(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  minQuantity: json['min_quantity'] as String?,
  previous: json['previous'] as String?,
);

Map<String, dynamic> _$ChangedToJson(Changed instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'min_quantity': instance.minQuantity,
  'previous': instance.previous,
};
