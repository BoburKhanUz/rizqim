// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'stations.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Stations _$StationsFromJson(Map<String, dynamic> json) => Stations(
  stationId: (json['station_id'] as num?)?.toInt(),
  name: json['name'] as String?,
  screen: json['screen'] as bool,
  printer: json['printer'] as String?,
  printerId: (json['printer_id'] as num?)?.toInt(),
  till: json['till'] == null
      ? null
      : Till.fromJson(json['till'] as Map<String, dynamic>),
);

Map<String, dynamic> _$StationsToJson(Stations instance) => <String, dynamic>{
  'station_id': instance.stationId,
  'name': instance.name,
  'screen': instance.screen,
  'printer': instance.printer,
  'printer_id': instance.printerId,
  'till': instance.till,
};
