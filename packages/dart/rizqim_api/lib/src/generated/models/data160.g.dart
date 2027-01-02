// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data160.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data160 _$Data160FromJson(Map<String, dynamic> json) => Data160(
  changed: json['changed'] as bool,
  ingredient: Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data160ToJson(Data160 instance) => <String, dynamic>{
  'changed': instance.changed,
  'ingredient': instance.ingredient,
};
