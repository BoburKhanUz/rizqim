// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data126.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data126 _$Data126FromJson(Map<String, dynamic> json) => Data126(
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows.fromJson(e as Map<String, dynamic>))
      .toList(),
  modifiers: (json['modifiers'] as List<dynamic>)
      .map((e) => Modifiers4.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary2.fromJson(json['summary'] as Map<String, dynamic>),
  missingIngredients: (json['missing_ingredients'] as List<dynamic>)
      .map((e) => MissingIngredients.fromJson(e as Map<String, dynamic>))
      .toList(),
  generatedAt: json['generated_at'] as String,
);

Map<String, dynamic> _$Data126ToJson(Data126 instance) => <String, dynamic>{
  'rows': instance.rows,
  'modifiers': instance.modifiers,
  'summary': instance.summary,
  'missing_ingredients': instance.missingIngredients,
  'generated_at': instance.generatedAt,
};
