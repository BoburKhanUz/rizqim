// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data197.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data197 _$Data197FromJson(Map<String, dynamic> json) => Data197(
  kinds: (json['kinds'] as List<dynamic>)
      .map((e) => Kinds.fromJson(e as Map<String, dynamic>))
      .toList(),
  stations: (json['stations'] as List<dynamic>)
      .map((e) => Stations6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data197ToJson(Data197 instance) => <String, dynamic>{
  'kinds': instance.kinds,
  'stations': instance.stations,
};
