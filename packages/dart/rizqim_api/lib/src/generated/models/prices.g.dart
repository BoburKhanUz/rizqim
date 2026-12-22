// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'prices.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Prices _$PricesFromJson(Map<String, dynamic> json) => Prices(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  price: json['price'] as String,
  note: json['note'] as String?,
);

Map<String, dynamic> _$PricesToJson(Prices instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'price': instance.price,
  'note': instance.note,
};
