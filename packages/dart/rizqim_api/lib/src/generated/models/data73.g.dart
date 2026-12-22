// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data73.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data73 _$Data73FromJson(Map<String, dynamic> json) => Data73(
  changed: json['changed'] as bool,
  ingredient: Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data73ToJson(Data73 instance) => <String, dynamic>{
  'changed': instance.changed,
  'ingredient': instance.ingredient,
};
