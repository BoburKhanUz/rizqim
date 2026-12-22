// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'to.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

To _$ToFromJson(Map<String, dynamic> json) => To(
  target: RecipeTarget.fromJson(json['target'] as String),
  id: (json['id'] as num).toInt(),
);

Map<String, dynamic> _$ToToJson(To instance) => <String, dynamic>{
  'target': instance.target,
  'id': instance.id,
};
