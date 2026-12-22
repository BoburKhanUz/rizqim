// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ingredient_price.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

IngredientPrice _$IngredientPriceFromJson(Map<String, dynamic> json) =>
    IngredientPrice(
      id: (json['id'] as num).toInt(),
      storeId: (json['store_id'] as num).toInt(),
      ingredientId: (json['ingredient_id'] as num).toInt(),
      price: json['price'] as String,
      effectiveFrom: DateTime.parse(json['effective_from'] as String),
      source: json['source'] as String,
      note: json['note'] as String?,
      createdBy: (json['created_by'] as num?)?.toInt(),
      createdAt: json['created_at'] == null
          ? null
          : DateTime.parse(json['created_at'] as String),
      ingredient: json['ingredient'] == null
          ? null
          : Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
      author: json['author'] == null
          ? null
          : User.fromJson(json['author'] as Map<String, dynamic>),
    );

Map<String, dynamic> _$IngredientPriceToJson(IngredientPrice instance) =>
    <String, dynamic>{
      'id': instance.id,
      'store_id': instance.storeId,
      'ingredient_id': instance.ingredientId,
      'price': instance.price,
      'effective_from': instance.effectiveFrom.toIso8601String(),
      'source': instance.source,
      'note': instance.note,
      'created_by': instance.createdBy,
      'created_at': instance.createdAt?.toIso8601String(),
      'ingredient': instance.ingredient,
      'author': instance.author,
    };
