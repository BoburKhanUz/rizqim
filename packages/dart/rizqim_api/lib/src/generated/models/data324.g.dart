// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data324.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data324 _$Data324FromJson(Map<String, dynamic> json) => Data324(
  count: Count2.fromJson(json['count'] as Map<String, dynamic>),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines25.fromJson(e as Map<String, dynamic>))
      .toList(),
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => Ingredients5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data324ToJson(Data324 instance) => <String, dynamic>{
  'count': instance.count,
  'lines': instance.lines,
  'ingredients': instance.ingredients,
};
