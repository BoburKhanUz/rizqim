// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data125.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data125 _$Data125FromJson(Map<String, dynamic> json) => Data125(
  changed: json['changed'] as bool,
  ingredient: Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data125ToJson(Data125 instance) => <String, dynamic>{
  'changed': instance.changed,
  'ingredient': instance.ingredient,
};
