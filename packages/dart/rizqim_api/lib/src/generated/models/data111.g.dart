// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data111.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data111 _$Data111FromJson(Map<String, dynamic> json) => Data111(
  changed: json['changed'] as bool,
  ingredient: Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data111ToJson(Data111 instance) => <String, dynamic>{
  'changed': instance.changed,
  'ingredient': instance.ingredient,
};
