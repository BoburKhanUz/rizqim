// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data2 _$Data2FromJson(Map<String, dynamic> json) => Data2(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String,
  area: json['area'] as String,
  region: Region.fromJson(json['region'] as Map<String, dynamic>),
  district: json['district'] == null
      ? null
      : District.fromJson(json['district'] as Map<String, dynamic>),
  districts: (json['districts'] as List<dynamic>)
      .map((e) => Districts.fromJson(e as Map<String, dynamic>))
      .toList(),
  categories: (json['categories'] as List<dynamic>)
      .map((e) => Categories.fromJson(e as Map<String, dynamic>))
      .toList(),
  kinds: (json['kinds'] as List<dynamic>)
      .map((e) => Kinds.fromJson(e as Map<String, dynamic>))
      .toList(),
  texts: Texts.fromJson(json['texts'] as Map<String, dynamic>),
  commission: Commission.fromJson(json['commission'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data2ToJson(Data2 instance) => <String, dynamic>{
  'id': instance.id,
  'name': instance.name,
  'area': instance.area,
  'region': instance.region,
  'district': instance.district,
  'districts': instance.districts,
  'categories': instance.categories,
  'kinds': instance.kinds,
  'texts': instance.texts,
  'commission': instance.commission,
};
