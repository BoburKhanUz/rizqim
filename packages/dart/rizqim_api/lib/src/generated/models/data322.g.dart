// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data322.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data322 _$Data322FromJson(Map<String, dynamic> json) => Data322(
  count: Count2.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines23.fromJson(e as Map<String, dynamic>))
      .toList(),
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => Ingredients5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data322ToJson(Data322 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
  'ingredients': instance.ingredients,
};
