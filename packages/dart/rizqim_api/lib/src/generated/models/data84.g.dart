// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data84.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data84 _$Data84FromJson(Map<String, dynamic> json) => Data84(
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => Ingredients.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data84ToJson(Data84 instance) => <String, dynamic>{
  'ingredients': instance.ingredients,
};
