// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data3 _$Data3FromJson(Map<String, dynamic> json) => Data3(
  places: (json['places'] as List<dynamic>)
      .map((e) => Places.fromJson(e as Map<String, dynamic>))
      .toList(),
  counts: Counts.fromJson(json['counts'] as Map<String, dynamic>),
  total: (json['total'] as num).toInt(),
  page: (json['page'] as num).toInt(),
  hasMore: json['has_more'] as bool,
);

Map<String, dynamic> _$Data3ToJson(Data3 instance) => <String, dynamic>{
  'places': instance.places,
  'counts': instance.counts,
  'total': instance.total,
  'page': instance.page,
  'has_more': instance.hasMore,
};
