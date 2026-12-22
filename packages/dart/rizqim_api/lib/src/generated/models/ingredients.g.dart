// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ingredients.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ingredients _$IngredientsFromJson(Map<String, dynamic> json) => Ingredients(
  id: (json['id'] as num).toInt(),
  uuid: json['uuid'] as String,
  name: json['name'] as String,
  baseUnit: json['base_unit'] as String?,
  kind: json['kind'] as String,
  supplierNote: json['supplier_note'] as String?,
  archived: json['archived'] as bool,
  price: json['price'] as String?,
  priceSince: json['price_since'] as String?,
  priceMissing: json['price_missing'] as bool,
  hasRecipe: json['has_recipe'] as bool,
  usedIn: (json['used_in'] as num).toInt(),
  locked: json['locked'] as bool,
);

Map<String, dynamic> _$IngredientsToJson(Ingredients instance) =>
    <String, dynamic>{
      'id': instance.id,
      'uuid': instance.uuid,
      'name': instance.name,
      'base_unit': instance.baseUnit,
      'kind': instance.kind,
      'supplier_note': instance.supplierNote,
      'archived': instance.archived,
      'price': instance.price,
      'price_since': instance.priceSince,
      'price_missing': instance.priceMissing,
      'has_recipe': instance.hasRecipe,
      'used_in': instance.usedIn,
      'locked': instance.locked,
    };
