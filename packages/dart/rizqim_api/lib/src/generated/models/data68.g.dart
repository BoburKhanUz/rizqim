// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data68.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data68 _$Data68FromJson(Map<String, dynamic> json) => Data68(
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => Ingredients.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data68ToJson(Data68 instance) => <String, dynamic>{
  'ingredients': instance.ingredients,
};
