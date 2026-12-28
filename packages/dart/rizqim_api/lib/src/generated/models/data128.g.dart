// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data128.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data128 _$Data128FromJson(Map<String, dynamic> json) => Data128(
  changed: json['changed'] as bool,
  ingredient: Ingredient.fromJson(json['ingredient'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data128ToJson(Data128 instance) => <String, dynamic>{
  'changed': instance.changed,
  'ingredient': instance.ingredient,
};
