// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data125.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data125 _$Data125FromJson(Map<String, dynamic> json) => Data125(
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => Ingredients.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data125ToJson(Data125 instance) => <String, dynamic>{
  'ingredients': instance.ingredients,
};
