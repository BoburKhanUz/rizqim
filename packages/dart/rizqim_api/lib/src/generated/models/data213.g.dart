// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data213.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data213 _$Data213FromJson(Map<String, dynamic> json) => Data213(
  links: Links7.fromJson(json['links'] as Map<String, dynamic>),
  counts: Counts5.fromJson(json['counts'] as Map<String, dynamic>),
  totals: Totals2.fromJson(json['totals'] as Map<String, dynamic>),
  collecting: json['collecting'] as bool,
);

Map<String, dynamic> _$Data213ToJson(Data213 instance) => <String, dynamic>{
  'links': instance.links,
  'counts': instance.counts,
  'totals': instance.totals,
  'collecting': instance.collecting,
};
