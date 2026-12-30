// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data327.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data327 _$Data327FromJson(Map<String, dynamic> json) => Data327(
  count: Count2.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines25.fromJson(e as Map<String, dynamic>))
      .toList(),
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => Ingredients5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data327ToJson(Data327 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
  'ingredients': instance.ingredients,
};
