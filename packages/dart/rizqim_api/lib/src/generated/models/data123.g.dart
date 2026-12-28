// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data123.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data123 _$Data123FromJson(Map<String, dynamic> json) => Data123(
  changed: json['changed'] as bool,
  ingredient: Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data123ToJson(Data123 instance) => <String, dynamic>{
  'changed': instance.changed,
  'ingredient': instance.ingredient,
};
