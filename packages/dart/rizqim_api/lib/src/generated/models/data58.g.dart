// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data58.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data58 _$Data58FromJson(Map<String, dynamic> json) => Data58(
  regions: (json['regions'] as List<dynamic>)
      .map((e) => Regions.fromJson(e as Map<String, dynamic>))
      .toList(),
  districts: (json['districts'] as List<dynamic>)
      .map((e) => Districts.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data58ToJson(Data58 instance) => <String, dynamic>{
  'regions': instance.regions,
  'districts': instance.districts,
};
