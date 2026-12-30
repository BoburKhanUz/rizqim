// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data213.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data213 _$Data213FromJson(Map<String, dynamic> json) => Data213(
  kinds: (json['kinds'] as List<dynamic>)
      .map((e) => Kinds.fromJson(e as Map<String, dynamic>))
      .toList(),
  stations: (json['stations'] as List<dynamic>)
      .map((e) => Stations6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data213ToJson(Data213 instance) => <String, dynamic>{
  'kinds': instance.kinds,
  'stations': instance.stations,
};
