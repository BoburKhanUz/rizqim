// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data20.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data20 _$Data20FromJson(Map<String, dynamic> json) => Data20(
  regions: (json['regions'] as List<dynamic>)
      .map((e) => Regions.fromJson(e as Map<String, dynamic>))
      .toList(),
  districts: (json['districts'] as List<dynamic>)
      .map((e) => Districts.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data20ToJson(Data20 instance) => <String, dynamic>{
  'regions': instance.regions,
  'districts': instance.districts,
};
