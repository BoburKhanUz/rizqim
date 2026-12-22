// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'from.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

From _$FromFromJson(Map<String, dynamic> json) => From(
  target: RecipeTarget.fromJson(json['target'] as String),
  id: (json['id'] as num).toInt(),
);

Map<String, dynamic> _$FromToJson(From instance) => <String, dynamic>{
  'target': instance.target,
  'id': instance.id,
};
