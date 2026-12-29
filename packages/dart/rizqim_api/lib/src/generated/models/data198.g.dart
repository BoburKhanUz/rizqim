// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data198.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data198 _$Data198FromJson(Map<String, dynamic> json) => Data198(
  kinds: (json['kinds'] as List<dynamic>)
      .map((e) => Kinds.fromJson(e as Map<String, dynamic>))
      .toList(),
  stations: (json['stations'] as List<dynamic>)
      .map((e) => Stations6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data198ToJson(Data198 instance) => <String, dynamic>{
  'kinds': instance.kinds,
  'stations': instance.stations,
};
