// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data201.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data201 _$Data201FromJson(Map<String, dynamic> json) => Data201(
  links: Links7.fromJson(json['links'] as Map<String, dynamic>),
  counts: Counts5.fromJson(json['counts'] as Map<String, dynamic>),
  totals: Totals2.fromJson(json['totals'] as Map<String, dynamic>),
  collecting: json['collecting'] as bool,
);

Map<String, dynamic> _$Data201ToJson(Data201 instance) => <String, dynamic>{
  'links': instance.links,
  'counts': instance.counts,
  'totals': instance.totals,
  'collecting': instance.collecting,
};
