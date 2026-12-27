// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data73.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data73 _$Data73FromJson(Map<String, dynamic> json) => Data73(
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => Ingredients.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data73ToJson(Data73 instance) => <String, dynamic>{
  'ingredients': instance.ingredients,
};
