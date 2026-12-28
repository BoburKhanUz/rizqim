// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data126.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data126 _$Data126FromJson(Map<String, dynamic> json) => Data126(
  changed: json['changed'] as bool,
  ingredient: Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data126ToJson(Data126 instance) => <String, dynamic>{
  'changed': instance.changed,
  'ingredient': instance.ingredient,
};
