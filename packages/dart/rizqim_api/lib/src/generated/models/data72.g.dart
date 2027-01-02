// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data72.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data72 _$Data72FromJson(Map<String, dynamic> json) => Data72(
  regions: (json['regions'] as List<dynamic>)
      .map((e) => Regions.fromJson(e as Map<String, dynamic>))
      .toList(),
  districts: (json['districts'] as List<dynamic>)
      .map((e) => Districts.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data72ToJson(Data72 instance) => <String, dynamic>{
  'regions': instance.regions,
  'districts': instance.districts,
};
