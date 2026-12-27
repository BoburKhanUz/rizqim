// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data90.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data90 _$Data90FromJson(Map<String, dynamic> json) => Data90(
  changed: json['changed'] as bool,
  ingredient: Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data90ToJson(Data90 instance) => <String, dynamic>{
  'changed': instance.changed,
  'ingredient': instance.ingredient,
};
