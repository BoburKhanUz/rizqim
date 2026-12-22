// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'prices4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Prices4 _$Prices4FromJson(Map<String, dynamic> json) => Prices4(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  price: json['price'] as String,
);

Map<String, dynamic> _$Prices4ToJson(Prices4 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'price': instance.price,
};
