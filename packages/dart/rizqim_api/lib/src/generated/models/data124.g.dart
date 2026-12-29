// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data124.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data124 _$Data124FromJson(Map<String, dynamic> json) => Data124(
  changed: json['changed'] as bool,
  ingredient: Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data124ToJson(Data124 instance) => <String, dynamic>{
  'changed': instance.changed,
  'ingredient': instance.ingredient,
};
