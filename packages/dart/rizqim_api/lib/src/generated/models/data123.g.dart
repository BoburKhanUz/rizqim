// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data123.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data123 _$Data123FromJson(Map<String, dynamic> json) => Data123(
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => Ingredients.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data123ToJson(Data123 instance) => <String, dynamic>{
  'ingredients': instance.ingredients,
};
