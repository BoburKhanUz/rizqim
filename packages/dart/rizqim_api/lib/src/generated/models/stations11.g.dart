// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'stations11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Stations11 _$Stations11FromJson(Map<String, dynamic> json) => Stations11(
  stationId: (json['station_id'] as num?)?.toInt(),
  name: json['name'] as String,
  dishes: (json['dishes'] as List<dynamic>)
      .map((e) => Dishes7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Stations11ToJson(Stations11 instance) =>
    <String, dynamic>{
      'station_id': instance.stationId,
      'name': instance.name,
      'dishes': instance.dishes,
    };
