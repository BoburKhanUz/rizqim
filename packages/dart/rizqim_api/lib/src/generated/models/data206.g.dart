// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data206.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data206 _$Data206FromJson(Map<String, dynamic> json) => Data206(
  links: Links7.fromJson(json['links'] as Map<String, dynamic>),
  counts: Counts5.fromJson(json['counts'] as Map<String, dynamic>),
  totals: Totals2.fromJson(json['totals'] as Map<String, dynamic>),
  collecting: json['collecting'] as bool,
);

Map<String, dynamic> _$Data206ToJson(Data206 instance) => <String, dynamic>{
  'links': instance.links,
  'counts': instance.counts,
  'totals': instance.totals,
  'collecting': instance.collecting,
};
