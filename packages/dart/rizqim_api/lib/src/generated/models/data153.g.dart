// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data153.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data153 _$Data153FromJson(Map<String, dynamic> json) => Data153(
  links: Links6.fromJson(json['links'] as Map<String, dynamic>),
  counts: Counts5.fromJson(json['counts'] as Map<String, dynamic>),
  totals: Totals2.fromJson(json['totals'] as Map<String, dynamic>),
  collecting: json['collecting'] as bool,
);

Map<String, dynamic> _$Data153ToJson(Data153 instance) => <String, dynamic>{
  'links': instance.links,
  'counts': instance.counts,
  'totals': instance.totals,
  'collecting': instance.collecting,
};
