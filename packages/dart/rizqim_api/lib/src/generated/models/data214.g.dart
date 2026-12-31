// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data214.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data214 _$Data214FromJson(Map<String, dynamic> json) => Data214(
  kinds: (json['kinds'] as List<dynamic>)
      .map((e) => Kinds.fromJson(e as Map<String, dynamic>))
      .toList(),
  stations: (json['stations'] as List<dynamic>)
      .map((e) => Stations6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data214ToJson(Data214 instance) => <String, dynamic>{
  'kinds': instance.kinds,
  'stations': instance.stations,
};
