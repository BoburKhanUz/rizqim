// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'stations2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Stations2 _$Stations2FromJson(Map<String, dynamic> json) => Stations2(
  stationId: (json['station_id'] as num?)?.toInt(),
  name: json['name'] as String?,
  screen: json['screen'] as bool,
  printer: json['printer'] as String?,
  printerId: (json['printer_id'] as num?)?.toInt(),
  till: json['till'] == null
      ? null
      : Till2.fromJson(json['till'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Stations2ToJson(Stations2 instance) => <String, dynamic>{
  'station_id': instance.stationId,
  'name': instance.name,
  'screen': instance.screen,
  'printer': instance.printer,
  'printer_id': instance.printerId,
  'till': instance.till,
};
