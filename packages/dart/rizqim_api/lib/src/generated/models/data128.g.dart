// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data128.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data128 _$Data128FromJson(Map<String, dynamic> json) => Data128(
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices3.fromJson(e as Map<String, dynamic>))
      .toList(),
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows2.fromJson(e as Map<String, dynamic>))
      .toList(),
  modifiers: (json['modifiers'] as List<dynamic>)
      .map((e) => Modifiers5.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary3.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data128ToJson(Data128 instance) => <String, dynamic>{
  'prices': instance.prices,
  'rows': instance.rows,
  'modifiers': instance.modifiers,
  'summary': instance.summary,
};
